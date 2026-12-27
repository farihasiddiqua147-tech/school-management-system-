const { test } = require('node:test');
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const net = require('node:net');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');

async function freePort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => server.listen(0, '127.0.0.1', resolve).once('error', reject));
  const port = server.address().port;
  await new Promise(resolve => server.close(resolve));
  return port;
}

test('platform super-admin SaaS controls: config, plans, invoices, support and security', { timeout: 30000 }, async t => {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'school-platform-admin-'));
  const port = await freePort();
  const email = 'platform-owner@example.test';
  const password = 'test-only-strong-password-123';
  const child = spawn(process.execPath, [path.resolve(__dirname, '../server/index.js')], {
    cwd: path.resolve(__dirname, '..'),
    env: {
      ...process.env,
      PORT: String(port),
      NODE_ENV: 'test',
      JWT_SECRET: crypto.randomBytes(48).toString('hex'),
      ADMIN_EMAIL: email,
      PLATFORM_ADMIN_EMAIL: email,
      ADMIN_PASSWORD: password,
      ADMIN_NAME: 'Test Platform Owner',
      DATABASE_FILE: path.join(temp, 'school.sqlite'),
      BACKUP_DIR: path.join(temp, 'backups')
    },
    stdio: ['ignore', 'pipe', 'pipe']
  });
  let stderr = '';
  child.stderr.on('data', chunk => { stderr += chunk.toString(); });
  const base = 'http://127.0.0.1:' + port;
  let token = '';
  async function waitForServer() {
    const deadline = Date.now() + 12000;
    while (Date.now() < deadline) {
      if (child.exitCode !== null) throw new Error('Server exited before ready: ' + stderr);
      try {
        const r = await fetch(base + '/api/health');
        if (r.ok) return;
      } catch {}
      await new Promise(resolve => setTimeout(resolve, 150));
    }
    throw new Error('Server did not start: ' + stderr);
  }
  async function request(url, options = {}) {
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
  const login = await request('/api/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) });
  assert.equal(login.response.status, 200);
  assert.equal(login.body.user.isPlatformOwner, true);
  token = login.body.token;

  const denied = await fetch(base + '/api/platform/config');
  assert.equal(denied.status, 401);

  const config = await request('/api/platform/config');
  assert.equal(config.response.status, 200);
  assert.equal(config.body.config.trialDays, '30');
  const savedConfig = await request('/api/platform/config', {
    method: 'PUT',
    body: JSON.stringify({ trialDays: '14', vatPercent: '10', freeTrialEnabled: 'true', siteName: 'Test School Platform', supportEmail: 'help@example.test' })
  });
  assert.equal(savedConfig.response.status, 200);
  assert.equal(savedConfig.body.config.trialDays, '14');
  const branding = await request('/api/public/branding');
  assert.equal(branding.response.status, 200);
  assert.equal(branding.body.branding.siteName, 'Test School Platform');
  assert.equal(branding.body.branding.siteContactEmail, 'help@example.test');

  const plans = await request('/api/platform/plans');
  assert.equal(plans.response.status, 200);
  assert.ok(plans.body.plans.some(plan => plan.code === 'Premium'));

  const registration = await request('/api/public/school-registration', {
    method: 'POST',
    body: JSON.stringify({
      schoolName: 'Test School',
      contactName: 'School Contact',
      email: 'school@example.test',
      phone: '+8801700000000',
      country: 'Bangladesh',
      requestedPlan: 'Basic',
      adminPassword: 'school-admin-password-123'
    })
  });
  assert.equal(registration.response.status, 201);
  const approved = await request('/api/platform/school-registration-requests/' + registration.body.requestId, {
    method: 'PATCH',
    body: JSON.stringify({ status: 'approved', adminNote: 'Automated test approval' })
  });
  assert.equal(approved.response.status, 200);
  assert.equal(approved.body.schoolAdminCreated, true);
  const schoolId = approved.body.school.id;
  const schoolLogin = await request('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email: 'school@example.test', password: 'school-admin-password-123' })
  });
  assert.equal(schoolLogin.response.status, 200);
  assert.equal(schoolLogin.body.user.role, 'school_admin');

  const schoolTokenForModules = schoolLogin.body.token;
  const ownerTokenForModules = token;
  const initialModules = await request('/api/platform/modules');
  const enableAcademicModules = await request('/api/platform/modules', {
    method: 'PUT',
    body: JSON.stringify({ modules: initialModules.body.modules.map(module => ({
      code: module.code,
      enabled: module.enabled,
      plans: { ...module.plans, Basic: ['exams', 'library', 'inventory', 'reports', 'homework', 'timetable'].includes(module.code) ? true : module.plans.Basic }
    })) })
  });
  assert.equal(enableAcademicModules.response.status, 200);
  token = schoolTokenForModules;
  const scopedClass = await request('/api/school-admin/classes', {
    method: 'POST',
    body: JSON.stringify({ class_name: 'Class 5', section: 'A', academic_year: '2026' })
  });
  assert.equal(scopedClass.response.status, 201);
  const scopedHomework = await request('/api/school-admin/homework', {
    method: 'POST',
    body: JSON.stringify({ class_name: 'Class 5', subject: 'Mathematics', title: 'Fractions practice', description: 'Complete exercises 1–5.', due_date: '2026-12-30' })
  });
  assert.equal(scopedHomework.response.status, 201);
  const schoolHomework = await request('/api/school-admin/homework');
  assert.equal(schoolHomework.response.status, 200);
  assert.equal(schoolHomework.body.homework[0].title, 'Fractions practice');
  const scopedTimetable = await request('/api/school-admin/timetable', {
    method: 'POST',
    body: JSON.stringify({ class_name: 'Class 5', weekday: 'Monday', period: 1, subject: 'Mathematics', starts_at: '09:00', ends_at: '09:40', room: 'Room 1' })
  });
  assert.equal(scopedTimetable.response.status, 201);
  const schoolTimetable = await request('/api/school-admin/timetable');
  assert.equal(schoolTimetable.response.status, 200);
  assert.equal(schoolTimetable.body.timetable[0].subject, 'Mathematics');
  const scopedStudent = await request('/api/school-admin/students', {
    method: 'POST',
    body: JSON.stringify({ name: 'Tenant Student', class_name: 'Class 5', roll: '5', student_code: 'TENANT-STU-5' })
  });
  assert.equal(scopedStudent.response.status, 201);
  const tenantStudentId = scopedStudent.body.student.id;
  const scopedFee = await request('/api/school-admin/fees', {
    method: 'POST',
    body: JSON.stringify({ student_id: tenantStudentId, description: 'Monthly tuition', amount: 50, fee_type: 'monthly_tuition', due_date: '2026-12-31' })
  });
  assert.equal(scopedFee.response.status, 201);
  const scopedFeePayment = await request('/api/school-admin/fees/' + scopedFee.body.fee.id + '/payments', {
    method: 'POST',
    body: JSON.stringify({ amount: 20, method: 'cash', reference: 'CASH-TEST-1' })
  });
  assert.equal(scopedFeePayment.response.status, 201);
  const feeOverpayment = await request('/api/school-admin/fees/' + scopedFee.body.fee.id + '/payments', {
    method: 'POST',
    body: JSON.stringify({ amount: 40, method: 'cash' })
  });
  assert.equal(feeOverpayment.response.status, 409);
  const scopedExam = await request('/api/school-admin/exams', {
    method: 'POST',
    body: JSON.stringify({ name: 'First Term', class_name: 'Class 5', exam_date: '2026-12-20', academic_year: '2026' })
  });
  assert.equal(scopedExam.response.status, 201);
  const scopedResult = await request('/api/school-admin/results', {
    method: 'POST',
    body: JSON.stringify({ exam_id: scopedExam.body.exam.id, student_id: tenantStudentId, subject: 'Mathematics', marks: 85, max_marks: 100 })
  });
  assert.equal(scopedResult.response.status, 200);
  const resultList = await request('/api/school-admin/results?exam_id=' + scopedExam.body.exam.id);
  assert.equal(resultList.response.status, 200);
  assert.equal(resultList.body.results[0].marks, 85);
  const scopedNotice = await request('/api/school-admin/notices', {
    method: 'POST',
    body: JSON.stringify({ title: 'School closed', body: 'School will be closed on Friday.', audience: 'all' })
  });
  assert.equal(scopedNotice.response.status, 201);
  const scopedBook = await request('/api/school-admin/library/books', {
    method: 'POST',
    body: JSON.stringify({ title: 'Science Book', isbn: 'SCHOOL-ISBN-1', copies_total: 2 })
  });
  assert.equal(scopedBook.response.status, 201);
  const scopedLoan = await request('/api/school-admin/library/loans', {
    method: 'POST',
    body: JSON.stringify({ book_id: scopedBook.body.book.id, student_id: tenantStudentId, issued_on: '2026-12-27', due_on: '2027-01-10' })
  });
  assert.equal(scopedLoan.response.status, 201);
  const returnBook = await request('/api/school-admin/library/loans/' + scopedLoan.body.id + '/return', { method: 'POST', body: JSON.stringify({}) });
  assert.equal(returnBook.response.status, 200);
  const scopedInventory = await request('/api/school-admin/inventory', {
    method: 'POST',
    body: JSON.stringify({ item_name: 'Classroom chairs', quantity: 12, unit: 'piece' })
  });
  assert.equal(scopedInventory.response.status, 201);
  const schoolReports = await request('/api/school-admin/reports');
  assert.equal(schoolReports.response.status, 200);
  assert.equal(schoolReports.body.students, 1);
  token = ownerTokenForModules;

  const coupon = await request('/api/platform/coupons', {
    method: 'POST',
    body: JSON.stringify({ code: 'SAVE10', discountType: 'percent', discountValue: 10, currency: 'BDT', maxRedemptions: 5 })
  });
  assert.equal(coupon.response.status, 201);

  const invoice = await request('/api/platform/invoices', {
    method: 'POST',
    body: JSON.stringify({ schoolId, amount: 1000, currency: 'BDT', couponCode: 'SAVE10' })
  });
  assert.equal(invoice.response.status, 201);
  assert.equal(invoice.body.subtotal, 1000);
  assert.equal(invoice.body.discount, 100);
  assert.equal(invoice.body.vat, 90);
  assert.equal(invoice.body.total, 990);

  const countryPrice = await request('/api/platform/country-pricing', {
    method: 'PUT',
    body: JSON.stringify({ country: 'Bangladesh', planCode: 'Basic', monthlyPrice: 700, currency: 'BDT', active: true })
  });
  assert.equal(countryPrice.response.status, 200);
  const autoPricedInvoice = await request('/api/platform/invoices', {
    method: 'POST',
    body: JSON.stringify({ schoolId, amount: '', currency: 'BDT' })
  });
  assert.equal(autoPricedInvoice.response.status, 201);
  assert.equal(autoPricedInvoice.body.subtotal, 700);
  assert.equal(autoPricedInvoice.body.total, 770);

  const ownerToken = token;
  token = schoolLogin.body.token;
  const schoolInvoices = await request('/api/school-admin/invoices');
  assert.equal(schoolInvoices.response.status, 200);
  assert.ok(schoolInvoices.body.invoices.some(item => item.id === autoPricedInvoice.body.invoiceId));
  const paymentRequest = await request('/api/school-admin/payment-requests', {
    method: 'POST',
    body: JSON.stringify({ invoiceId: autoPricedInvoice.body.invoiceId, method: 'bkash', transactionId: 'TEST-TXN-20261227', proofUrl: 'https://example.test/proof.png', payerNote: 'Automated payment verification test' })
  });
  assert.equal(paymentRequest.response.status, 201);
  const duplicatePayment = await request('/api/school-admin/payment-requests', {
    method: 'POST',
    body: JSON.stringify({ invoiceId: invoice.body.invoiceId, method: 'bkash', transactionId: 'TEST-TXN-20261227' })
  });
  assert.equal(duplicatePayment.response.status, 409);
  token = ownerToken;
  const paymentRequests = await request('/api/platform/payment-requests?status=pending');
  assert.equal(paymentRequests.response.status, 200);
  assert.ok(paymentRequests.body.requests.some(item => item.id === paymentRequest.body.id));
  const approvedPayment = await request('/api/platform/payment-requests/' + paymentRequest.body.id, {
    method: 'PATCH',
    body: JSON.stringify({ status: 'approved', reviewNote: 'Test provider transaction manually verified' })
  });
  assert.equal(approvedPayment.response.status, 200);
  const activeSchoolRecord = await request('/api/platform/schools');
  const activeSchoolDetails = activeSchoolRecord.body.schools.find(item => item.id === schoolId);
  assert.equal(activeSchoolDetails.status, 'active');
  assert.ok(activeSchoolDetails.subscription_started_at);
  assert.ok(activeSchoolDetails.subscription_ends_at);
  const planList = await request('/api/platform/plans');
  assert.equal(planList.response.status, 200);
  assert.equal(planList.body.plans.find(item => item.code === 'Basic').duration_days, 30);
  const paidInvoices = await request('/api/platform/invoices');
  assert.equal(paidInvoices.body.invoices.find(item => item.id === autoPricedInvoice.body.invoiceId).status, 'paid');
  const activeSchools = await request('/api/platform/schools');
  assert.equal(activeSchools.body.schools.find(item => item.id === schoolId).status, 'active');
  const notificationsAfterPayment = await request('/api/platform/notifications');
  assert.ok(notificationsAfterPayment.body.notifications.some(item => item.kind === 'payment_confirmed'));
  const refundPayment = await request('/api/platform/payment-requests/' + paymentRequest.body.id, {
    method: 'PATCH',
    body: JSON.stringify({ status: 'refunded', reviewNote: 'Test refund record' })
  });
  assert.equal(refundPayment.response.status, 200);
  const refundedInvoices = await request('/api/platform/invoices');
  assert.equal(refundedInvoices.body.invoices.find(item => item.id === autoPricedInvoice.body.invoiceId).status, 'refunded');

  token = schoolLogin.body.token;
  const featureRequest = await request('/api/school-admin/feature-requests', {
    method: 'POST',
    body: JSON.stringify({ title: 'Term-wise academic report', category: 'reports', description: 'Add term-wise report export for this school.' })
  });
  assert.equal(featureRequest.response.status, 201);
  const schoolNotices = await request('/api/school-admin/notifications');
  assert.equal(schoolNotices.response.status, 200);
  assert.ok(schoolNotices.body.notifications.some(item => item.kind === 'payment_confirmed'));
  token = ownerToken;
  const platformFeatureRequests = await request('/api/platform/feature-requests?status=open');
  assert.equal(platformFeatureRequests.response.status, 200);
  assert.ok(platformFeatureRequests.body.requests.some(item => item.id === featureRequest.body.id));
  const featureUpdate = await request('/api/platform/feature-requests/' + featureRequest.body.id, {
    method: 'PATCH',
    body: JSON.stringify({ status: 'planned', adminNote: 'Consider for next release' })
  });
  assert.equal(featureUpdate.response.status, 200);
  const reminders = await request('/api/platform/notifications/run-reminders', { method: 'POST', body: JSON.stringify({}) });
  assert.equal(reminders.response.status, 200);

  const tickets = await request('/api/platform/support-tickets', {
    method: 'POST',
    body: JSON.stringify({ schoolId, subject: 'Need help', message: 'Test support ticket', priority: 'high' })
  });
  assert.equal(tickets.response.status, 201);
  const reply = await request('/api/platform/support-tickets/' + tickets.body.id + '/replies', {
    method: 'POST',
    body: JSON.stringify({ message: 'Internal test note', internal: true })
  });
  assert.equal(reply.response.status, 201);
  const replies = await request('/api/platform/support-tickets/' + tickets.body.id + '/replies');
  assert.equal(replies.response.status, 200);
  assert.equal(replies.body.replies[0].internal, true);

  const badLogin = await request('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email: 'nobody@example.test', password: 'wrong-password' })
  });
  assert.equal(badLogin.response.status, 401);
  const events = await request('/api/platform/security-events');
  assert.equal(events.response.status, 200);
  assert.ok(events.body.events.some(event => event.event_type === 'failed_login'));

  const reports = await request('/api/platform/reports');
  assert.equal(reports.response.status, 200);
  assert.equal(reports.body.schoolCounts.total, 1);

  const dashboard = await request('/api/platform/dashboard');
  assert.equal(dashboard.response.status, 200);
  assert.equal(dashboard.body.schoolCounts.total, 1);
  assert.equal(dashboard.body.pendingApprovals, 0);

  const modules = await request('/api/platform/modules');
  assert.equal(modules.response.status, 200);
  assert.ok(modules.body.modules.some(module => module.code === 'attendance'));
  const moduleSave = await request('/api/platform/modules', {
    method: 'PUT',
    body: JSON.stringify({ modules: modules.body.modules.map(module => ({
      code: module.code,
      enabled: module.code !== 'attendance',
      plans: { ...module.plans, Basic: module.code !== 'attendance', Trial: ['fees', 'library'].includes(module.code) ? true : module.plans.Trial }
    })) })
  });
  assert.equal(moduleSave.response.status, 200);
  const disabledModules = await request('/api/platform/modules');
  assert.equal(disabledModules.body.modules.find(module => module.code === 'attendance').enabled, false);

  const announcement = await request('/api/platform/announcements', {
    method: 'POST',
    body: JSON.stringify({ title: 'School platform maintenance', message: 'A planned update is coming.', audience: 'all', status: 'published' })
  });
  assert.equal(announcement.response.status, 201);
  const schoolToken = (await request('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email: 'school@example.test', password: 'school-admin-password-123' })
  })).body.token;
  const platformToken = token;
  token = schoolToken;
  const schoolAnnouncements = await request('/api/school-admin/announcements');
  assert.equal(schoolAnnouncements.response.status, 200);
  assert.ok(schoolAnnouncements.body.announcements.some(item => item.title === 'School platform maintenance'));
  const restrictedModule = await request('/api/school-admin/attendance');
  assert.equal(restrictedModule.response.status, 403);
  token = platformToken;

  const health = await request('/api/platform/system-health');
  assert.equal(health.response.status, 200);
  assert.equal(health.body.application, 'online');
  assert.equal(health.body.databaseIntegrity, 'ok');
  const csv = await fetch(base + '/api/platform/reports.csv', { headers: { Authorization: 'Bearer ' + token } });
  assert.equal(csv.status, 200);
  assert.match(csv.headers.get('content-type'), /text\/csv/);
  assert.match(await csv.text(), /Test School/);

  const backup = await request('/api/platform/backups', { method: 'POST', body: JSON.stringify({}) });
  assert.equal(backup.response.status, 201);
  assert.ok(backup.body.backup.name.endsWith('.sqlite'));
  const backups = await request('/api/platform/backups');
  assert.equal(backups.response.status, 200);
  assert.ok(backups.body.backups.some(item => item.name === backup.body.backup.name));
  const backupDownload = await fetch(base + '/api/platform/backups/' + encodeURIComponent(backup.body.backup.name) + '/download', { headers: { Authorization: 'Bearer ' + token } });
  assert.equal(backupDownload.status, 200);
  assert.ok((await backupDownload.arrayBuffer()).byteLength > 0);

  await request('/api/platform/config', {
    method: 'PUT',
    body: JSON.stringify({ approvalRequired: 'false' })
  });
  const autoRegistration = await request('/api/public/school-registration', {
    method: 'POST',
    body: JSON.stringify({
      schoolName: 'Auto School',
      contactName: 'Auto Contact',
      email: 'auto-school@example.test',
      phone: '+8801700000001',
      country: 'Bangladesh',
      requestedPlan: 'Trial',
      adminPassword: 'auto-school-password-123'
    })
  });
  assert.equal(autoRegistration.response.status, 201);
  assert.equal(autoRegistration.body.autoApproved, true);
  const autoLogin = await request('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email: 'auto-school@example.test', password: 'auto-school-password-123' })
  });
  assert.equal(autoLogin.response.status, 200);

  token = autoLogin.body.token;
  const otherSchoolFees = await request('/api/school-admin/fees');
  assert.equal(otherSchoolFees.response.status, 200);
  assert.equal(otherSchoolFees.body.fees.length, 0);
  const crossTenantFee = await request('/api/school-admin/fees', {
    method: 'POST',
    body: JSON.stringify({ student_id: tenantStudentId, description: 'Should be blocked', amount: 10 })
  });
  assert.equal(crossTenantFee.response.status, 404);
  const otherSchoolLibrary = await request('/api/school-admin/library/books');
  assert.equal(otherSchoolLibrary.response.status, 200);
  assert.equal(otherSchoolLibrary.body.books.length, 0);
  token = ownerToken;

  await request('/api/platform/config', {
    method: 'PUT',
    body: JSON.stringify({ maintenanceMode: 'true' })
  });
  const maintenance = await fetch(base + '/api/school-admin/me');
  assert.equal(maintenance.status, 503);
  const platformStillAvailable = await request('/api/platform/config');
  assert.equal(platformStillAvailable.response.status, 200);

  token = ownerToken;
  const platformAdmin = await request('/api/platform/admins', {
    method: 'POST',
    body: JSON.stringify({ name: 'Reports Assistant', email: 'reports-assistant@example.test', password: 'assistant-password-12345', permissions: ['reports'] })
  });
  assert.equal(platformAdmin.response.status, 201);
  const adminLogin = await request('/api/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email: 'reports-assistant@example.test', password: 'assistant-password-12345' })
  });
  assert.equal(adminLogin.response.status, 200);
  assert.equal(adminLogin.body.user.isPlatformOwner, false);
  token = adminLogin.body.token;
  const allowedDashboard = await request('/api/platform/dashboard');
  assert.equal(allowedDashboard.response.status, 200);
  const deniedSchoolList = await request('/api/platform/schools');
  assert.equal(deniedSchoolList.response.status, 403);
  const deniedAdminManagement = await request('/api/platform/admins');
  assert.equal(deniedAdminManagement.response.status, 403);
  token = ownerToken;
});
