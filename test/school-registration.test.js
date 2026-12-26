const test = require('node:test');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const net = require('node:net');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');

async function freePort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => server.listen(0, '127.0.0.1', resolve).once('error', reject));
  const { port } = server.address();
  await new Promise((resolve, reject) => server.close(error => error ? reject(error) : resolve()));
  return port;
}

test('school registration requests are validated, stored, and restricted to platform owner', async t => {
  const tempDir = await fs.mkdtemp(path.join(os.tmpdir(), 'school-registration-'));
  const port = await freePort();
  const adminEmail = 'platform-owner@example.test';
  const adminPassword = 'Platform-Owner-Password-123!';
  const child = spawn(process.execPath, ['server/index.js'], {
    cwd: path.resolve(__dirname, '..'),
    env: {
      ...process.env, PORT: String(port), NODE_ENV: 'test',
      JWT_SECRET: 'registration-test-secret-that-is-at-least-32-characters',
      DATABASE_FILE: path.join(tempDir, 'test.sqlite'),
      ADMIN_EMAIL: adminEmail, PLATFORM_ADMIN_EMAIL: adminEmail,
      ADMIN_PASSWORD: adminPassword, ADMIN_NAME: 'Platform Owner'
    },
    stdio: 'ignore'
  });
  const base = `http://127.0.0.1:${port}`;
  t.after(async () => {
    child.kill('SIGTERM');
    await new Promise(resolve => {
      if (child.exitCode !== null) return resolve();
      child.once('exit', resolve);
      setTimeout(resolve, 1500);
    });
    await fs.rm(tempDir, { recursive: true, force: true });
  });
  let ready = false;
  for (let i = 0; i < 80; i++) {
    if (child.exitCode !== null) throw new Error(`API exited before startup (code ${child.exitCode})`);
    try { const r = await fetch(`${base}/api/health`); if (r.ok) { ready = true; break; } } catch {}
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  assert.equal(ready, true, 'API should become healthy');
  const request = async (route, { token, method='GET', body }={}) => {
    const response = await fetch(base+route, {
      method,
      headers: { ...(body===undefined?{}:{'content-type':'application/json'}), ...(token?{authorization:`Bearer ${token}`}:{}) },
      ...(body===undefined?{}:{body:JSON.stringify(body)})
    });
    return {status:response.status,data:await response.json()};
  };
  const invalid = await request('/api/public/school-registration',{method:'POST',body:{schoolName:'',email:'bad'}});
  assert.equal(invalid.status,400);
  const submitted = await request('/api/public/school-registration',{method:'POST',body:{
    schoolName:'Green Valley School',contactName:'School Representative',
    email:'school@example.test',phone:'+8801700000000',country:'Bangladesh',requestedPlan:'Trial'
  }});
  assert.equal(submitted.status,201);
  assert.equal(submitted.data.ok,true);
  assert.ok(submitted.data.requestId);
  assert.equal((await request('/api/platform/school-registration-requests')).status,401);
  const login=await request('/api/auth/login',{method:'POST',body:{email:adminEmail,password:adminPassword}});
  assert.equal(login.status,200);
  assert.equal(login.data.user.isPlatformOwner,true,'configured platform owner must be identified for a separate admin entry');
  const token=login.data.token;
  const platformControl=await fetch(base+'/platform-control');
  assert.equal(platformControl.status,200);
  assert.match(await platformControl.text(),/স্কুল রেজিস্ট্রেশন আবেদন/);
  const publicHome=await fetch(base+'/');
  const homeHtml=await publicHome.text();
  assert.doesNotMatch(homeHtml,/অ্যাডমিন লগইন/,'public website must not advertise the platform admin login');
  assert.match(homeHtml,/স্কুল পোর্টালে প্রবেশ/);
  const list=await request('/api/platform/school-registration-requests',{token});
  assert.equal(list.status,200);
  assert.equal(list.data.requests.length,1);
  assert.equal(list.data.requests[0].school_name,'Green Valley School');
  const changed=await request('/api/platform/school-registration-requests/'+submitted.data.requestId,{
    token,method:'PATCH',body:{status:'contacted',adminNote:'Follow-up pending'}
  });
  assert.equal(changed.status,200);
  assert.equal(changed.data.request.status,'contacted');
  assert.equal((await request('/api/platform/school-registration-requests?status=not-a-status',{token})).status,400);
  const approvedApplication=await request('/api/public/school-registration',{method:'POST',body:{
    schoolName:'Riverbank Academy',contactName:'Academy Contact',
    email:'riverbank@example.test',phone:'+8801800000000',country:'Bangladesh',requestedPlan:'Standard'
  }});
  assert.equal(approvedApplication.status,201);
  const approved=await request('/api/platform/school-registration-requests/'+approvedApplication.data.requestId,{
    token,method:'PATCH',body:{status:'approved',adminNote:'Approved for trial'}
  });
  assert.equal(approved.status,200);
  assert.ok(approved.data.request.approved_school_id);
  assert.equal(approved.data.school.name,'Riverbank Academy');
  assert.equal(approved.data.school.plan,'Standard');
  assert.equal(approved.data.school.status,'trial');
  const reapproved=await request('/api/platform/school-registration-requests/'+approvedApplication.data.requestId,{
    token,method:'PATCH',body:{status:'approved',adminNote:'Approval reconfirmed'}
  });
  assert.equal(reapproved.status,200);
  assert.equal(reapproved.data.school.id,approved.data.school.id,'re-approval must not create duplicate school records');
  assert.ok(approved.data.school.trial_ends_at);
  const schools=await request('/api/platform/schools',{token});
  assert.equal(schools.status,200);
  assert.equal(schools.data.schools.length,1);
  assert.equal(schools.data.schools[0].name,'Riverbank Academy');
  const schoolUpdate=await request('/api/platform/schools/'+approved.data.school.id,{
    token,method:'PATCH',body:{status:'active',plan:'Premium'}
  });
  assert.equal(schoolUpdate.status,200);
  assert.equal(schoolUpdate.data.school.status,'active');
  assert.equal(schoolUpdate.data.school.plan,'Premium');
  const adminCreated=await request('/api/platform/schools/'+approved.data.school.id+'/admin',{
    token,method:'POST',body:{name:'School Administrator',email:'school-admin@example.test',password:'School-Admin-Password-123!'}
  });
  assert.equal(adminCreated.status,201);
  assert.equal(adminCreated.data.schoolAdmin.role,'school_admin');
  const schoolLogin=await request('/api/auth/login',{method:'POST',body:{email:'school-admin@example.test',password:'School-Admin-Password-123!'}});
  assert.equal(schoolLogin.status,200);
  assert.equal(schoolLogin.data.user.role,'school_admin');
  assert.equal(schoolLogin.data.user.isPlatformOwner,undefined,'school admins must not be identified as platform owners');
  const schoolToken=schoolLogin.data.token;
  const schoolProfile=await request('/api/school-admin/me',{token:schoolToken});
  assert.equal(schoolProfile.status,200);
  assert.equal(schoolProfile.data.school.id,approved.data.school.id);
  assert.equal((await request('/api/students',{token:schoolToken})).status,403,'school admin must not access unscoped legacy school data');
  assert.equal((await request('/api/dashboard',{token:schoolToken})).status,403,'school admin must not access global dashboard totals');
  assert.equal((await request('/api/settings',{token:schoolToken})).status,403,'school admin must not access global school settings');
  const schoolStudent=await request('/api/school-admin/students',{token:schoolToken,method:'POST',body:{name:'Student One',class_name:'Class 6',roll:'01',student_code:'RIVER-001'}});
  assert.equal(schoolStudent.status,201);
  assert.equal(schoolStudent.data.student.name,'Student One');
  const schoolStudentList=await request('/api/school-admin/students?status=all',{token:schoolToken});
  assert.equal(schoolStudentList.status,200);
  assert.equal(schoolStudentList.data.students.length,1);
  const otherApplication=await request('/api/public/school-registration',{method:'POST',body:{schoolName:'Hilltop School',contactName:'Second Contact',email:'hilltop@example.test',phone:'+8801900000000',country:'Bangladesh',requestedPlan:'Trial'}});
  assert.equal(otherApplication.status,201);
  const otherApproval=await request('/api/platform/school-registration-requests/'+otherApplication.data.requestId,{token,method:'PATCH',body:{status:'approved',adminNote:''}});
  assert.equal(otherApproval.status,200);
  const otherAdmin=await request('/api/platform/schools/'+otherApproval.data.school.id+'/admin',{token,method:'POST',body:{name:'Second School Admin',email:'hilltop-admin@example.test',password:'Hilltop-Admin-Password-123!'}});
  assert.equal(otherAdmin.status,201);
  const otherLogin=await request('/api/auth/login',{method:'POST',body:{email:'hilltop-admin@example.test',password:'Hilltop-Admin-Password-123!'}});
  assert.equal(otherLogin.status,200);
  const otherStudent=await request('/api/school-admin/students',{token:otherLogin.data.token,method:'POST',body:{name:'Student Two',class_name:'Class 4',roll:'02',student_code:'HILL-001'}});
  assert.equal(otherStudent.status,201);
  const otherList=await request('/api/school-admin/students?status=all',{token:otherLogin.data.token});
  assert.equal(otherList.status,200);
  assert.equal(otherList.data.students.length,1);
  assert.equal(otherList.data.students[0].name,'Student Two');
  assert.equal((await request('/api/school-admin/students?status=all',{token:schoolToken})).data.students[0].name,'Student One','each school must only see its own student records');
  const staffA=await request('/api/school-admin/staff',{token:schoolToken,method:'POST',body:{name:'Teacher A',designation:'Teacher',phone:'01700000001'}});
  assert.equal(staffA.status,201);
  const staffB=await request('/api/school-admin/staff',{token:otherLogin.data.token,method:'POST',body:{name:'Teacher B',designation:'Teacher',phone:'01700000002'}});
  assert.equal(staffB.status,201);
  const staffListA=await request('/api/school-admin/staff',{token:schoolToken});
  const staffListB=await request('/api/school-admin/staff',{token:otherLogin.data.token});
  assert.equal(staffListA.data.staff.length,1);
  assert.equal(staffListA.data.staff[0].name,'Teacher A');
  assert.equal(staffListB.data.staff.length,1);
  assert.equal(staffListB.data.staff[0].name,'Teacher B');
  const classA=await request('/api/school-admin/classes',{token:schoolToken,method:'POST',body:{class_name:'Class 7',section:'A',academic_year:'2027'}});
  assert.equal(classA.status,201);
  const subjectA=await request('/api/school-admin/subjects',{token:schoolToken,method:'POST',body:{subject_name:'Mathematics',subject_code:'MATH7',class_id:classA.data.class.id}});
  assert.equal(subjectA.status,201);
  assert.equal((await request('/api/school-admin/classes',{token:schoolToken})).data.classes.length,1);
  assert.equal((await request('/api/school-admin/subjects',{token:schoolToken})).data.subjects[0].subject_name,'Mathematics');
  const classB=await request('/api/school-admin/classes',{token:otherLogin.data.token,method:'POST',body:{class_name:'Class 4',section:'B',academic_year:'2027'}});
  assert.equal(classB.status,201);
  const subjectForeign=await request('/api/school-admin/subjects',{token:schoolToken,method:'POST',body:{subject_name:'Invalid Foreign Subject',class_id:classB.data.class.id}});
  assert.equal(subjectForeign.status,400,'a school must not attach a subject to another school\'s class');
  assert.equal((await request('/api/school-admin/classes',{token:otherLogin.data.token})).data.classes.length,1);
  assert.equal((await request('/api/school-admin/classes',{token:schoolToken})).data.classes.length,1,'classes must be tenant-isolated');
  const duplicateAdmin=await request('/api/platform/schools/'+approved.data.school.id+'/admin',{
    token,method:'POST',body:{name:'Second Admin',email:'second-admin@example.test',password:'Second-Admin-Password-123!'}
  });
  assert.equal(duplicateAdmin.status,409);
  const settingsBefore=await request('/api/school-admin/settings',{token:schoolToken});
  assert.equal(settingsBefore.status,200);
  assert.equal(settingsBefore.data.school.name,'Riverbank Academy');
  const settingsSaved=await request('/api/school-admin/settings',{token:schoolToken,method:'PUT',body:{name:'Riverbank Academy Updated',contact_name:'Updated Contact',contact_email:'updated-riverbank@example.test',contact_phone:'+8801811111111',country:'Bangladesh',address:'Main Road',academic_year:'2027',logo_url:''}});
  assert.equal(settingsSaved.status,200);
  assert.equal(settingsSaved.data.school.name,'Riverbank Academy Updated');
  assert.equal(settingsSaved.data.settings.address,'Main Road');
  assert.equal((await request('/api/school-admin/settings',{token:otherLogin.data.token})).data.school.name,'Hilltop School','school settings must be isolated by tenant');
  const invalidLogo=await request('/api/school-admin/settings',{token:schoolToken,method:'PUT',body:{name:'X',contact_name:'Y',contact_email:'x@example.test',contact_phone:'1',country:'Bangladesh',logo_url:'javascript:alert(1)'}});
  assert.equal(invalidLogo.status,400,'only HTTPS logo URLs should be accepted');
  await request('/api/platform/schools/'+approved.data.school.id,{token,method:'PATCH',body:{status:'suspended',plan:'Premium'}});
  assert.equal((await request('/api/school-admin/me',{token:schoolToken})).status,403,'suspended school admin sessions must be rejected');
});
