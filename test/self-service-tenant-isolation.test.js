const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const net = require('node:net');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const bcrypt = require('bcryptjs');
const Database = require('better-sqlite3');

async function freePort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => server.listen(0, '127.0.0.1', resolve).once('error', reject));
  const port = server.address().port;
  await new Promise(resolve => server.close(resolve));
  return port;
}

test('student and teacher self-service endpoints isolate academic data by school', { timeout: 30000 }, async t => {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'school-self-service-tenant-'));
  const databaseFile = path.join(temp, 'school.sqlite');
  const port = await freePort();
  const adminEmail = 'owner@tenant-test.example';
  const adminPassword = 'test-only-admin-password-123';
  const child = spawn(process.execPath, [path.resolve(__dirname, '../server/index.js')], {
    cwd: path.resolve(__dirname, '..'),
    env: {
      ...process.env,
      PORT: String(port),
      NODE_ENV: 'test',
      JWT_SECRET: crypto.randomBytes(48).toString('hex'),
      ADMIN_EMAIL: adminEmail,
      PLATFORM_ADMIN_EMAIL: adminEmail,
      ADMIN_PASSWORD: adminPassword,
      DATABASE_FILE: databaseFile,
      BACKUP_DIR: path.join(temp, 'backups')
    },
    stdio: ['ignore', 'pipe', 'pipe']
  });
  let stdout = '';
  let stderr = '';
  child.stdout.on('data', chunk => { stdout += chunk.toString(); });
  child.stderr.on('data', chunk => { stderr += chunk.toString(); });
  const base = 'http://127.0.0.1:' + port;
  async function waitForServer() {
    const deadline = Date.now() + 12000;
    while (Date.now() < deadline) {
      if (child.exitCode !== null) throw new Error('Server exited before ready: ' + stderr + stdout);
      try {
        const response = await fetch(base + '/api/health');
        if (response.ok) return;
      } catch {}
      await new Promise(resolve => setTimeout(resolve, 150));
    }
    throw new Error('Server did not start: ' + stderr + stdout);
  }
  async function request(url, options = {}, token = '') {
    const response = await fetch(base + url, {
      ...options,
      headers: {
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
        ...(options.headers || {})
      }
    });
    const body = await response.json();
    return { response, body };
  }
  t.after(async () => {
    child.kill('SIGTERM');
    await new Promise(resolve => {
      if (child.exitCode !== null) return resolve();
      child.once('exit', resolve);
      setTimeout(resolve, 2000);
    });
    fs.rmSync(temp, { recursive: true, force: true });
  });

  await waitForServer();
  const today = new Date().toISOString().slice(0,10);
  const db = new Database(databaseFile);
  try {
    const schoolInsert = db.prepare("INSERT INTO schools(name,slug,contact_name,contact_email,contact_phone,country,plan,status) VALUES(?,?,?,?,?,?,?,'active')");
    const schoolA = Number(schoolInsert.run('School A', 'school-a-tenant-test', 'Contact A', 'contact-a@tenant-test.example', '01700000001', 'Bangladesh', 'Premium').lastInsertRowid);
    const schoolB = Number(schoolInsert.run('School B', 'school-b-tenant-test', 'Contact B', 'contact-b@tenant-test.example', '01700000002', 'Bangladesh', 'Premium').lastInsertRowid);
    const makeUser = (name, email, role) => Number(db.prepare('INSERT INTO users(name,email,password_hash,role,active) VALUES(?,?,?,?,1)').run(name,email,bcrypt.hashSync('test-password-123', 4),role).lastInsertRowid);
    const studentUserA = makeUser('Student A', 'student-a@tenant-test.example', 'student');
    const studentUserB = makeUser('Student B', 'student-b@tenant-test.example', 'student');
    const teacherUserA = makeUser('Teacher A', 'teacher-a@tenant-test.example', 'teacher');
    const studentA = Number(db.prepare("INSERT INTO students(school_id,student_code,name,class_name,roll,status,user_id) VALUES(?,?,?,'Class 5','1','active',?)").run(schoolA,'STU-A','Student A',studentUserA).lastInsertRowid);
    const studentB = Number(db.prepare("INSERT INTO students(school_id,student_code,name,class_name,roll,status,user_id) VALUES(?,?,?,'Class 5','1','active',?)").run(schoolB,'STU-B','Student B',studentUserB).lastInsertRowid);
    const teacherStaff = Number(db.prepare("INSERT INTO staff(school_id,user_id,name,designation,active) VALUES(?,?,?,'Teacher',1)").run(schoolA,teacherUserA,'Teacher A').lastInsertRowid);
    db.prepare("INSERT INTO attendance(school_id,student_id,attendance_date,status,note) VALUES(?,?,?,'present','School A attendance')").run(schoolA,studentA,today);
    db.prepare("INSERT INTO attendance(school_id,student_id,attendance_date,status,note) VALUES(?,?,?,'absent','School B attendance')").run(schoolB,studentB,today);
    db.prepare("INSERT INTO fees(school_id,student_id,description,amount,paid_amount,due_date,status,fee_type) VALUES(?,?,?,100,0,?,'unpaid','monthly_tuition')").run(schoolA,studentA,'School A fee',today);
    db.prepare("INSERT INTO fees(school_id,student_id,description,amount,paid_amount,due_date,status,fee_type) VALUES(?,?,?,200,0,?,'unpaid','monthly_tuition')").run(schoolB,studentB,'School B fee',today);
    db.prepare("INSERT INTO homework(school_id,class_name,subject,title,description,due_date) VALUES(?, 'Class 5','Math','School A homework','A-only',?)").run(schoolA,today);
    db.prepare("INSERT INTO homework(school_id,class_name,subject,title,description,due_date) VALUES(?, 'Class 5','Math','School B homework','B-only',?)").run(schoolB,today);
    const examA = Number(db.prepare("INSERT INTO exams(school_id,name,class_name,exam_date,academic_year) VALUES(?, 'School A exam','Class 5',?,'2026')").run(schoolA,today).lastInsertRowid);
    const examB = Number(db.prepare("INSERT INTO exams(school_id,name,class_name,exam_date,academic_year) VALUES(?, 'School B exam','Class 5',?,'2026')").run(schoolB,today).lastInsertRowid);
    db.prepare("INSERT INTO results(school_id,exam_id,student_id,subject,marks,max_marks) VALUES(?,?,?,'Math',90,100)").run(schoolA,examA,studentA);
    db.prepare("INSERT INTO results(school_id,exam_id,student_id,subject,marks,max_marks) VALUES(?,?,?,'Math',40,100)").run(schoolB,examB,studentB);
    db.prepare("INSERT INTO school_timetable(school_id,class_name,weekday,period,subject,teacher_id,room) VALUES(?, 'Class 5','Monday',1,'Math',?,'Room A')").run(schoolA,teacherStaff);
    db.prepare("INSERT INTO notices(school_id,title,body,audience,published) VALUES(?, 'School A notice','A-only','all',1)").run(schoolA);
    db.prepare("INSERT INTO notices(school_id,title,body,audience,published) VALUES(?, 'School B notice','B-only','all',1)").run(schoolB);
    db.prepare("INSERT INTO library_books(school_id,isbn,title,author,category,copies_total,copies_available) VALUES(?,NULL,'School A book','Author A','Textbook',1,1)").run(schoolA);
    db.prepare("INSERT INTO library_books(school_id,isbn,title,author,category,copies_total,copies_available) VALUES(?,NULL,'School B book','Author B','Textbook',1,1)").run(schoolB);
  } finally {
    db.close();
  }

  async function login(email) {
    const result = await request('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password: 'test-password-123' })
    });
    assert.equal(result.response.status, 200, JSON.stringify(result.body));
    return result.body.token;
  }

  const studentTokenA = await login('student-a@tenant-test.example');
  const studentTokenB = await login('student-b@tenant-test.example');
  const teacherTokenA = await login('teacher-a@tenant-test.example');

  const studentAResult = await request('/api/student/me', {}, studentTokenA);
  assert.equal(studentAResult.response.status, 200, JSON.stringify(studentAResult.body));
  assert.equal(studentAResult.body.student.name, 'Student A');
  assert.deepEqual(studentAResult.body.attendance.map(row => row.note), ['School A attendance']);
  assert.deepEqual(studentAResult.body.fees.map(row => row.description), ['School A fee']);
  assert.deepEqual(studentAResult.body.homework.map(row => row.title), ['School A homework']);
  assert.deepEqual(studentAResult.body.results.map(row => row.exam_name), ['School A exam']);
  assert.deepEqual(studentAResult.body.timetable.map(row => row.room), ['Room A']);

  const studentBResult = await request('/api/student/me', {}, studentTokenB);
  assert.equal(studentBResult.response.status, 200, JSON.stringify(studentBResult.body));
  assert.equal(studentBResult.body.student.name, 'Student B');
  assert.deepEqual(studentBResult.body.attendance.map(row => row.note), ['School B attendance']);
  assert.deepEqual(studentBResult.body.fees.map(row => row.description), ['School B fee']);
  assert.deepEqual(studentBResult.body.homework.map(row => row.title), ['School B homework']);
  assert.deepEqual(studentBResult.body.results.map(row => row.exam_name), ['School B exam']);
  assert.deepEqual(studentBResult.body.timetable, []);

  const classStudents = await request('/api/teacher/class-students?class_name=Class%205', {}, teacherTokenA);
  assert.equal(classStudents.response.status, 200, JSON.stringify(classStudents.body));
  assert.deepEqual(classStudents.body.students.map(row => row.name), ['Student A']);

  const teacherAttendance = await request('/api/teacher/attendance?class_name=Class%205&date=' + today, {}, teacherTokenA);
  assert.equal(teacherAttendance.response.status, 200, JSON.stringify(teacherAttendance.body));
  assert.deepEqual(teacherAttendance.body.students.map(row => row.name), ['Student A']);
  assert.deepEqual(teacherAttendance.body.students.map(row => row.note), ['School A attendance']);

  const teacherTimetable = await request('/api/teacher/timetable', {}, teacherTokenA);
  assert.equal(teacherTimetable.response.status, 200, JSON.stringify(teacherTimetable.body));
  assert.deepEqual(teacherTimetable.body.timetable.map(row => row.room), ['Room A']);

  const crossSchoolAttendance = await request('/api/attendance/bulk', {
    method: 'POST',
    body: JSON.stringify({ date: today, records: [{ student_id: 2, status: 'present' }] })
  }, teacherTokenA);
  assert.equal(crossSchoolAttendance.response.status, 400);

  const studentHomework = await request('/api/homework', {}, studentTokenA);
  assert.deepEqual(studentHomework.body.homework.map(row => row.title), ['School A homework']);
  const studentExams = await request('/api/exams', {}, studentTokenA);
  assert.deepEqual(studentExams.body.exams.map(row => row.name), ['School A exam']);
  const studentResults = await request('/api/results', {}, studentTokenA);
  assert.deepEqual(studentResults.body.results.map(row => row.exam_name), ['School A exam']);
  const studentNotices = await request('/api/notices', {}, studentTokenA);
  assert.deepEqual(studentNotices.body.notices.map(row => row.title), ['School A notice']);
  const studentBooks = await request('/api/library/books', {}, studentTokenA);
  assert.deepEqual(studentBooks.body.books.map(row => row.title), ['School A book']);

  const studentBHomework = await request('/api/homework', {}, studentTokenB);
  assert.deepEqual(studentBHomework.body.homework.map(row => row.title), ['School B homework']);
  const studentBExams = await request('/api/exams', {}, studentTokenB);
  assert.deepEqual(studentBExams.body.exams.map(row => row.name), ['School B exam']);
  const studentBResults = await request('/api/results', {}, studentTokenB);
  assert.deepEqual(studentBResults.body.results.map(row => row.exam_name), ['School B exam']);
  const studentBNotices = await request('/api/notices', {}, studentTokenB);
  assert.deepEqual(studentBNotices.body.notices.map(row => row.title), ['School B notice']);
  const studentBBooks = await request('/api/library/books', {}, studentTokenB);
  assert.deepEqual(studentBBooks.body.books.map(row => row.title), ['School B book']);

  const teacherHomework = await request('/api/homework', {}, teacherTokenA);
  assert.deepEqual(teacherHomework.body.homework.map(row => row.title), ['School A homework']);
  const teacherExams = await request('/api/exams', {}, teacherTokenA);
  assert.deepEqual(teacherExams.body.exams.map(row => row.name), ['School A exam']);
});
