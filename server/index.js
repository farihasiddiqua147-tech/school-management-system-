require('dotenv').config();
const express = require('express');
const cors = require('cors');
const helmet = require('helmet');
const rateLimit = require('express-rate-limit');
const bcrypt = require('bcryptjs');
const jwt = require('jsonwebtoken');
const Database = require('better-sqlite3');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const app = express();
app.set('trust proxy', 1);
const PORT = Number(process.env.PORT || 3000);
const JWT_SECRET = process.env.JWT_SECRET;
if (!JWT_SECRET || JWT_SECRET.length < 32) {
  console.error('Set JWT_SECRET to a random secret of at least 32 characters in .env');
  process.exit(1);
}
const dbFile = path.resolve(process.env.DATABASE_FILE || './data/school.sqlite');
fs.mkdirSync(path.dirname(dbFile), { recursive: true });
const db = new Database(dbFile);
db.pragma('journal_mode = WAL');
db.pragma('foreign_keys = ON');
db.exec(fs.readFileSync(path.join(__dirname, 'schema.sql'), 'utf8'));
// Subscription dates are distinct from the initial free-trial window.
const schoolSubscriptionColumns=db.prepare('PRAGMA table_info(schools)').all().map(c=>c.name);
if(!schoolSubscriptionColumns.includes('subscription_started_at'))db.exec('ALTER TABLE schools ADD COLUMN subscription_started_at TEXT');
if(!schoolSubscriptionColumns.includes('subscription_ends_at'))db.exec('ALTER TABLE schools ADD COLUMN subscription_ends_at TEXT');
// Idempotent school tenant-registry migrations.
const registrationColumns = db.prepare("PRAGMA table_info(school_registration_requests)").all().map(c => c.name);
if (!registrationColumns.includes('approved_school_id')) db.exec("ALTER TABLE school_registration_requests ADD COLUMN approved_school_id INTEGER REFERENCES schools(id)");
if (!registrationColumns.includes('admin_password_hash')) db.exec("ALTER TABLE school_registration_requests ADD COLUMN admin_password_hash TEXT");

// Link student records to individual login accounts.
const studentColumns = db.prepare("PRAGMA table_info(students)").all().map(c => c.name);
if (!studentColumns.includes('user_id')) db.exec("ALTER TABLE students ADD COLUMN user_id INTEGER REFERENCES users(id)");
db.exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_students_user_id ON students(user_id) WHERE user_id IS NOT NULL");
const studentsSchoolColumns=db.prepare('PRAGMA table_info(students)').all().map(c=>c.name);
if(!studentsSchoolColumns.includes('school_id')) db.exec('ALTER TABLE students ADD COLUMN school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE');
db.exec('CREATE INDEX IF NOT EXISTS idx_students_school_class ON students(school_id,class_name,status)');
const staffSchoolColumns=db.prepare('PRAGMA table_info(staff)').all().map(c=>c.name);
if(!staffSchoolColumns.includes('school_id')) db.exec('ALTER TABLE staff ADD COLUMN school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE');
db.exec('CREATE INDEX IF NOT EXISTS idx_staff_school_active ON staff(school_id,active,name)');
db.exec(`CREATE TABLE IF NOT EXISTS school_settings (school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE, key TEXT NOT NULL, value TEXT NOT NULL DEFAULT '', updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(school_id,key))`);
db.exec(`CREATE TABLE IF NOT EXISTS school_timetable (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
 class_name TEXT NOT NULL,
 weekday TEXT NOT NULL CHECK(weekday IN ('Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday')),
 period INTEGER NOT NULL CHECK(period>0),
 subject TEXT NOT NULL,
 teacher_id INTEGER REFERENCES staff(id),
 starts_at TEXT,
 ends_at TEXT,
 room TEXT,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(school_id,class_name,weekday,period)
);
CREATE INDEX IF NOT EXISTS idx_school_timetable_teacher ON school_timetable(school_id,teacher_id,class_name);`);
// Tenant ownership for academic and operational tables. Legacy unscoped records remain unassigned until explicitly migrated.
for(const table of ['fees','exams','results','notices','library_books','library_loans','inventory_items','attendance','homework','timetable']){
  const cols=db.prepare('PRAGMA table_info('+table+')').all().map(c=>c.name);
  if(!cols.includes('school_id'))db.exec('ALTER TABLE '+table+' ADD COLUMN school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE');
}
db.exec(`
  CREATE INDEX IF NOT EXISTS idx_fees_school_student ON fees(school_id,student_id,status);
  CREATE INDEX IF NOT EXISTS idx_exams_school_class ON exams(school_id,class_name,exam_date);
  CREATE INDEX IF NOT EXISTS idx_results_school_exam ON results(school_id,exam_id,student_id);
  CREATE INDEX IF NOT EXISTS idx_notices_school_created ON notices(school_id,published,created_at);
  CREATE INDEX IF NOT EXISTS idx_library_books_school ON library_books(school_id,title);
  CREATE INDEX IF NOT EXISTS idx_library_loans_school ON library_loans(school_id,student_id,returned_on);
  CREATE INDEX IF NOT EXISTS idx_inventory_school ON inventory_items(school_id,item_name);
  CREATE INDEX IF NOT EXISTS idx_attendance_school_student_date ON attendance(school_id,student_id,attendance_date);
  CREATE INDEX IF NOT EXISTS idx_homework_school_class_due ON homework(school_id,class_name,due_date);
  CREATE INDEX IF NOT EXISTS idx_timetable_school_teacher_class ON timetable(school_id,teacher_id,class_name);
`);
// Idempotent fee-module migrations for existing SQLite databases.
const feeColumns = db.prepare("PRAGMA table_info(fees)").all().map(c => c.name);
if (!feeColumns.includes('fee_type')) db.exec("ALTER TABLE fees ADD COLUMN fee_type TEXT NOT NULL DEFAULT 'other'");
if (!feeColumns.includes('billing_period')) db.exec("ALTER TABLE fees ADD COLUMN billing_period TEXT");
db.exec(`
  CREATE TABLE IF NOT EXISTS fee_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fee_id INTEGER NOT NULL REFERENCES fees(id),
    receipt_no TEXT NOT NULL UNIQUE,
    amount REAL NOT NULL CHECK(amount > 0),
    method TEXT NOT NULL CHECK(method IN ('cash','bank','bkash','nagad')),
    reference TEXT,
    received_by INTEGER REFERENCES users(id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
  );
  CREATE INDEX IF NOT EXISTS idx_fee_payments_fee ON fee_payments(fee_id, created_at);
`);
db.exec(`
  CREATE TABLE IF NOT EXISTS payment_gateway_settings (
    provider TEXT PRIMARY KEY CHECK(provider IN ('bkash','nagad')),
    merchant_id TEXT NOT NULL DEFAULT '',
    encrypted_credentials TEXT NOT NULL DEFAULT '',
    enabled INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
  );
`);

// Platform-wide subscription, billing, coupon and support controls.
db.exec(`
 CREATE TABLE IF NOT EXISTS platform_system_config (
   key TEXT PRIMARY KEY,
   value TEXT NOT NULL DEFAULT '',
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_plans (
   code TEXT PRIMARY KEY CHECK(code IN ('Trial','Basic','Standard','Premium')),
   name TEXT NOT NULL,
   monthly_price REAL NOT NULL DEFAULT 0 CHECK(monthly_price>=0),
   currency TEXT NOT NULL DEFAULT 'BDT',
   max_students INTEGER NOT NULL DEFAULT 100 CHECK(max_students>=0),
   max_staff INTEGER NOT NULL DEFAULT 10 CHECK(max_staff>=0),
   features_json TEXT NOT NULL DEFAULT '[]',
   active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_country_prices (
    country TEXT NOT NULL,
    plan_code TEXT NOT NULL REFERENCES platform_plans(code) ON DELETE CASCADE,
    monthly_price REAL NOT NULL CHECK(monthly_price>=0),
    currency TEXT NOT NULL DEFAULT 'BDT',
    active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(country,plan_code)
  );
 CREATE TABLE IF NOT EXISTS platform_coupons (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   code TEXT NOT NULL UNIQUE COLLATE NOCASE,
   discount_type TEXT NOT NULL CHECK(discount_type IN ('fixed','percent')),
   discount_value REAL NOT NULL CHECK(discount_value>0),
   currency TEXT NOT NULL DEFAULT 'BDT',
   max_redemptions INTEGER NOT NULL DEFAULT 0 CHECK(max_redemptions>=0),
   redeemed_count INTEGER NOT NULL DEFAULT 0 CHECK(redeemed_count>=0),
   expires_at TEXT,
   active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_invoices (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
   invoice_no TEXT NOT NULL UNIQUE,
   amount REAL NOT NULL CHECK(amount>=0),
   currency TEXT NOT NULL DEFAULT 'BDT',
   status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','paid','overdue','cancelled','refunded')),
   due_date TEXT,
   payment_method TEXT,
   payment_reference TEXT,
   paid_at TEXT,
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE INDEX IF NOT EXISTS idx_platform_invoices_school_status ON platform_invoices(school_id,status,created_at);
 CREATE TABLE IF NOT EXISTS platform_support_tickets (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   school_id INTEGER REFERENCES schools(id) ON DELETE SET NULL,
   subject TEXT NOT NULL,
   message TEXT NOT NULL,
   priority TEXT NOT NULL DEFAULT 'normal' CHECK(priority IN ('low','normal','high','urgent')),
   status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open','in_progress','waiting','resolved','closed')),
   admin_note TEXT NOT NULL DEFAULT '',
   assigned_to TEXT NOT NULL DEFAULT '',
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_security_events (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   event_type TEXT NOT NULL,
   email TEXT NOT NULL DEFAULT '',
   ip_address TEXT NOT NULL DEFAULT '',
   user_agent TEXT NOT NULL DEFAULT '',
   details TEXT NOT NULL DEFAULT '',
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE INDEX IF NOT EXISTS idx_platform_security_events_created ON platform_security_events(created_at);
 CREATE TABLE IF NOT EXISTS platform_support_replies (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   ticket_id INTEGER NOT NULL REFERENCES platform_support_tickets(id) ON DELETE CASCADE,
   author_email TEXT NOT NULL,
   message TEXT NOT NULL,
   internal INTEGER NOT NULL DEFAULT 0 CHECK(internal IN (0,1)),
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_modules (
   code TEXT PRIMARY KEY,
   name TEXT NOT NULL,
   description TEXT NOT NULL DEFAULT '',
   enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE TABLE IF NOT EXISTS platform_plan_modules (
   plan_code TEXT NOT NULL REFERENCES platform_plans(code) ON DELETE CASCADE,
   module_code TEXT NOT NULL REFERENCES platform_modules(code) ON DELETE CASCADE,
   enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   PRIMARY KEY(plan_code,module_code)
 );
 CREATE TABLE IF NOT EXISTS platform_announcements (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   title TEXT NOT NULL,
   message TEXT NOT NULL,
   audience TEXT NOT NULL DEFAULT 'all' CHECK(audience IN ('all','trial','active','suspended','expired')),
   status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','published','archived')),
   starts_at TEXT,
   ends_at TEXT,
   created_by TEXT NOT NULL DEFAULT '',
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE INDEX IF NOT EXISTS idx_platform_announcements_status ON platform_announcements(status,starts_at,ends_at);
 CREATE TABLE IF NOT EXISTS platform_payment_requests (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   invoice_id INTEGER NOT NULL REFERENCES platform_invoices(id) ON DELETE CASCADE,
   school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
   method TEXT NOT NULL CHECK(method IN ('bkash','bank','nagad','other')),
   transaction_id TEXT NOT NULL COLLATE NOCASE UNIQUE,
   proof_url TEXT NOT NULL DEFAULT '',
   payer_note TEXT NOT NULL DEFAULT '',
   status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected','refunded')),
   reviewed_by TEXT NOT NULL DEFAULT '',
   review_note TEXT NOT NULL DEFAULT '',
   reviewed_at TEXT,
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE INDEX IF NOT EXISTS idx_platform_payment_requests_status ON platform_payment_requests(status,created_at);
 CREATE TABLE IF NOT EXISTS platform_notifications (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   school_id INTEGER REFERENCES schools(id) ON DELETE CASCADE,
   kind TEXT NOT NULL,
   dedupe_key TEXT NOT NULL UNIQUE,
   title TEXT NOT NULL,
   message TEXT NOT NULL,
   channel TEXT NOT NULL DEFAULT 'in_app',
   status TEXT NOT NULL DEFAULT 'queued' CHECK(status IN ('queued','sent','failed','read')),
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   sent_at TEXT
 );
 CREATE INDEX IF NOT EXISTS idx_platform_notifications_school ON platform_notifications(school_id,status,created_at);
 CREATE TABLE IF NOT EXISTS platform_feature_requests (
   id INTEGER PRIMARY KEY AUTOINCREMENT,
   school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
   title TEXT NOT NULL,
   category TEXT NOT NULL DEFAULT 'customization',
   description TEXT NOT NULL,
   status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open','reviewing','planned','completed','declined')),
   admin_note TEXT NOT NULL DEFAULT '',
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
 );
 CREATE INDEX IF NOT EXISTS idx_platform_feature_requests_status ON platform_feature_requests(status,created_at);
 CREATE TABLE IF NOT EXISTS platform_admin_permissions (
   user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
   permission TEXT NOT NULL CHECK(permission IN ('schools','billing','support','reports','security','modules','settings','communications')),
   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   PRIMARY KEY(user_id,permission)
 );
`);
const defaultPlans=[
 ['Trial','Trial',0,'BDT',100,10,JSON.stringify(['Free trial'])],
 ['Basic','Basic',500,'BDT',300,20,JSON.stringify(['Student management','Attendance'])],
 ['Standard','Standard',1000,'BDT',1000,60,JSON.stringify(['All Basic features','Fees and exams'])],
 ['Premium','Premium',2000,'BDT',5000,250,JSON.stringify(['All Standard features','Reports and priority support'])]
];
const seedPlan=db.prepare('INSERT OR IGNORE INTO platform_plans(code,name,monthly_price,currency,max_students,max_staff,features_json) VALUES(?,?,?,?,?,?,?)');
defaultPlans.forEach(p=>seedPlan.run(...p));
const defaultPlatformModules=[
 ['students','Student Management','Student profiles, admissions and records'],
 ['staff','Teacher & Staff Management','Teacher and employee records'],
 ['attendance','Attendance','Student and staff attendance'],
 ['classes','Classes & Subjects','Academic classes and subjects'],
 ['fees','Fees & Payments','Fee collection and payment records'],
 ['exams','Exams & Results','Exam schedules, marks and results'],
 ['reports','Academic Reports','School reports and analytics'],
 ['library','Library','Books and library circulation'],
 ['notices','Notices & Announcements','School notices and communication'],
 ['homework','Homework','Class homework and assignments'],
 ['timetable','Class Timetable','School schedule and periods'],
 ['admissions','Online Admissions','Public admission applications'],
 ['transport','Transport','Routes, vehicles and transport assignments'],
 ['inventory','Inventory','Assets and inventory records']
];
const seedModule=db.prepare('INSERT OR IGNORE INTO platform_modules(code,name,description,enabled) VALUES(?,?,?,1)');
defaultPlatformModules.forEach(m=>seedModule.run(...m));
const seedPlanModule=db.prepare('INSERT OR IGNORE INTO platform_plan_modules(plan_code,module_code,enabled) VALUES(?,?,?)');
for(const plan of ['Trial','Basic','Standard','Premium']) for(const mod of defaultPlatformModules) {
 const enabled=plan==='Premium'||(plan==='Standard'&&!['library','transport','inventory'].includes(mod[0]))||(plan==='Basic'&&['students','staff','attendance','classes','fees','notices'].includes(mod[0]))||(plan==='Trial'&&['students','staff','attendance','classes'].includes(mod[0]));
 seedPlanModule.run(plan,mod[0],enabled?1:0);
}
const defaultConfig={freeTrialEnabled:'true',trialDays:'30',approvalRequired:'true',paymentAfterTrial:'true',maintenanceMode:'false',defaultCurrency:'BDT',defaultLanguage:'bn',supportEmail:'',supportPhone:'',whatsappNumber:'',companyName:'',siteName:'School Manager',siteTagline:'',footerText:'',vatPercent:'0'};
const seedConfig=db.prepare('INSERT OR IGNORE INTO platform_system_config(key,value) VALUES(?,?)');
Object.entries(defaultConfig).forEach(([k,v])=>seedConfig.run(k,v));
const platformPlanColumns=db.prepare('PRAGMA table_info(platform_plans)').all().map(x=>x.name);
if(!platformPlanColumns.includes('duration_days'))db.exec('ALTER TABLE platform_plans ADD COLUMN duration_days INTEGER NOT NULL DEFAULT 30');
const platformInvoiceColumns=db.prepare('PRAGMA table_info(platform_invoices)').all().map(x=>x.name);
if(!platformInvoiceColumns.includes('subtotal'))db.exec('ALTER TABLE platform_invoices ADD COLUMN subtotal REAL NOT NULL DEFAULT 0');
if(!platformInvoiceColumns.includes('vat_amount'))db.exec('ALTER TABLE platform_invoices ADD COLUMN vat_amount REAL NOT NULL DEFAULT 0');
if(!platformInvoiceColumns.includes('discount_amount'))db.exec('ALTER TABLE platform_invoices ADD COLUMN discount_amount REAL NOT NULL DEFAULT 0');
if(!platformInvoiceColumns.includes('coupon_code'))db.exec('ALTER TABLE platform_invoices ADD COLUMN coupon_code TEXT');

app.use(helmet());
app.use(cors({ origin: process.env.CORS_ORIGIN ? process.env.CORS_ORIGIN.split(',').map(s => s.trim()) : true }));
// Branding images are stored as validated data URLs until a persistent object-storage adapter is configured.
app.use(express.json({ limit: '100kb', type: req => !['/api/settings','/api/platform-branding'].includes(req.path) }));
app.use('/api/auth', rateLimit({ windowMs: 15 * 60 * 1000, limit: 30, standardHeaders: true, legacyHeaders: false }));
app.use((req,res,next)=>{
  const enabled=db.prepare("SELECT value FROM platform_system_config WHERE key=?").get('maintenanceMode')?.value==='true';
  if(!enabled)return next();
  const allowed=req.path==='/api/health'||req.path==='/api/auth/login'||req.path==='/platform-control'||req.path==='/platform-control/'||req.path==='/platform-admin.html'||req.path==='/login.html'||req.path==='/api/platform-branding'||req.path==='/api/payment-gateways'||req.path.startsWith('/api/platform/')||req.path.startsWith('/src/');
  if(allowed)return next();
  if(req.path.startsWith('/api/'))return res.status(503).json({error:'সিস্টেম রক্ষণাবেক্ষণে আছে। কিছুক্ষণ পর আবার চেষ্টা করুন।',maintenanceMode:true});
  return res.status(503).send('<!doctype html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Maintenance</title><body style="font-family:system-ui;padding:32px"><h1>সিস্টেম রক্ষণাবেক্ষণে আছে</h1><p>কিছুক্ষণ পর আবার চেষ্টা করুন।</p><a href="/platform-control">Platform admin</a></body></html>');
});

const roles = ['admin','teacher','student','guardian','accountant'];
const safeUser = u => ({ id: u.id, name: u.name, email: u.email, role: u.role });
const fail = (res, status, message) => res.status(status).json({ error: message });
function auth(req,res,next) {
  const header = req.headers.authorization || '';
  if (!header.startsWith('Bearer ')) return fail(res,401,'Login required');
  try {
    const payload = jwt.verify(header.slice(7), JWT_SECRET);
    let user;
    if (payload.kind === 'school_admin') {
      const schoolAdmin=db.prepare("SELECT a.id,a.name,a.email,'school_admin' AS role,a.active,a.school_id,s.status AS school_status,s.trial_ends_at FROM school_admin_accounts a JOIN schools s ON s.id=a.school_id WHERE a.id=?").get(payload.sub);
      if (schoolAdmin) {
        const paymentAfterTrialRequired=db.prepare('SELECT value FROM platform_system_config WHERE key=?').get('paymentAfterTrial')?.value!=='false'; const trialValid=!paymentAfterTrialRequired||schoolAdmin.school_status!=='trial'||Date.parse(schoolAdmin.trial_ends_at+'Z')>=Date.now();
        if (!schoolAdmin.active || !trialValid || !['trial','active'].includes(schoolAdmin.school_status)) return fail(res,403,'এই স্কুলের অ্যাকাউন্ট বর্তমানে স্থগিত বা মেয়াদোত্তীর্ণ');
        user=schoolAdmin;
      }
    } else {
      user=db.prepare('SELECT id,name,email,role,active FROM users WHERE id=?').get(payload.sub);
    }
    if (!user || !user.active) return fail(res,401,'Account unavailable');
    if(user.role==='school_admin'){
      const routeModules=[['/api/school-admin/students','students'],['/api/school-admin/staff','staff'],['/api/school-admin/attendance','attendance'],['/api/school-admin/classes','classes'],['/api/school-admin/subjects','classes'],['/api/school-admin/homework','homework'],['/api/school-admin/timetable','timetable'],['/api/school-admin/fees','fees'],['/api/school-admin/exams','exams'],['/api/school-admin/results','exams'],['/api/school-admin/notices','notices'],['/api/school-admin/library','library'],['/api/school-admin/inventory','inventory'],['/api/school-admin/reports','reports']];
      const moduleMatch=routeModules.find(([prefix])=>req.path===prefix||req.path.startsWith(prefix+'/'));
      if(moduleMatch){
        const school=db.prepare('SELECT plan FROM schools WHERE id=?').get(user.school_id);
        const module=db.prepare('SELECT enabled FROM platform_modules WHERE code=?').get(moduleMatch[1]);
        const planModule=school&&db.prepare('SELECT enabled FROM platform_plan_modules WHERE plan_code=? AND module_code=?').get(school.plan,moduleMatch[1]);
        if(module&&module.enabled===0)return fail(res,403,'এই মডিউলটি প্ল্যাটফর্ম থেকে বন্ধ আছে');
        if(planModule&&planModule.enabled===0)return fail(res,403,'আপনার বর্তমান প্ল্যানে এই মডিউলটি অন্তর্ভুক্ত নেই');
      }
    }
    if (user.role === 'school_admin' && !['/api/school-admin/me','/api/auth/me','/api/school-admin/settings','/api/school-admin/announcements'].includes(req.path) && !req.path.startsWith('/api/school-admin/students') && !req.path.startsWith('/api/school-admin/staff') && !req.path.startsWith('/api/school-admin/classes') && !req.path.startsWith('/api/school-admin/subjects') && !req.path.startsWith('/api/school-admin/attendance') && !req.path.startsWith('/api/school-admin/homework') && !req.path.startsWith('/api/school-admin/timetable') && !req.path.startsWith('/api/school-admin/fees') && !req.path.startsWith('/api/school-admin/exams') && !req.path.startsWith('/api/school-admin/results') && !req.path.startsWith('/api/school-admin/notices') && !req.path.startsWith('/api/school-admin/library') && !req.path.startsWith('/api/school-admin/inventory') && !req.path.startsWith('/api/school-admin/reports') && !['/api/school-admin/fees','/api/school-admin/exams','/api/school-admin/results','/api/school-admin/notices','/api/school-admin/library','/api/school-admin/inventory','/api/school-admin/reports','/api/school-admin/invoices','/api/school-admin/payment-requests','/api/school-admin/notifications','/api/school-admin/feature-requests'].includes(req.path)) return fail(res,403,'এই স্কুল অ্যাডমিন অ্যাকাউন্টের জন্য এই মডিউলগুলো এখনো সক্রিয় নয়');
    req.user = user; next();
  } catch { return fail(res,401,'Invalid or expired token'); }
}
const allow = (...allowed) => (req,res,next) => allowed.includes(req.user.role) ? next() : fail(res,403,'Insufficient permission');
const asyncRoute = fn => (req,res,next) => Promise.resolve(fn(req,res,next)).catch(next);
const parseId = value => /^\d+$/.test(String(value)) && Number(value) > 0 ? Number(value) : null;
function validateBody(req,res,next) {
  if (!req.body || typeof req.body !== 'object' || Array.isArray(req.body)) return fail(res,400,'JSON object required');
  next();
}
app.get('/api/health',(req,res)=>res.json({ok:true,service:'school-management-api'}));

app.use('/api/public/school-registration', rateLimit({ windowMs: 60 * 60 * 1000, limit: 8, standardHeaders: true, legacyHeaders: false }));
app.post('/api/public/school-registration', validateBody, (req,res)=>{
  const schoolName=String(req.body.schoolName||'').trim();
  const contactName=String(req.body.contactName||'').trim();
  const email=String(req.body.email||'').trim().toLowerCase();
  const phone=String(req.body.phone||'').trim();
  const country=String(req.body.country||'Bangladesh').trim();
  const requestedPlan=String(req.body.requestedPlan||'Trial').trim();
  const adminPassword=String(req.body.adminPassword||'');
  const approvalRequired=db.prepare("SELECT value FROM platform_system_config WHERE key=?").get('approvalRequired')?.value!=='false';
  if(!schoolName||schoolName.length>180||!contactName||contactName.length>120||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||email.length>254||!phone||phone.length>40||country.length>80||!['Trial','Basic','Standard','Premium'].includes(requestedPlan)|| (adminPassword.length>0&&(adminPassword.length<12||adminPassword.length>200))) {
    return fail(res,400,'স্কুলের নাম, যোগাযোগকারীর নাম, সঠিক ইমেইল ও ফোন নম্বর দিন। পাসওয়ার্ড দিলে কমপক্ষে ১২ অক্ষরের হতে হবে।');
  }
  if(!approvalRequired&&!adminPassword)return fail(res,400,'স্বয়ংক্রিয় অনুমোদন চালু আছে—অন্তত ১২ অক্ষরের স্কুল অ্যাডমিন পাসওয়ার্ড দিন।');
  if(adminPassword&&(db.prepare('SELECT id FROM users WHERE email=?').get(email)||db.prepare('SELECT id FROM school_admin_accounts WHERE email=?').get(email)))return fail(res,409,'এই ইমেইলটি আগে থেকেই ব্যবহৃত হচ্ছে।');
  const adminPasswordHash=adminPassword?bcrypt.hashSync(adminPassword,12):null;
  if(approvalRequired){
    const info=db.prepare('INSERT INTO school_registration_requests(school_name,contact_name,email,phone,country,requested_plan,admin_password_hash) VALUES(?,?,?,?,?,?,?)').run(schoolName,contactName,email,phone,country,requestedPlan,adminPasswordHash);
    return res.status(201).json({ok:true,requestId:Number(info.lastInsertRowid),message:'আবেদন জমা হয়েছে। অনুমোদনের পর স্কুল অ্যাডমিন অ্যাকাউন্ট সক্রিয় হবে।'});
  }
  const base=schoolName.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,45)||'school';
  const slug=base+'-'+crypto.randomBytes(4).toString('hex');
  const trialDays=Math.max(0,Math.min(90,Number(db.prepare("SELECT value FROM platform_system_config WHERE key=?").get('trialDays')?.value??30)||0));
  const trialEnabled=db.prepare("SELECT value FROM platform_system_config WHERE key=?").get('freeTrialEnabled')?.value!=='false';
  const schoolStatus=trialEnabled&&trialDays>0?'trial':'active';
  const tx=db.transaction(()=>{
    const request=db.prepare("INSERT INTO school_registration_requests(school_name,contact_name,email,phone,country,requested_plan,status,admin_password_hash,admin_note) VALUES(?,?,?,?,?,?,'approved',?,'Auto-approved by platform policy')").run(schoolName,contactName,email,phone,country,requestedPlan,adminPasswordHash);
    const school=db.prepare("INSERT INTO schools(name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at) VALUES(?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP,datetime('now',?))").run(schoolName,slug,contactName,email,phone,country,requestedPlan,schoolStatus,'+'+trialDays+' days');
    const schoolId=Number(school.lastInsertRowid);
    db.prepare('INSERT INTO school_admin_accounts(school_id,name,email,password_hash) VALUES(?,?,?,?)').run(schoolId,contactName,email,adminPasswordHash);
    db.prepare('UPDATE school_registration_requests SET approved_school_id=? WHERE id=?').run(schoolId,request.lastInsertRowid);
    return {requestId:Number(request.lastInsertRowid),schoolId};
  });
  try{
    const result=tx();
    res.status(201).json({ok:true,requestId:result.requestId,schoolId:result.schoolId,autoApproved:true,message:'স্কুল অনুমোদিত হয়েছে। এখন লগইন পেজ থেকে আপনার ইমেইল ও তৈরি করা পাসওয়ার্ড দিয়ে প্রবেশ করুন।'});
  }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই ইমেইল বা স্কুলের স্লাগ আগে থেকেই ব্যবহৃত হচ্ছে।');throw e;}
});
function requirePlatformOwner(req,res,next) {
  const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();
  if(ownerEmail&&req.user.email.toLowerCase()===ownerEmail)return next();
  if(req.path.startsWith('/api/platform/backups'))return fail(res,403,'শুধু মূল মালিক অ্যাডমিন ব্যাকআপ পরিচালনা করতে পারবেন');
  if(req.path.startsWith('/api/platform/admins'))return fail(res,403,'শুধু মূল প্ল্যাটফর্ম মালিক অ্যাডমিন অ্যাকাউন্ট পরিচালনা করতে পারবেন');
  const rules=[
    ['/api/platform/school-registration-requests','schools'],['/api/platform/schools','schools'],
    ['/api/platform/invoices','billing'],['/api/platform/payment-requests','billing'],['/api/platform/plans','billing'],['/api/platform/country-pricing','billing'],['/api/platform/coupons','billing'],
    ['/api/platform/support-tickets','support'],
    ['/api/platform/reports','reports'],['/api/platform/dashboard','reports'],['/api/platform/system-health','reports'],
    ['/api/platform/security-events','security'],['/api/platform/audit-logs','security'],
    ['/api/platform/modules','modules'],
    ['/api/platform/config','settings'],['/api/platform-branding','settings'],
    ['/api/platform/announcements','communications'],['/api/platform/feature-requests','support'],['/api/platform/notifications','communications']
  ];
  const rule=rules.find(([prefix])=>req.path===prefix||req.path.startsWith(prefix+'/'));
  const granted=rule&&db.prepare('SELECT 1 FROM platform_admin_permissions WHERE user_id=? AND permission=?').get(req.user.id,rule[1]);
  if(!granted)return fail(res,403,'এই প্ল্যাটফর্ম ফিচারের অনুমতি নেই');
  next();
}
app.get('/api/platform/school-registration-requests',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const status=String(req.query.status||'').trim();
  if(status&&!['pending','contacted','approved','rejected'].includes(status)) return fail(res,400,'Invalid status');
  const requestColumns='id,school_name,contact_name,email,phone,country,requested_plan,status,admin_note,approved_school_id,created_at,updated_at'; const requests=status?db.prepare('SELECT '+requestColumns+' FROM school_registration_requests WHERE status=? ORDER BY created_at DESC LIMIT 500').all(status):db.prepare('SELECT '+requestColumns+' FROM school_registration_requests ORDER BY created_at DESC LIMIT 500').all();
  res.json({requests});
});
app.patch('/api/platform/school-registration-requests/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||'').trim(),adminNote=String(req.body.adminNote||'').trim();
  if(!id||!['pending','contacted','approved','rejected'].includes(status)||adminNote.length>2000) return fail(res,400,'Valid request id, status and note are required');
  const request=db.prepare('SELECT * FROM school_registration_requests WHERE id=?').get(id);
  if(!request) return fail(res,404,'Registration request not found');
  let approvedSchoolId=request.approved_school_id||null;
  let adminCreated=false;
  if(status==='approved'&&!approvedSchoolId){
    const base=String(request.school_name).toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,45)||'school';
    const slug=base+'-'+crypto.randomBytes(4).toString('hex');
    const trialConfig=db.prepare("SELECT value FROM platform_system_config WHERE key=?").get("trialDays"); const trialDays=Math.max(0,Math.min(90,Number(trialConfig?.value??30)||0)); const trialEnabled=db.prepare("SELECT value FROM platform_system_config WHERE key=?").get("freeTrialEnabled")?.value!=="false"; const createSchool=db.prepare("INSERT INTO schools(name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at) VALUES(?,?,?,?,?,?,?, ?,CURRENT_TIMESTAMP,datetime('now',?))");
    const tx=db.transaction(()=>{
      const initialStatus=trialEnabled&&trialDays>0?'trial':'active'; const created=createSchool.run(request.school_name,slug,request.contact_name,request.email,request.phone,request.country,request.requested_plan,initialStatus,'+'+trialDays+' days');
      approvedSchoolId=Number(created.lastInsertRowid);
      if(request.admin_password_hash){ db.prepare('INSERT INTO school_admin_accounts(school_id,name,email,password_hash) VALUES(?,?,?,?)').run(approvedSchoolId,request.contact_name,request.email,request.admin_password_hash); adminCreated=true; }
      db.prepare('UPDATE school_registration_requests SET status=?,admin_note=?,approved_school_id=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,adminNote,approvedSchoolId,id);
    });
    tx();
  }else{
    db.prepare('UPDATE school_registration_requests SET status=?,admin_note=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,adminNote,id);
  }
  writePlatformAudit(req,'school_registration_status_changed','registration_request',id,{status,approvedSchoolId});
  const safeRequest=db.prepare('SELECT id,school_name,contact_name,email,phone,country,requested_plan,status,admin_note,approved_school_id,created_at,updated_at FROM school_registration_requests WHERE id=?').get(id);
  res.json({ok:true,request:safeRequest,school:approvedSchoolId?db.prepare('SELECT id,name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at,created_at FROM schools WHERE id=?').get(approvedSchoolId):null,schoolAdminCreated:adminCreated,message:status==='approved'?(adminCreated?'স্কুল অনুমোদিত হয়েছে এবং স্কুল অ্যাডমিন অ্যাকাউন্ট তৈরি হয়েছে।':'স্কুল রেজিস্ট্রি তৈরি হয়েছে। স্কুল অ্যাডমিন অ্যাকাউন্ট ম্যানুয়ালি তৈরি করতে হবে।'):'আবেদনের স্ট্যাটাস আপডেট হয়েছে.'});
});
app.post('/api/platform/schools/:id/admin',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const schoolId=parseId(req.params.id),name=String(req.body.name||'').trim(),email=String(req.body.email||'').trim().toLowerCase(),password=String(req.body.password||'');
  if(!schoolId||!name||name.length>120||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||email.length>254||password.length<12||password.length>200) return fail(res,400,'স্কুল অ্যাডমিনের নাম, সঠিক ইমেইল ও কমপক্ষে ১২ অক্ষরের পাসওয়ার্ড দিন');
  const school=db.prepare('SELECT id,name,status,trial_ends_at FROM schools WHERE id=?').get(schoolId);
  if(!school)return fail(res,404,'School not found');
  if(!['trial','active'].includes(school.status)||(school.status==='trial'&&Date.parse(school.trial_ends_at+'Z')<Date.now()))return fail(res,409,'এই স্কুলের ট্রায়াল/সাবস্ক্রিপশন সক্রিয় নয়');
  const existing=db.prepare('SELECT id FROM school_admin_accounts WHERE school_id=?').get(schoolId);
  if(existing)return fail(res,409,'এই স্কুলের অ্যাডমিন অ্যাকাউন্ট ইতিমধ্যে আছে');
  try{
    const created=db.prepare('INSERT INTO school_admin_accounts(school_id,name,email,password_hash) VALUES(?,?,?,?)').run(schoolId,name,email,bcrypt.hashSync(password,12));
    writePlatformAudit(req,'school_admin_created','school',schoolId,{adminEmail:email});
   res.status(201).json({ok:true,schoolAdmin:{id:Number(created.lastInsertRowid),schoolId,name,email,role:'school_admin'},message:'স্কুল অ্যাডমিন অ্যাকাউন্ট তৈরি হয়েছে। নিরাপদে পাসওয়ার্ডটি স্কুল কর্তৃপক্ষকে দিন।'});
  }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই ইমেইল বা স্কুলের অ্যাডমিন অ্যাকাউন্ট আগে থেকেই আছে');throw e;}
});
app.get('/api/school-admin/students',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const q=String(req.query.q||'').trim(),className=String(req.query.className||'').trim(),status=String(req.query.status||'active').trim();
  if(!['active','inactive','all'].includes(status))return fail(res,400,'Invalid student status');
  let sql='SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,created_at FROM students WHERE school_id=?',args=[req.user.school_id];
  if(status!=='all'){sql+=' AND status=?';args.push(status);}
  if(className){sql+=' AND class_name=?';args.push(className);}
  if(q){sql+=' AND (name LIKE ? OR student_code LIKE ? OR roll LIKE ?)';args.push('%'+q+'%','%'+q+'%','%'+q+'%');}
  res.json({students:db.prepare(sql+' ORDER BY class_name,roll LIMIT 500').all(...args)});
});
app.post('/api/school-admin/students',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,name=String(b.name||'').trim(),className=String(b.class_name||'').trim(),roll=String(b.roll||'').trim(),code=String(b.student_code||'').trim();
  const guardianName=String(b.guardian_name||'').trim(),guardianPhone=String(b.guardian_phone||'').trim();
  if(!name||name.length>180||!className||className.length>80||!roll||roll.length>40||code.length>60||guardianName.length>120||guardianPhone.length>40)return fail(res,400,'শিক্ষার্থীর নাম, শ্রেণি ও রোল সঠিকভাবে দিন');
  const schoolPlan=db.prepare('SELECT s.plan,p.max_students,p.active AS plan_active FROM schools s LEFT JOIN platform_plans p ON p.code=s.plan WHERE s.id=?').get(req.user.school_id);
  const studentLimit=schoolPlan?.max_students??100;
  if(schoolPlan?.plan_active===0)return fail(res,403,'এই সাবস্ক্রিপশন প্ল্যান বর্তমানে বন্ধ আছে। প্ল্যাটফর্ম অ্যাডমিনের সঙ্গে যোগাযোগ করুন।');
  const activeStudents=db.prepare("SELECT COUNT(*) AS count FROM students WHERE school_id=? AND status='active'").get(req.user.school_id).count;
  if(studentLimit>0&&activeStudents>=studentLimit)return fail(res,409,'আপনার প্ল্যানের শিক্ষার্থী সীমা পূর্ণ হয়েছে। প্ল্যান আপগ্রেড করুন।');
  try{
    const result=db.prepare('INSERT INTO students(school_id,student_code,name,class_name,roll,guardian_name,guardian_phone) VALUES(?,?,?,?,?,?,?)').run(req.user.school_id,code||null,name,className,roll,guardianName||null,guardianPhone||null);
    res.status(201).json({student:db.prepare('SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,created_at FROM students WHERE id=? AND school_id=?').get(result.lastInsertRowid,req.user.school_id)});
  }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই শিক্ষার্থী কোড আগে থেকেই ব্যবহৃত হয়েছে');throw e;}
});
app.patch('/api/school-admin/students/:id',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid student id');
  const keys=['student_code','name','class_name','roll','guardian_name','guardian_phone','status'];
  const updates=keys.filter(k=>req.body[k]!==undefined);
  if(!updates.length)return fail(res,400,'No editable fields supplied');
  const values=updates.map(k=>req.body[k]);
  if(updates.includes('status')&&!['active','inactive'].includes(String(req.body.status)))return fail(res,400,'Invalid student status');
  const result=db.prepare('UPDATE students SET '+updates.map(k=>k+'=?').join(',')+' WHERE id=? AND school_id=?').run(...values,id,req.user.school_id);
  if(!result.changes)return fail(res,404,'Student not found for this school');
  res.json({student:db.prepare('SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,created_at FROM students WHERE id=? AND school_id=?').get(id,req.user.school_id)});
});

app.get('/api/school-admin/staff',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({staff:db.prepare('SELECT id,name,designation,phone,joined_on,active,created_at FROM staff WHERE school_id=? ORDER BY name LIMIT 500').all(req.user.school_id)});
});
app.post('/api/school-admin/staff',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,name=String(b.name||'').trim(),designation=String(b.designation||'').trim(),phone=String(b.phone||'').trim(),joinedOn=String(b.joined_on||'').trim();
  if(!name||name.length>180||!designation||designation.length>120||phone.length>40||joinedOn.length>20)return fail(res,400,'শিক্ষকের নাম ও পদবি সঠিকভাবে দিন');
  const schoolPlan=db.prepare('SELECT s.plan,p.max_staff,p.active AS plan_active FROM schools s LEFT JOIN platform_plans p ON p.code=s.plan WHERE s.id=?').get(req.user.school_id);
  const staffLimit=schoolPlan?.max_staff??10;
  if(schoolPlan?.plan_active===0)return fail(res,403,'এই সাবস্ক্রিপশন প্ল্যান বর্তমানে বন্ধ আছে। প্ল্যাটফর্ম অ্যাডমিনের সঙ্গে যোগাযোগ করুন।');
  const activeStaff=db.prepare('SELECT COUNT(*) AS count FROM staff WHERE school_id=? AND active=1').get(req.user.school_id).count;
  if(staffLimit>0&&activeStaff>=staffLimit)return fail(res,409,'আপনার প্ল্যানের শিক্ষক/কর্মচারী সীমা পূর্ণ হয়েছে। প্ল্যান আপগ্রেড করুন।');
  const result=db.prepare('INSERT INTO staff(school_id,name,designation,phone,joined_on) VALUES(?,?,?,?,?)').run(req.user.school_id,name,designation,phone||null,joinedOn||null);
  res.status(201).json({staff:db.prepare('SELECT id,name,designation,phone,joined_on,active,created_at FROM staff WHERE id=? AND school_id=?').get(result.lastInsertRowid,req.user.school_id)});
});

app.get('/api/school-admin/attendance',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const date=String(req.query.date||new Date().toISOString().slice(0,10));
  const className=String(req.query.className||'').trim();
  if(!/^\d{4}-\d{2}-\d{2}$/.test(date)||Number.isNaN(Date.parse(date+'T00:00:00Z')))return fail(res,400,'তারিখ YYYY-MM-DD ফরম্যাটে দিন');
  let sql="SELECT s.id AS student_id,s.name,s.class_name,s.roll,a.status,a.note FROM students s LEFT JOIN attendance a ON a.student_id=s.id AND a.attendance_date=? WHERE s.school_id=? AND s.status='active'";
  const args=[date,req.user.school_id];
  if(className){sql+=' AND s.class_name=?';args.push(className);}
  const attendance=db.prepare(sql+' ORDER BY s.class_name,CAST(s.roll AS INTEGER),s.roll,s.name LIMIT 1000').all(...args);
  res.json({date,attendance});
});
app.get('/api/school-admin/homework',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const className=String(req.query.class_name||'').trim();
  const rows=className
    ? db.prepare('SELECT id,class_name,subject,title,description,due_date,created_at FROM homework WHERE school_id=? AND class_name=? ORDER BY due_date DESC,id DESC LIMIT 500').all(req.user.school_id,className)
    : db.prepare('SELECT id,class_name,subject,title,description,due_date,created_at FROM homework WHERE school_id=? ORDER BY due_date DESC,id DESC LIMIT 500').all(req.user.school_id);
  res.json({homework:rows});
});
app.post('/api/school-admin/homework',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const className=String(req.body.class_name||'').trim(),subject=String(req.body.subject||'').trim(),title=String(req.body.title||'').trim(),description=String(req.body.description||'').trim(),dueDate=String(req.body.due_date||'').trim()||null;
  if(!className||className.length>80||!subject||subject.length>120||!title||title.length>180||description.length>5000||(dueDate&&!/^\d{4}-\d{2}-\d{2}$/.test(dueDate)))return fail(res,400,'শ্রেণি, বিষয়, শিরোনাম ও সঠিক জমাদানের তারিখ দিন');
  const cls=db.prepare('SELECT id FROM school_classes WHERE school_id=? AND class_name=? AND active=1 LIMIT 1').get(req.user.school_id,className);
  if(!cls)return fail(res,400,'এই শ্রেণিটি আপনার স্কুলের ক্লাস তালিকায় নেই');
  const result=db.prepare('INSERT INTO homework(school_id,class_name,subject,title,description,due_date,created_by) VALUES(?,?,?,?,?,?,NULL)').run(req.user.school_id,className,subject,title,description||null,dueDate);
  res.status(201).json({ok:true,homework:db.prepare('SELECT id,class_name,subject,title,description,due_date,created_at FROM homework WHERE id=? AND school_id=?').get(result.lastInsertRowid,req.user.school_id)});
});
app.get('/api/school-admin/timetable',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const rows=db.prepare("SELECT t.id,t.class_name,t.weekday,t.period,t.subject,t.teacher_id,t.starts_at,t.ends_at,t.room,t.created_at,s.name AS teacher_name FROM school_timetable t LEFT JOIN staff s ON s.id=t.teacher_id AND s.school_id=t.school_id WHERE t.school_id=? ORDER BY t.class_name,CASE t.weekday WHEN 'Saturday' THEN 1 WHEN 'Sunday' THEN 2 WHEN 'Monday' THEN 3 WHEN 'Tuesday' THEN 4 WHEN 'Wednesday' THEN 5 WHEN 'Thursday' THEN 6 ELSE 7 END,t.period LIMIT 1000").all(req.user.school_id);
  res.json({timetable:rows});
});
app.post('/api/school-admin/timetable',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,className=String(b.class_name||'').trim(),weekday=String(b.weekday||''),period=Number(b.period),subject=String(b.subject||'').trim(),teacherId=b.teacher_id?parseId(b.teacher_id):null,startsAt=String(b.starts_at||'').trim()||null,endsAt=String(b.ends_at||'').trim()||null,room=String(b.room||'').trim();
  if(!className||className.length>80||!['Saturday','Sunday','Monday','Tuesday','Wednesday','Thursday','Friday'].includes(weekday)||!Number.isInteger(period)||period<1||period>20||!subject||subject.length>120||room.length>80||(startsAt&&!/^([01]\d|2[0-3]):[0-5]\d$/.test(startsAt))||(endsAt&&!/^([01]\d|2[0-3]):[0-5]\d$/.test(endsAt)))return fail(res,400,'শ্রেণি, দিন, পিরিয়ড, বিষয় ও সঠিক সময় দিন');
  const cls=db.prepare('SELECT id FROM school_classes WHERE school_id=? AND class_name=? AND active=1 LIMIT 1').get(req.user.school_id,className);
  if(!cls)return fail(res,400,'এই শ্রেণিটি আপনার স্কুলের ক্লাস তালিকায় নেই');
  if(teacherId&&!db.prepare('SELECT id FROM staff WHERE id=? AND school_id=? AND active=1').get(teacherId,req.user.school_id))return fail(res,400,'শিক্ষক এই স্কুলের সক্রিয় স্টাফ নন');
  try{
    const result=db.prepare('INSERT INTO school_timetable(school_id,class_name,weekday,period,subject,teacher_id,starts_at,ends_at,room) VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(school_id,class_name,weekday,period) DO UPDATE SET subject=excluded.subject,teacher_id=excluded.teacher_id,starts_at=excluded.starts_at,ends_at=excluded.ends_at,room=excluded.room').run(req.user.school_id,className,weekday,period,subject,teacherId,startsAt,endsAt,room||null);
    res.status(201).json({ok:true,id:Number(result.lastInsertRowid),message:'ক্লাস রুটিন সংরক্ষণ হয়েছে।'});
  }catch(e){return fail(res,400,'রুটিন সংরক্ষণ করা যায়নি: '+e.message);}
});
app.post('/api/school-admin/attendance/bulk',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const date=String(req.body.date||'').trim(),records=req.body.records;
  if(!/^\d{4}-\d{2}-\d{2}$/.test(date)||Number.isNaN(Date.parse(date+'T00:00:00Z')))return fail(res,400,'তারিখ YYYY-MM-DD ফরম্যাটে দিন');
  if(!Array.isArray(records)||records.length<1||records.length>500)return fail(res,400,'১ থেকে ৫০০টি উপস্থিতির রেকর্ড দিন');
  const normalized=[];
  for(const r of records){
    const studentId=parseId(r.student_id),status=String(r.status||'');
    if(!studentId||!['present','absent','late','leave'].includes(status))return fail(res,400,'শিক্ষার্থী বা উপস্থিতির অবস্থা সঠিক নয়');
    const student=db.prepare("SELECT id FROM students WHERE id=? AND school_id=? AND status='active'").get(studentId,req.user.school_id);
    if(!student)return fail(res,403,'অন্য স্কুলের বা নিষ্ক্রিয় শিক্ষার্থীর উপস্থিতি পরিবর্তন করা যাবে না');
    normalized.push({studentId,status,note:String(r.note||'').trim().slice(0,500)||null});
  }
  const save=db.prepare("INSERT INTO attendance(school_id,student_id,attendance_date,status,note,marked_by) VALUES(?,?,?,?,?,NULL) ON CONFLICT(student_id,attendance_date) DO UPDATE SET school_id=excluded.school_id,status=excluded.status,note=excluded.note,marked_by=NULL");
  const tx=db.transaction(()=>normalized.forEach(r=>save.run(req.user.school_id,r.studentId,date,r.status,r.note)));
  tx();
  res.json({ok:true,date,saved:normalized.length});
});

app.get('/api/school-admin/classes',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({classes:db.prepare('SELECT id,class_name,section,academic_year,active,created_at FROM school_classes WHERE school_id=? ORDER BY class_name,section LIMIT 500').all(req.user.school_id)});
});
app.post('/api/school-admin/classes',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const className=String(req.body.class_name||'').trim(),section=String(req.body.section||'').trim(),year=String(req.body.academic_year||'').trim();
  if(!className||className.length>80||section.length>40||year.length>40)return fail(res,400,'শ্রেণির নাম সঠিকভাবে দিন');
  try{
    const result=db.prepare('INSERT INTO school_classes(school_id,class_name,section,academic_year) VALUES(?,?,?,?)').run(req.user.school_id,className,section||null,year||null);
    res.status(201).json({class:db.prepare('SELECT id,class_name,section,academic_year,active,created_at FROM school_classes WHERE id=? AND school_id=?').get(result.lastInsertRowid,req.user.school_id)});
  }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই শ্রেণি, সেকশন ও শিক্ষাবর্ষ আগে থেকেই আছে');throw e;}
});
app.get('/api/school-admin/subjects',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({subjects:db.prepare('SELECT s.id,s.subject_name,s.subject_code,s.class_id,c.class_name,c.section,s.active,s.created_at FROM school_subjects s LEFT JOIN school_classes c ON c.id=s.class_id AND c.school_id=s.school_id WHERE s.school_id=? ORDER BY s.subject_name LIMIT 500').all(req.user.school_id)});
});
app.post('/api/school-admin/subjects',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const subjectName=String(req.body.subject_name||'').trim(),subjectCode=String(req.body.subject_code||'').trim(),rawClassId=req.body.class_id;
  if(!subjectName||subjectName.length>120||subjectCode.length>40)return fail(res,400,'বিষয়ের নাম সঠিকভাবে দিন');
  let classId=null;
  if(rawClassId!==undefined&&rawClassId!==null&&String(rawClassId).trim()!==''){
    classId=parseId(rawClassId);
    if(!classId||!db.prepare('SELECT id FROM school_classes WHERE id=? AND school_id=?').get(classId,req.user.school_id))return fail(res,400,'নির্বাচিত শ্রেণি এই স্কুলের নয়');
  }
  try{
    const result=db.prepare('INSERT INTO school_subjects(school_id,class_id,subject_name,subject_code) VALUES(?,?,?,?)').run(req.user.school_id,classId,subjectName,subjectCode||null);
    res.status(201).json({subject:db.prepare('SELECT id,class_id,subject_name,subject_code,active,created_at FROM school_subjects WHERE id=? AND school_id=?').get(result.lastInsertRowid,req.user.school_id)});
  }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই বিষয় কোড আগে থেকেই ব্যবহৃত হয়েছে');throw e;}
});

app.get('/api/school-admin/fees',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const fees=db.prepare('SELECT f.*,s.name AS student_name,s.class_name,s.roll FROM fees f JOIN students s ON s.id=f.student_id AND s.school_id=f.school_id WHERE f.school_id=? ORDER BY f.due_date DESC,f.id DESC LIMIT 1000').all(req.user.school_id);
  res.json({fees});
});
app.post('/api/school-admin/fees',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,studentId=parseId(b.student_id),amount=Number(b.amount),types=['monthly_tuition','exam_fee','admission_fee','session_fee','transport_fee','development_fee','other'],feeType=types.includes(b.fee_type)?b.fee_type:'other',description=String(b.description||'').trim(),dueDate=String(b.due_date||'').trim()||null,billingPeriod=String(b.billing_period||'').trim().slice(0,40)||null;
  if(!studentId||!description||description.length>200||!Number.isFinite(amount)||amount<=0||amount>1e9)return fail(res,400,'শিক্ষার্থী, বিবরণ ও সঠিক পরিমাণ দিন');
  const student=db.prepare('SELECT id FROM students WHERE id=? AND school_id=?').get(studentId,req.user.school_id);
  if(!student)return fail(res,404,'এই স্কুলের শিক্ষার্থী পাওয়া যায়নি');
  const x=db.prepare("INSERT INTO fees(school_id,student_id,description,amount,paid_amount,due_date,status,fee_type,billing_period) VALUES(?,?,?, ?,0,?,'unpaid',?,?)").run(req.user.school_id,studentId,description,amount,dueDate,feeType,billingPeriod);
  res.status(201).json({fee:db.prepare('SELECT * FROM fees WHERE id=? AND school_id=?').get(x.lastInsertRowid,req.user.school_id)});
});
app.get('/api/school-admin/fees/:id/payments',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid fee id');
  const fee=db.prepare('SELECT id FROM fees WHERE id=? AND school_id=?').get(id,req.user.school_id);
  if(!fee)return fail(res,404,'Fee not found');
  res.json({payments:db.prepare('SELECT id,receipt_no,amount,method,reference,created_at FROM fee_payments WHERE fee_id=? ORDER BY id DESC').all(id)});
});
app.post('/api/school-admin/fees/:id/payments',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const id=parseId(req.params.id),amount=Number(req.body.amount),method=String(req.body.method||''),reference=String(req.body.reference||'').trim().slice(0,120);
  if(!id||!Number.isFinite(amount)||amount<=0||amount>1e9||!['cash','bank','bkash','nagad'].includes(method))return fail(res,400,'সঠিক পরিমাণ ও পেমেন্ট পদ্ধতি দিন');
  const fee=db.prepare('SELECT id,student_id,amount,paid_amount FROM fees WHERE id=? AND school_id=?').get(id,req.user.school_id);
  if(!fee)return fail(res,404,'Fee not found');
  if(amount>fee.amount-fee.paid_amount+0.00001)return fail(res,409,'পেমেন্ট বাকি ফি-এর চেয়ে বেশি হতে পারবে না');
  const receiptNo='FEE-'+Date.now().toString(36).toUpperCase()+'-'+crypto.randomBytes(3).toString('hex').toUpperCase();
  const tx=db.transaction(()=>{
    const payment=db.prepare('INSERT INTO fee_payments(fee_id,receipt_no,amount,method,reference) VALUES(?,?,?,?,?)').run(id,receiptNo,amount,method,reference||null);
    const paid=fee.paid_amount+amount,status=paid+0.00001>=fee.amount?'paid':'partial';
    db.prepare('UPDATE fees SET paid_amount=?,status=? WHERE id=? AND school_id=?').run(Math.min(paid,fee.amount),status,id,req.user.school_id);
    return payment;
  });
  const payment=tx();
  res.status(201).json({ok:true,receiptNo,paymentId:Number(payment.lastInsertRowid)});
});
app.get('/api/school-admin/exams',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({exams:db.prepare('SELECT id,name,class_name,exam_date,academic_year,created_at FROM exams WHERE school_id=? ORDER BY exam_date DESC,id DESC LIMIT 500').all(req.user.school_id)});
});
app.post('/api/school-admin/exams',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const name=String(req.body.name||'').trim(),className=String(req.body.class_name||'').trim(),examDate=String(req.body.exam_date||'').trim()||null,year=String(req.body.academic_year||'').trim().slice(0,40)||null;
  if(!name||name.length>180||!className||className.length>80)return fail(res,400,'পরীক্ষার নাম ও শ্রেণি দিন');
  const cls=db.prepare('SELECT id FROM school_classes WHERE school_id=? AND class_name=? AND active=1 LIMIT 1').get(req.user.school_id,className);
  if(!cls)return fail(res,400,'এই শ্রেণি স্কুলের ক্লাস তালিকায় নেই');
  const x=db.prepare('INSERT INTO exams(school_id,name,class_name,exam_date,academic_year) VALUES(?,?,?,?,?)').run(req.user.school_id,name,className,examDate,year);
  res.status(201).json({exam:db.prepare('SELECT id,name,class_name,exam_date,academic_year,created_at FROM exams WHERE id=? AND school_id=?').get(x.lastInsertRowid,req.user.school_id)});
});
app.get('/api/school-admin/results',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const examId=req.query.exam_id?parseId(req.query.exam_id):null;
  if(req.query.exam_id&&!examId)return fail(res,400,'Invalid exam id');
  const where=examId?' AND r.exam_id=?':'',args=examId?[req.user.school_id,examId]:[req.user.school_id];
  const results=db.prepare('SELECT r.id,r.exam_id,r.student_id,r.subject,r.marks,r.max_marks,r.created_at,e.name AS exam_name,e.class_name,s.name AS student_name,s.roll FROM results r JOIN exams e ON e.id=r.exam_id AND e.school_id=r.school_id JOIN students s ON s.id=r.student_id AND s.school_id=r.school_id WHERE r.school_id=?'+where+' ORDER BY e.exam_date DESC,s.class_name,s.roll,r.subject LIMIT 2000').all(...args);
  res.json({results});
});
app.post('/api/school-admin/results',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const examId=parseId(req.body.exam_id),studentId=parseId(req.body.student_id),subject=String(req.body.subject||'').trim(),marks=Number(req.body.marks),maxMarks=Number(req.body.max_marks??100);
  if(!examId||!studentId||!subject||subject.length>120||!Number.isFinite(marks)||!Number.isFinite(maxMarks)||maxMarks<=0||marks<0||marks>maxMarks)return fail(res,400,'পরীক্ষা, শিক্ষার্থী, বিষয় ও সঠিক নম্বর দিন');
  const pair=db.prepare('SELECT e.class_name AS exam_class,s.class_name AS student_class FROM exams e JOIN students s ON s.id=? WHERE e.id=? AND e.school_id=? AND s.school_id=?').get(studentId,examId,req.user.school_id,req.user.school_id);
  if(!pair)return fail(res,404,'পরীক্ষা বা শিক্ষার্থী এই স্কুলের নয়');
  if(pair.exam_class!==pair.student_class)return fail(res,400,'পরীক্ষা ও শিক্ষার্থী একই শ্রেণির হতে হবে');
  db.prepare('INSERT INTO results(school_id,exam_id,student_id,subject,marks,max_marks) VALUES(?,?,?,?,?,?) ON CONFLICT(exam_id,student_id,subject) DO UPDATE SET school_id=excluded.school_id,marks=excluded.marks,max_marks=excluded.max_marks').run(req.user.school_id,examId,studentId,subject,marks,maxMarks);
  res.json({ok:true});
});
app.get('/api/school-admin/notices',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({notices:db.prepare("SELECT id,title,body,audience,published,created_at FROM notices WHERE school_id=? ORDER BY created_at DESC LIMIT 300").all(req.user.school_id)});
});
app.post('/api/school-admin/notices',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const title=String(req.body.title||'').trim(),body=String(req.body.body||'').trim(),audience=String(req.body.audience||'all');
  if(!title||title.length>200||!body||body.length>10000||!['all','school_admin','teacher','student','guardian','accountant'].includes(audience))return fail(res,400,'নোটিশের তথ্য সঠিকভাবে দিন');
  const x=db.prepare('INSERT INTO notices(school_id,title,body,audience,published,created_by) VALUES(?,?,?,?,1,?)').run(req.user.school_id,title,body,audience,null);
  res.status(201).json({notice:db.prepare('SELECT id,title,body,audience,published,created_at FROM notices WHERE id=? AND school_id=?').get(x.lastInsertRowid,req.user.school_id)});
});
app.get('/api/school-admin/library/books',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const q=String(req.query.q||'').trim().slice(0,100);
  const books=q?db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE school_id=? AND (title LIKE ? OR author LIKE ? OR isbn LIKE ?) ORDER BY title LIMIT 300').all(req.user.school_id,'%'+q+'%','%'+q+'%','%'+q+'%'):db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE school_id=? ORDER BY title LIMIT 300').all(req.user.school_id);
  res.json({books});
});
app.post('/api/school-admin/library/books',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,title=String(b.title||'').trim(),author=String(b.author||'').trim(),isbn=String(b.isbn||'').trim(),category=String(b.category||'').trim(),copies=Number(b.copies_total??1);
  if(!title||title.length>200||author.length>160||isbn.length>40||category.length>100||!Number.isInteger(copies)||copies<1||copies>10000)return fail(res,400,'বইয়ের তথ্য সঠিকভাবে দিন');
  try{
    const x=db.prepare('INSERT INTO library_books(school_id,isbn,title,author,category,copies_total,copies_available) VALUES(?,?,?,?,?,?,?)').run(req.user.school_id,isbn||null,title,author||null,category||null,copies,copies);
    res.status(201).json({book:db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE id=? AND school_id=?').get(x.lastInsertRowid,req.user.school_id)});
  }catch(e){if(/UNIQUE/i.test(e.message))return fail(res,409,'এই ISBN দিয়ে বই আগে থেকেই আছে');throw e;}
});
app.get('/api/school-admin/library/loans',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({loans:db.prepare('SELECT l.id,l.book_id,l.student_id,l.issued_on,l.due_on,l.returned_on,b.title AS book_title,s.name AS student_name,s.class_name,s.roll FROM library_loans l JOIN library_books b ON b.id=l.book_id AND b.school_id=l.school_id JOIN students s ON s.id=l.student_id AND s.school_id=l.school_id WHERE l.school_id=? ORDER BY l.created_at DESC LIMIT 500').all(req.user.school_id)});
});
app.post('/api/school-admin/library/loans',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const bookId=parseId(req.body.book_id),studentId=parseId(req.body.student_id),issuedOn=String(req.body.issued_on||new Date().toISOString().slice(0,10)),dueOn=String(req.body.due_on||'');
  if(!bookId||!studentId||!dueOn||!/^\d{4}-\d{2}-\d{2}$/.test(issuedOn)||!/^\d{4}-\d{2}-\d{2}$/.test(dueOn)||dueOn<issuedOn)return fail(res,400,'বই, শিক্ষার্থী ও বৈধ ইস্যু/ফেরত তারিখ দিন');
  const book=db.prepare('SELECT id,copies_available FROM library_books WHERE id=? AND school_id=?').get(bookId,req.user.school_id);
  const student=db.prepare('SELECT id FROM students WHERE id=? AND school_id=?').get(studentId,req.user.school_id);
  if(!book||!student)return fail(res,404,'বই বা শিক্ষার্থী এই স্কুলের নয়');
  if(book.copies_available<1)return fail(res,409,'এই বইয়ের কোনো কপি এখন উপলব্ধ নেই');
  const tx=db.transaction(()=>{
    const x=db.prepare('INSERT INTO library_loans(school_id,book_id,student_id,issued_on,due_on,issued_by) VALUES(?,?,?,?,?,?)').run(req.user.school_id,bookId,studentId,issuedOn,dueOn,null);
    db.prepare('UPDATE library_books SET copies_available=copies_available-1 WHERE id=? AND school_id=?').run(bookId,req.user.school_id);
    return x;
  });
  const x=tx();res.status(201).json({ok:true,id:Number(x.lastInsertRowid)});
});
app.post('/api/school-admin/library/loans/:id/return',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid loan id');
  const loan=db.prepare('SELECT id,book_id,returned_on FROM library_loans WHERE id=? AND school_id=?').get(id,req.user.school_id);
  if(!loan)return fail(res,404,'Loan not found');
  if(loan.returned_on)return fail(res,409,'এই বই ইতিমধ্যে ফেরত এসেছে');
  db.transaction(()=>{
    db.prepare('UPDATE library_loans SET returned_on=CURRENT_DATE WHERE id=? AND school_id=? AND returned_on IS NULL').run(id,req.user.school_id);
    db.prepare('UPDATE library_books SET copies_available=MIN(copies_total,copies_available+1) WHERE id=? AND school_id=?').run(loan.book_id,req.user.school_id);
  })();
  res.json({ok:true});
});
app.get('/api/school-admin/inventory',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const q=String(req.query.q||'').trim().slice(0,100);
  const items=q?db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE school_id=? AND (item_name LIKE ? OR category LIKE ?) ORDER BY item_name LIMIT 500').all(req.user.school_id,'%'+q+'%','%'+q+'%'):db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE school_id=? ORDER BY item_name LIMIT 500').all(req.user.school_id);
  res.json({items});
});
app.post('/api/school-admin/inventory',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body,name=String(b.item_name||'').trim(),category=String(b.category||'').trim(),unit=String(b.unit||'piece').trim(),notes=String(b.notes||'').trim(),quantity=Number(b.quantity??0);
  if(!name||name.length>180||category.length>100||unit.length>40||notes.length>2000||!Number.isFinite(quantity)||quantity<0||quantity>1e9)return fail(res,400,'ইনভেন্টরি আইটেমের তথ্য সঠিকভাবে দিন');
  const x=db.prepare('INSERT INTO inventory_items(school_id,item_name,category,quantity,unit,notes) VALUES(?,?,?,?,?,?)').run(req.user.school_id,name,category||null,quantity,unit,notes||null);
  res.status(201).json({item:db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE id=? AND school_id=?').get(x.lastInsertRowid,req.user.school_id)});
});
app.get('/api/school-admin/reports',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const id=req.user.school_id;
  const students=db.prepare('SELECT COUNT(*) AS count FROM students WHERE school_id=?').get(id).count;
  const staff=db.prepare('SELECT COUNT(*) AS count FROM staff WHERE school_id=?').get(id).count;
  const fees=db.prepare('SELECT COUNT(*) AS count,COALESCE(SUM(amount),0) AS billed,COALESCE(SUM(paid_amount),0) AS collected,COALESCE(SUM(amount-paid_amount),0) AS outstanding FROM fees WHERE school_id=?').get(id);
  const exams=db.prepare('SELECT COUNT(*) AS count FROM exams WHERE school_id=?').get(id).count;
  const books=db.prepare('SELECT COUNT(*) AS count,COALESCE(SUM(copies_total),0) AS copies FROM library_books WHERE school_id=?').get(id);
  const inventory=db.prepare('SELECT COUNT(*) AS count,COALESCE(SUM(quantity),0) AS quantity FROM inventory_items WHERE school_id=?').get(id);
  res.json({students,staff,fees,exams,books,inventory});
});
app.get('/api/school-admin/me',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const school=db.prepare('SELECT id,name,slug,country,plan,status,trial_started_at,trial_ends_at,subscription_started_at,subscription_ends_at FROM schools WHERE id=?').get(req.user.school_id);
  if(!school)return fail(res,404,'School not found');
  res.json({user:{id:req.user.id,name:req.user.name,email:req.user.email,role:req.user.role,schoolId:req.user.school_id},school});
});

app.get('/api/school-admin/settings',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const school=db.prepare('SELECT id,name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at FROM schools WHERE id=?').get(req.user.school_id);
  if(!school)return fail(res,404,'School not found');
  const rows=db.prepare('SELECT key,value FROM school_settings WHERE school_id=?').all(req.user.school_id);
  res.json({school,settings:Object.fromEntries(rows.map(row=>[row.key,row.value]))});
});
app.put('/api/school-admin/settings',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const b=req.body;
  const name=String(b.name??'').trim(),contactName=String(b.contact_name??'').trim();
  const contactEmail=String(b.contact_email??'').trim().toLowerCase(),contactPhone=String(b.contact_phone??'').trim();
  const country=String(b.country??'').trim();
  const address=String(b.address??'').trim(),academicYear=String(b.academic_year??'').trim(),logoUrl=String(b.logo_url??'').trim();
  if(!name||name.length>180||!contactName||contactName.length>120||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactEmail)||contactEmail.length>254||!contactPhone||contactPhone.length>40||!country||country.length>80||address.length>300||academicYear.length>40||logoUrl.length>2048) return fail(res,400,'স্কুলের নাম, যোগাযোগকারীর নাম, সঠিক ইমেইল, ফোন ও দেশ দিন');
  if(logoUrl&&!/^https:\/\//i.test(logoUrl))return fail(res,400,'লোগোর জন্য HTTPS image URL ব্যবহার করুন');
  const tx=db.transaction(()=>{
    const changed=db.prepare('UPDATE schools SET name=?,contact_name=?,contact_email=?,contact_phone=?,country=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(name,contactName,contactEmail,contactPhone,country,req.user.school_id);
    if(!changed.changes)throw new Error('SCHOOL_NOT_FOUND');
    const save=db.prepare('INSERT INTO school_settings(school_id,key,value,updated_at) VALUES(?,?,?,CURRENT_TIMESTAMP) ON CONFLICT(school_id,key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
    for(const [key,value] of [['address',address],['academic_year',academicYear],['logo_url',logoUrl]])save.run(req.user.school_id,key,value);
  });
  try{tx();}catch(e){if(e.message==='SCHOOL_NOT_FOUND')return fail(res,404,'School not found');throw e;}
  const school=db.prepare('SELECT id,name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at FROM schools WHERE id=?').get(req.user.school_id);
  const settings=Object.fromEntries(db.prepare('SELECT key,value FROM school_settings WHERE school_id=?').all(req.user.school_id).map(row=>[row.key,row.value]));
  res.json({ok:true,school,settings,message:'স্কুলের তথ্য আপডেট হয়েছে।'});
});

app.get('/api/platform/schools',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const status=String(req.query.status||'').trim();
  if(status&&!['trial','active','suspended','expired'].includes(status)) return fail(res,400,'Invalid school status');
  const schoolColumns='id,name,slug,contact_name,contact_email,contact_phone,country,plan,status,trial_started_at,trial_ends_at,subscription_started_at,subscription_ends_at,created_at,(SELECT email FROM school_admin_accounts a WHERE a.school_id=schools.id LIMIT 1) AS admin_email,EXISTS(SELECT 1 FROM school_admin_accounts a WHERE a.school_id=schools.id) AS has_admin'; const schools=status?db.prepare('SELECT '+schoolColumns+' FROM schools WHERE status=? ORDER BY created_at DESC LIMIT 500').all(status):db.prepare('SELECT '+schoolColumns+' FROM schools ORDER BY created_at DESC LIMIT 500').all();
  res.json({schools});
});
app.patch('/api/platform/schools/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||'').trim(),plan=String(req.body.plan||'').trim();
  if(!id||!['trial','active','suspended','expired'].includes(status)||!['Trial','Basic','Standard','Premium'].includes(plan)) return fail(res,400,'Valid school id, status and plan are required');
  const planConfig=db.prepare('SELECT active FROM platform_plans WHERE code=?').get(plan);
  if(planConfig&&planConfig.active===0)return fail(res,409,'এই প্ল্যানটি বর্তমানে বন্ধ আছে');
  const result=db.prepare('UPDATE schools SET status=?,plan=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,plan,id);
  if(!result.changes) return fail(res,404,'School not found');
  writePlatformAudit(req,'school_subscription_updated','school',id,{status,plan});
  res.json({ok:true,school:db.prepare('SELECT id,name,slug,contact_name,contact_email,country,plan,status,trial_started_at,trial_ends_at FROM schools WHERE id=?').get(id)});
});


function activateSchoolSubscription(schoolId){
  const school=db.prepare('SELECT id,plan,subscription_started_at,subscription_ends_at FROM schools WHERE id=?').get(schoolId);
  if(!school)return false;
  const plan=db.prepare('SELECT duration_days FROM platform_plans WHERE code=?').get(school.plan);
  const duration=Math.max(1,Math.min(3650,Number(plan?.duration_days)||30));
  db.prepare("UPDATE schools SET status='active',subscription_started_at=CASE WHEN subscription_ends_at IS NULL OR subscription_ends_at<=CURRENT_TIMESTAMP THEN CURRENT_TIMESTAMP ELSE COALESCE(subscription_started_at,CURRENT_TIMESTAMP) END,subscription_ends_at=datetime(CASE WHEN subscription_ends_at IS NOT NULL AND subscription_ends_at>CURRENT_TIMESTAMP THEN subscription_ends_at ELSE CURRENT_TIMESTAMP END,'+'||?||' days'),updated_at=CURRENT_TIMESTAMP WHERE id=?").run(duration,schoolId);
  return true;
}
function writePlatformAudit(req,action,entityType,entityId,details={}) {
  db.prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details) VALUES(?,?,?,?,?)')
    .run(req.user?.id||null,action,entityType,String(entityId??''),JSON.stringify(details));
}
const platformConfigKeys=['freeTrialEnabled','trialDays','approvalRequired','paymentAfterTrial','maintenanceMode','defaultCurrency','defaultLanguage','supportEmail','supportPhone','whatsappNumber','companyName','siteName','siteTagline','footerText','vatPercent'];
app.get('/api/platform/config',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const config=Object.fromEntries(db.prepare('SELECT key,value FROM platform_system_config').all().map(x=>[x.key,x.value]));
  const branding=Object.fromEntries(db.prepare('SELECT key,value FROM settings WHERE key IN (?,?,?,?,?,?,?,?)').all(...platformBrandingKeys).map(x=>[x.key,x.value]));
  res.json({config,branding});
});
app.put('/api/platform/config',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const clean={};
  for(const key of platformConfigKeys){
    if(req.body[key]===undefined)continue;
    let value=String(req.body[key]).trim();
    if(['freeTrialEnabled','approvalRequired','paymentAfterTrial','maintenanceMode'].includes(key)){
      if(!['true','false'].includes(value))return fail(res,400,key+' must be true or false');
    }else if(key==='trialDays'){
      const n=Number(value);if(!Number.isInteger(n)||n<0||n>90)return fail(res,400,'Trial days must be 0–90');value=String(n);
    }else if(key==='vatPercent'){
      const n=Number(value);if(!Number.isFinite(n)||n<0||n>100)return fail(res,400,'VAT must be between 0 and 100');value=String(n);
    }else if(key==='defaultLanguage'&&!['bn','en'].includes(value))return fail(res,400,'Language must be bn or en');
    else if(key==='defaultCurrency'&&!/^[A-Z]{3}$/.test(value))return fail(res,400,'Currency must be a 3-letter code');
    else if(value.length>500)return fail(res,400,key+' is too long');
    clean[key]=value;
  }
  const save=db.prepare('INSERT INTO platform_system_config(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
  const saveBrand=db.prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
  const brandMap={siteName:'siteName',siteTagline:'siteTagline',supportEmail:'siteContactEmail',supportPhone:'siteContactPhone',footerText:'siteFooterText'};
  const tx=db.transaction(()=>{Object.entries(clean).forEach(([k,v])=>{save.run(k,v);if(brandMap[k])saveBrand.run(brandMap[k],v);});});tx();
  writePlatformAudit(req,'platform_config_updated','platform','settings',{keys:Object.keys(clean)});
  res.json({ok:true,config:Object.fromEntries(db.prepare('SELECT key,value FROM platform_system_config').all().map(x=>[x.key,x.value]))});
});
app.get('/api/platform/plans',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const plans=db.prepare("SELECT code,name,monthly_price,currency,max_students,max_staff,duration_days,features_json,active,updated_at FROM platform_plans ORDER BY CASE code WHEN 'Trial' THEN 0 WHEN 'Basic' THEN 1 WHEN 'Standard' THEN 2 ELSE 3 END").all().map(p=>({...p,active:!!p.active,features:JSON.parse(p.features_json||'[]') }));
  res.json({plans});
});
app.put('/api/platform/plans/:code',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const code=String(req.params.code||'');if(!['Trial','Basic','Standard','Premium'].includes(code))return fail(res,400,'Unsupported plan');
  const name=String(req.body.name||code).trim(),price=Number(req.body.monthlyPrice),currency=String(req.body.currency||'BDT').toUpperCase(),students=Number(req.body.maxStudents),staff=Number(req.body.maxStaff),durationDays=Number(req.body.durationDays??30),active=req.body.active===false?0:1,features=Array.isArray(req.body.features)?req.body.features.map(x=>String(x).trim()).filter(Boolean).slice(0,30):[];
  if(!name||name.length>80||!Number.isFinite(price)||price<0||price>1e9||!/^[A-Z]{3}$/.test(currency)||!Number.isInteger(students)||students<0||students>1e7||!Number.isInteger(staff)||staff<0||staff>1e6||!Number.isInteger(durationDays)||durationDays<1||durationDays>3650)return fail(res,400,'Valid plan name, price, currency, duration and limits are required');
  db.prepare('UPDATE platform_plans SET name=?,monthly_price=?,currency=?,max_students=?,max_staff=?,duration_days=?,features_json=?,active=?,updated_at=CURRENT_TIMESTAMP WHERE code=?').run(name,price,currency,students,staff,durationDays,JSON.stringify(features),active,code);
  writePlatformAudit(req,'platform_plan_updated','plan',code,{name,price,currency,students,staff,active});
  res.json({ok:true,plan:db.prepare('SELECT code,name,monthly_price,currency,max_students,max_staff,duration_days,features_json,active FROM platform_plans WHERE code=?').get(code)});
});
app.get('/api/platform/country-pricing',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const prices=db.prepare('SELECT country,plan_code,monthly_price,currency,active,updated_at FROM platform_country_prices ORDER BY country,plan_code').all().map(x=>({...x,active:!!x.active}));
  res.json({prices});
});
app.put('/api/platform/country-pricing',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const country=String(req.body.country||'').trim(),plan=String(req.body.planCode||''),price=Number(req.body.monthlyPrice),currency=String(req.body.currency||'BDT').toUpperCase(),active=req.body.active===false?0:1;
  if(!country||country.length>80||!['Trial','Basic','Standard','Premium'].includes(plan)||!Number.isFinite(price)||price<0||price>1e9||!/^[A-Z]{3}$/.test(currency))return fail(res,400,'Country, plan, price and currency are required');
  db.prepare('INSERT INTO platform_country_prices(country,plan_code,monthly_price,currency,active,updated_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP) ON CONFLICT(country,plan_code) DO UPDATE SET monthly_price=excluded.monthly_price,currency=excluded.currency,active=excluded.active,updated_at=CURRENT_TIMESTAMP').run(country,plan,price,currency,active);
  writePlatformAudit(req,'country_price_updated','country_pricing',country+':'+plan,{price,currency,active});
  res.json({ok:true});
});
app.get('/api/platform/coupons',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  res.json({coupons:db.prepare('SELECT id,code,discount_type,discount_value,currency,max_redemptions,redeemed_count,expires_at,active,created_at FROM platform_coupons ORDER BY created_at DESC LIMIT 500').all().map(x=>({...x,active:!!x.active}))});
});
app.post('/api/platform/coupons',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const code=String(req.body.code||'').trim().toUpperCase(),type=String(req.body.discountType||''),value=Number(req.body.discountValue),currency=String(req.body.currency||'BDT').toUpperCase(),max=Number(req.body.maxRedemptions||0),expires=String(req.body.expiresAt||'').trim()||null;
  if(!/^[A-Z0-9_-]{3,40}$/.test(code)||!['fixed','percent'].includes(type)||!Number.isFinite(value)||value<=0||(type==='percent'&&value>100)||!/^[A-Z]{3}$/.test(currency)||!Number.isInteger(max)||max<0||max>1e7)return fail(res,400,'Coupon fields are invalid');
  try{const x=db.prepare('INSERT INTO platform_coupons(code,discount_type,discount_value,currency,max_redemptions,expires_at) VALUES(?,?,?,?,?,?)').run(code,type,value,currency,max,expires);writePlatformAudit(req,'coupon_created','coupon',code,{type,value,currency});res.status(201).json({ok:true,id:Number(x.lastInsertRowid)});}catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'Coupon code already exists');throw e;}
});
app.patch('/api/platform/coupons/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id);if(!id||typeof req.body.active!=='boolean')return fail(res,400,'Coupon id and active boolean are required');
  const r=db.prepare('UPDATE platform_coupons SET active=? WHERE id=?').run(req.body.active?1:0,id);if(!r.changes)return fail(res,404,'Coupon not found');
  writePlatformAudit(req,'coupon_status_changed','coupon',id,{active:req.body.active});res.json({ok:true});
});
app.get('/api/platform/invoices',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const invoices=db.prepare('SELECT i.*,s.name AS school_name FROM platform_invoices i JOIN schools s ON s.id=i.school_id ORDER BY i.created_at DESC LIMIT 500').all();
  res.json({invoices});
});
app.post('/api/platform/invoices',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const schoolId=parseId(req.body.schoolId),amountRaw=String(req.body.amount??'').trim(),dueDate=String(req.body.dueDate||'').trim()||null,couponCode=String(req.body.couponCode||'').trim().toUpperCase();
  let subtotal=amountRaw===''?null:Number(amountRaw),currency=String(req.body.currency||'BDT').toUpperCase();
  if(!schoolId|| (amountRaw!==''&&(!Number.isFinite(subtotal)||subtotal<0||subtotal>1e9)))return fail(res,400,'Valid school and amount required');
  const school=db.prepare('SELECT id,country,plan FROM schools WHERE id=?').get(schoolId);
  if(!school)return fail(res,404,'School not found');
  if(amountRaw===''){
    const price=db.prepare('SELECT monthly_price,currency FROM platform_country_prices WHERE country=? AND plan_code=? AND active=1').get(school.country,school.plan)||db.prepare('SELECT monthly_price,currency FROM platform_plans WHERE code=? AND active=1').get(school.plan);
    if(!price)return fail(res,409,'এই স্কুলের জন্য কোনো সক্রিয় প্ল্যান মূল্য পাওয়া যায়নি');
    subtotal=price.monthly_price;currency=price.currency;
  }
  if(!Number.isFinite(subtotal)||subtotal<0||subtotal>1e9||!/^[A-Z]{3}$/.test(currency))return fail(res,400,'Valid amount and currency required');
  let discount=0,coupon=null;
  if(couponCode){
    coupon=db.prepare('SELECT * FROM platform_coupons WHERE code=? COLLATE NOCASE AND active=1').get(couponCode);
    if(!coupon)return fail(res,400,'Coupon not found or inactive');
    if(coupon.currency!==currency)return fail(res,400,'Coupon currency does not match invoice currency');
    if(coupon.max_redemptions>0&&coupon.redeemed_count>=coupon.max_redemptions)return fail(res,409,'Coupon usage limit reached');
    if(coupon.expires_at&&Date.parse(coupon.expires_at+'T23:59:59Z')<Date.now())return fail(res,409,'Coupon has expired');
    discount=coupon.discount_type==='percent'?subtotal*coupon.discount_value/100:coupon.discount_value;
    discount=Math.min(subtotal,Math.max(0,discount));
  }
  const vatRate=Number(db.prepare('SELECT value FROM platform_system_config WHERE key=?').get('vatPercent')?.value||0);
  const taxable=Math.max(0,subtotal-discount),vat=Math.round(taxable*vatRate)/100,total=Math.round((taxable+vat)*100)/100;
  const invoiceNo='SCH-'+Date.now().toString(36).toUpperCase()+'-'+crypto.randomBytes(3).toString('hex').toUpperCase();
  const tx=db.transaction(()=>{
    const result=db.prepare('INSERT INTO platform_invoices(school_id,invoice_no,amount,currency,due_date,subtotal,vat_amount,discount_amount,coupon_code) VALUES(?,?,?,?,?,?,?,?,?)').run(schoolId,invoiceNo,total,currency,dueDate,subtotal,vat,discount,couponCode||null);
    if(coupon)db.prepare('UPDATE platform_coupons SET redeemed_count=redeemed_count+1 WHERE id=?').run(coupon.id);
    return result;
  });
  const result=tx();
  writePlatformAudit(req,'invoice_created','invoice',result.lastInsertRowid,{schoolId,subtotal,discount,vat,total,currency,invoiceNo,couponCode});
  res.status(201).json({ok:true,invoiceId:Number(result.lastInsertRowid),invoiceNo,subtotal,discount,vat,total,currency});
});
app.patch('/api/platform/invoices/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||''),method=String(req.body.paymentMethod||'').slice(0,40),reference=String(req.body.paymentReference||'').slice(0,120);
  if(!id||!['paid','pending','overdue','cancelled','refunded'].includes(status))return fail(res,400,'Invoice id and valid status required');
  const invoice=db.prepare('SELECT * FROM platform_invoices WHERE id=?').get(id);if(!invoice)return fail(res,404,'Invoice not found');
  db.prepare('UPDATE platform_invoices SET status=?,payment_method=?,payment_reference=?,paid_at=? WHERE id=?').run(status,method||null,reference||null,status==='paid'?(invoice.paid_at||new Date().toISOString()):null,id);
  if(status==='paid'&&invoice.status!=='paid')activateSchoolSubscription(invoice.school_id);
  writePlatformAudit(req,'invoice_status_changed','invoice',id,{status,method,reference});
  res.json({ok:true});
});
app.get('/api/school-admin/notifications',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const notifications=db.prepare('SELECT id,kind,title,message,status,created_at FROM platform_notifications WHERE school_id=? ORDER BY id DESC LIMIT 100').all(req.user.school_id);
  res.json({notifications});
});
app.get('/api/school-admin/invoices',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const invoices=db.prepare('SELECT id,invoice_no,amount,currency,status,due_date,payment_method,payment_reference,paid_at,created_at,subtotal,vat_amount,discount_amount FROM platform_invoices WHERE school_id=? ORDER BY created_at DESC LIMIT 100').all(req.user.school_id);
  res.json({invoices});
});
app.get('/api/school-admin/payment-requests',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const requests=db.prepare('SELECT p.id,p.invoice_id,p.method,p.transaction_id,p.proof_url,p.payer_note,p.status,p.review_note,p.created_at,i.invoice_no FROM platform_payment_requests p JOIN platform_invoices i ON i.id=p.invoice_id WHERE p.school_id=? ORDER BY p.created_at DESC LIMIT 100').all(req.user.school_id);
  res.json({requests});
});
app.post('/api/school-admin/payment-requests',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const invoiceId=parseId(req.body.invoiceId),method=String(req.body.method||''),transactionId=String(req.body.transactionId||'').trim().slice(0,120),proofUrl=String(req.body.proofUrl||'').trim(),payerNote=String(req.body.payerNote||'').trim().slice(0,1000);
  if(!invoiceId||!['bkash','bank','nagad','other'].includes(method)||transactionId.length<4)return fail(res,400,'ইনভয়েস, পেমেন্ট পদ্ধতি ও বৈধ Transaction ID দিন');
  if(proofUrl&&(!/^https:\/\//i.test(proofUrl)||proofUrl.length>2048))return fail(res,400,'Payment proof link অবশ্যই HTTPS URL হতে হবে');
  const invoice=db.prepare('SELECT id,status FROM platform_invoices WHERE id=? AND school_id=?').get(invoiceId,req.user.school_id);
  if(!invoice)return fail(res,404,'এই স্কুলের ইনভয়েস পাওয়া যায়নি');
  if(['paid','cancelled','refunded'].includes(invoice.status))return fail(res,409,'এই ইনভয়েসে নতুন পেমেন্ট রিকোয়েস্ট করা যাবে না');
  if(db.prepare("SELECT id FROM platform_payment_requests WHERE invoice_id=? AND status='pending'").get(invoiceId))return fail(res,409,'এই ইনভয়েসের একটি পেমেন্ট যাচাইয়ের অপেক্ষায় আছে');
  try {
    const result=db.prepare('INSERT INTO platform_payment_requests(invoice_id,school_id,method,transaction_id,proof_url,payer_note) VALUES(?,?,?,?,?,?)').run(invoiceId,req.user.school_id,method,transactionId,proofUrl,payerNote);
    db.prepare('UPDATE platform_invoices SET payment_method=?,payment_reference=? WHERE id=?').run(method,transactionId,invoiceId);
    res.status(201).json({ok:true,id:Number(result.lastInsertRowid),message:'পেমেন্ট রিকোয়েস্ট যাচাইয়ের জন্য জমা হয়েছে। যাচাই না হওয়া পর্যন্ত সাবস্ক্রিপশন সক্রিয় হবে না।'});
  } catch(e) { if(/UNIQUE/i.test(e.message))return fail(res,409,'এই Transaction ID আগে জমা দেওয়া হয়েছে'); throw e; }
});
app.get('/api/platform/admins',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();
  if(req.user.email.toLowerCase()!==ownerEmail)return fail(res,403,'শুধু মূল প্ল্যাটফর্ম মালিক এই তালিকা দেখতে পারবেন');
  const admins=db.prepare("SELECT id,name,email,active,created_at FROM users WHERE role='admin' ORDER BY id").all().map(user=>({...user,active:!!user.active,permissions:db.prepare('SELECT permission FROM platform_admin_permissions WHERE user_id=? ORDER BY permission').all(user.id).map(x=>x.permission),isOwner:user.email.toLowerCase()===ownerEmail}));
  res.json({admins});
});
app.post('/api/platform/admins',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();
  if(req.user.email.toLowerCase()!==ownerEmail)return fail(res,403,'শুধু মূল প্ল্যাটফর্ম মালিক অ্যাডমিন তৈরি করতে পারবেন');
  const name=String(req.body.name||'').trim(),email=String(req.body.email||'').trim().toLowerCase(),password=String(req.body.password||''),permissions=req.body.permissions;
  const validPermissions=['schools','billing','support','reports','security','modules','settings','communications'];
  if(!name||name.length>180||!/^\S+@\S+\.\S+$/.test(email)||password.length<12||!Array.isArray(permissions)||permissions.some(p=>!validPermissions.includes(p)))return fail(res,400,'নাম, বৈধ ইমেইল, অন্তত ১২ অক্ষরের পাসওয়ার্ড ও বৈধ অনুমতি দিন');
  try{
    const info=db.prepare("INSERT INTO users(name,email,password_hash,role,active) VALUES(?,?,?,'admin',1)").run(name,email,bcrypt.hashSync(password,12));
    const insert=db.prepare('INSERT INTO platform_admin_permissions(user_id,permission) VALUES(?,?)');
    db.transaction(()=>permissions.forEach(p=>insert.run(info.lastInsertRowid,p)))();
    writePlatformAudit(req,'platform_admin_created','admin',info.lastInsertRowid,{email,permissions});
    res.status(201).json({ok:true,id:Number(info.lastInsertRowid)});
  }catch(e){if(/UNIQUE/i.test(e.message))return fail(res,409,'এই ইমেইল ইতিমধ্যে ব্যবহার করা হয়েছে');throw e;}
});
app.patch('/api/platform/admins/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();
  if(req.user.email.toLowerCase()!==ownerEmail)return fail(res,403,'শুধু মূল প্ল্যাটফর্ম মালিক অ্যাডমিন পরিচালনা করতে পারবেন');
  const id=parseId(req.params.id),active=req.body.active,permissions=req.body.permissions;
  const target=id&&db.prepare("SELECT id,email,role FROM users WHERE id=? AND role='admin'").get(id);
  if(!target)return fail(res,404,'Platform admin not found');
  if(target.email.toLowerCase()===ownerEmail)return fail(res,409,'মূল মালিক অ্যাকাউন্ট নিষ্ক্রিয় বা পরিবর্তন করা যাবে না');
  const validPermissions=['schools','billing','support','reports','security','modules','settings','communications'];
  if(typeof active!=='boolean'||!Array.isArray(permissions)||permissions.some(p=>!validPermissions.includes(p)))return fail(res,400,'Active status and valid permissions required');
  const tx=db.transaction(()=>{
    db.prepare('UPDATE users SET active=? WHERE id=?').run(active?1:0,id);
    db.prepare('DELETE FROM platform_admin_permissions WHERE user_id=?').run(id);
    const insert=db.prepare('INSERT INTO platform_admin_permissions(user_id,permission) VALUES(?,?)');
    for(const permission of permissions)insert.run(id,permission);
  });tx();
  writePlatformAudit(req,'platform_admin_updated','admin',id,{active,permissions});
  res.json({ok:true});
});
app.get('/api/school-admin/feature-requests',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  res.json({requests:db.prepare('SELECT id,title,category,description,status,admin_note,created_at,updated_at FROM platform_feature_requests WHERE school_id=? ORDER BY id DESC LIMIT 100').all(req.user.school_id)});
});
app.post('/api/school-admin/feature-requests',auth,validateBody,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const title=String(req.body.title||'').trim(),category=String(req.body.category||'customization'),description=String(req.body.description||'').trim();
  if(!title||title.length>180||!description||description.length>5000||!['academic','billing','reports','branding','integration','customization','other'].includes(category))return fail(res,400,'শিরোনাম, ক্যাটাগরি ও বিস্তারিত সঠিকভাবে দিন');
  const result=db.prepare('INSERT INTO platform_feature_requests(school_id,title,category,description) VALUES(?,?,?,?)').run(req.user.school_id,title,category,description);
  res.status(201).json({ok:true,id:Number(result.lastInsertRowid),message:'ফিচার রিকোয়েস্ট প্ল্যাটফর্ম টিমের জন্য জমা হয়েছে।'});
});
app.get('/api/platform/feature-requests',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const status=String(req.query.status||'').trim();
  if(status&&!['open','reviewing','planned','completed','declined'].includes(status))return fail(res,400,'Invalid request status');
  const query="SELECT f.*,s.name AS school_name,s.contact_email FROM platform_feature_requests f JOIN schools s ON s.id=f.school_id "+(status?"WHERE f.status=? ":"")+"ORDER BY CASE f.status WHEN 'open' THEN 0 WHEN 'reviewing' THEN 1 ELSE 2 END,f.created_at DESC LIMIT 500";
  res.json({requests:db.prepare(query).all(...(status?[status]:[]))});
});
app.patch('/api/platform/feature-requests/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||''),adminNote=String(req.body.adminNote||'').trim().slice(0,2000);
  if(!id||!['open','reviewing','planned','completed','declined'].includes(status))return fail(res,400,'Valid request id and status required');
  const result=db.prepare('UPDATE platform_feature_requests SET status=?,admin_note=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,adminNote,id);
  if(!result.changes)return fail(res,404,'Feature request not found');
  writePlatformAudit(req,'feature_request_updated','feature_request',id,{status});
  res.json({ok:true});
});
app.get('/api/platform/payment-requests',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const status=String(req.query.status||'').trim();
  if(status&&!['pending','approved','rejected','refunded'].includes(status))return fail(res,400,'Invalid payment status');
  const query="SELECT p.*,s.name AS school_name,i.invoice_no,i.amount,i.currency,i.status AS invoice_status FROM platform_payment_requests p JOIN schools s ON s.id=p.school_id JOIN platform_invoices i ON i.id=p.invoice_id "+(status?'WHERE p.status=? ':'')+"ORDER BY CASE p.status WHEN 'pending' THEN 0 ELSE 1 END,p.created_at DESC LIMIT 500";
  res.json({requests:db.prepare(query).all(...(status?[status]:[]))});
});
app.patch('/api/platform/payment-requests/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||''),reviewNote=String(req.body.reviewNote||'').trim().slice(0,1000);
  if(!id||!['approved','rejected','refunded'].includes(status))return fail(res,400,'Valid payment request and status required');
  const request=db.prepare('SELECT * FROM platform_payment_requests WHERE id=?').get(id);
  if(!request)return fail(res,404,'Payment request not found');
  if(status==='refunded') {
    if(request.status!=='approved')return fail(res,409,'শুধু অনুমোদিত পেমেন্ট রিফান্ড করা যাবে');
    db.transaction(()=>{
      db.prepare("UPDATE platform_payment_requests SET status='refunded',reviewed_by=?,review_note=?,reviewed_at=CURRENT_TIMESTAMP WHERE id=?").run(req.user.email,reviewNote,id);
      db.prepare("UPDATE platform_invoices SET status='refunded' WHERE id=?").run(request.invoice_id);
    })();
  } else {
    if(request.status!=='pending')return fail(res,409,'এই পেমেন্ট রিকোয়েস্ট ইতিমধ্যে যাচাই করা হয়েছে');
    db.transaction(()=>{
      db.prepare('UPDATE platform_payment_requests SET status=?,reviewed_by=?,review_note=?,reviewed_at=CURRENT_TIMESTAMP WHERE id=?').run(status,req.user.email,reviewNote,id);
      if(status==='approved') {
        db.prepare("UPDATE platform_invoices SET status='paid',payment_method=?,payment_reference=?,paid_at=COALESCE(paid_at,CURRENT_TIMESTAMP) WHERE id=?").run(request.method,request.transaction_id,request.invoice_id);
        activateSchoolSubscription(request.school_id);
        db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(request.school_id,'payment_confirmed','payment-confirmed:'+request.invoice_id,'পেমেন্ট নিশ্চিত হয়েছে','আপনার সাবস্ক্রিপশন পেমেন্ট যাচাই করে নিশ্চিত করা হয়েছে।');
      }
    })();
  }
  writePlatformAudit(req,'payment_request_'+status,'payment_request',id,{invoiceId:request.invoice_id,schoolId:request.school_id,transactionId:request.transaction_id,reviewNote});
  res.json({ok:true,status,message:status==='approved'?'পেমেন্ট অনুমোদিত হয়েছে এবং সাবস্ক্রিপশন সক্রিয় করা হয়েছে।':status==='refunded'?'রিফান্ড রেকর্ড করা হয়েছে।':'পেমেন্ট রিকোয়েস্ট প্রত্যাখ্যান করা হয়েছে।'});
});
app.get('/api/platform/notifications',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  res.json({notifications:db.prepare('SELECT n.*,s.name AS school_name FROM platform_notifications n LEFT JOIN schools s ON s.id=n.school_id ORDER BY n.id DESC LIMIT 500').all()});
});
app.post('/api/platform/notifications/run-reminders',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const summary=processSubscriptionAutomation();
  writePlatformAudit(req,'subscription_reminders_processed','system','reminders',summary);
  res.json({ok:true,...summary});
});
app.get('/api/platform/support-tickets',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const status=String(req.query.status||'').trim();if(status&&!['open','in_progress','waiting','resolved','closed'].includes(status))return fail(res,400,'Invalid ticket status');
  const tickets=db.prepare("SELECT t.*,s.name AS school_name FROM platform_support_tickets t LEFT JOIN schools s ON s.id=t.school_id "+(status?'WHERE t.status=? ':'')+"ORDER BY CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END,t.updated_at DESC LIMIT 500").all(...(status?[status]:[]));
  res.json({tickets});
});
app.post('/api/platform/support-tickets',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const schoolId=req.body.schoolId?parseId(req.body.schoolId):null,subject=String(req.body.subject||'').trim(),message=String(req.body.message||'').trim(),priority=String(req.body.priority||'normal');
  if(!subject||subject.length>200||!message||message.length>10000||!['low','normal','high','urgent'].includes(priority))return fail(res,400,'Valid subject, message and priority required');
  if(schoolId&&!db.prepare('SELECT id FROM schools WHERE id=?').get(schoolId))return fail(res,404,'School not found');
  const x=db.prepare('INSERT INTO platform_support_tickets(school_id,subject,message,priority) VALUES(?,?,?,?)').run(schoolId,subject,message,priority);
  writePlatformAudit(req,'support_ticket_created','ticket',x.lastInsertRowid,{schoolId,priority});res.status(201).json({ok:true,id:Number(x.lastInsertRowid)});
});
app.get('/api/platform/support-tickets/:id/replies',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid ticket id');
  if(!db.prepare('SELECT id FROM platform_support_tickets WHERE id=?').get(id))return fail(res,404,'Ticket not found');
  res.json({replies:db.prepare('SELECT id,ticket_id,author_email,message,internal,created_at FROM platform_support_replies WHERE ticket_id=? ORDER BY id LIMIT 500').all(id).map(x=>({...x,internal:!!x.internal}))});
});
app.post('/api/platform/support-tickets/:id/replies',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),message=String(req.body.message||'').trim(),internal=req.body.internal===true?1:0;
  if(!id||!message||message.length>10000)return fail(res,400,'Ticket id and reply message are required');
  if(!db.prepare('SELECT id FROM platform_support_tickets WHERE id=?').get(id))return fail(res,404,'Ticket not found');
  const result=db.prepare('INSERT INTO platform_support_replies(ticket_id,author_email,message,internal) VALUES(?,?,?,?)').run(id,req.user.email,message,internal);
  db.prepare('UPDATE platform_support_tickets SET updated_at=CURRENT_TIMESTAMP WHERE id=?').run(id);
  writePlatformAudit(req,'support_reply_added','ticket',id,{internal:!!internal});
  res.status(201).json({ok:true,replyId:Number(result.lastInsertRowid)});
});
app.patch('/api/platform/support-tickets/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||'open'),priority=String(req.body.priority||'normal'),note=String(req.body.adminNote||'').slice(0,4000),assigned=String(req.body.assignedTo||'').slice(0,254);
  if(!id||!['open','in_progress','waiting','resolved','closed'].includes(status)||!['low','normal','high','urgent'].includes(priority))return fail(res,400,'Ticket status or priority invalid');
  const r=db.prepare('UPDATE platform_support_tickets SET status=?,priority=?,admin_note=?,assigned_to=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,priority,note,assigned,id);
  if(!r.changes)return fail(res,404,'Ticket not found');writePlatformAudit(req,'support_ticket_updated','ticket',id,{status,priority,assigned});res.json({ok:true});
});
app.get('/api/platform/dashboard',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const schoolCounts=db.prepare("SELECT COUNT(*) AS total,SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active,SUM(CASE WHEN status='trial' THEN 1 ELSE 0 END) AS trial,SUM(CASE WHEN status='suspended' THEN 1 ELSE 0 END) AS suspended,SUM(CASE WHEN status='expired' THEN 1 ELSE 0 END) AS expired FROM schools").get();
  const pendingApprovals=db.prepare("SELECT COUNT(*) AS count FROM school_registration_requests WHERE status='pending'").get().count;
  const subscribers=db.prepare("SELECT COUNT(DISTINCT school_id) AS count FROM platform_invoices WHERE status='paid'").get().count;
  const subscriptions=db.prepare("SELECT COUNT(*) AS count FROM schools WHERE status='active'").get().count;
  const invoiceSummary=db.prepare("SELECT currency,SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) AS revenue,SUM(CASE WHEN status IN ('pending','overdue') THEN amount ELSE 0 END) AS pending FROM platform_invoices GROUP BY currency").all();
  const recentRegistrations=db.prepare("SELECT id,school_name,email,country,requested_plan,status,created_at FROM school_registration_requests ORDER BY id DESC LIMIT 8").all();
  const recentActivity=db.prepare("SELECT action,entity_type,entity_id,created_at FROM audit_logs ORDER BY id DESC LIMIT 8").all();
  res.json({schoolCounts,pendingApprovals,subscribers,activeSubscriptions:subscriptions,invoiceSummary,recentRegistrations,recentActivity});
});
app.get('/api/platform/modules',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const modules=db.prepare('SELECT code,name,description,enabled FROM platform_modules ORDER BY name').all().map(m=>({...m,enabled:!!m.enabled,plans:Object.fromEntries(db.prepare('SELECT plan_code,enabled FROM platform_plan_modules WHERE module_code=?').all(m.code).map(p=>[p.plan_code,!!p.enabled]))}));
  res.json({modules,plans:db.prepare('SELECT code,name,active FROM platform_plans ORDER BY CASE code WHEN \'Trial\' THEN 0 WHEN \'Basic\' THEN 1 WHEN \'Standard\' THEN 2 ELSE 3 END').all()});
});
app.put('/api/platform/modules',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  if(!Array.isArray(req.body.modules)||req.body.modules.length>100)return fail(res,400,'A valid modules array is required');
  const allowedPlans=['Trial','Basic','Standard','Premium'];
  const updateModule=db.prepare('UPDATE platform_modules SET enabled=?,updated_at=CURRENT_TIMESTAMP WHERE code=?');
  const upsertPlan=db.prepare('INSERT INTO platform_plan_modules(plan_code,module_code,enabled,updated_at) VALUES(?,?,?,CURRENT_TIMESTAMP) ON CONFLICT(plan_code,module_code) DO UPDATE SET enabled=excluded.enabled,updated_at=CURRENT_TIMESTAMP');
  const tx=db.transaction(()=>{
    for(const item of req.body.modules){
      const code=String(item.code||'');
      if(!db.prepare('SELECT code FROM platform_modules WHERE code=?').get(code))throw new Error('Unknown module: '+code);
      if(typeof item.enabled!=='boolean'||!item.plans||typeof item.plans!=='object')throw new Error('Invalid module configuration');
      updateModule.run(item.enabled?1:0,code);
      for(const plan of allowedPlans)if(typeof item.plans[plan]==='boolean')upsertPlan.run(plan,code,item.plans[plan]?1:0);
    }
  });
  try{tx();}catch(e){return fail(res,400,e.message);}
  writePlatformAudit(req,'platform_modules_updated','module','all',{count:req.body.modules.length});
  res.json({ok:true,message:'মডিউল ও প্ল্যানভিত্তিক অনুমতি সংরক্ষিত হয়েছে।'});
});
app.get('/api/platform/announcements',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  res.json({announcements:db.prepare('SELECT id,title,message,audience,status,starts_at,ends_at,created_by,created_at,updated_at FROM platform_announcements ORDER BY id DESC LIMIT 300').all()});
});
app.post('/api/platform/announcements',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const title=String(req.body.title||'').trim(),message=String(req.body.message||'').trim(),audience=String(req.body.audience||'all'),status=String(req.body.status||'draft'),startsAt=String(req.body.startsAt||'').trim()||null,endsAt=String(req.body.endsAt||'').trim()||null;
  if(!title||title.length>180||!message||message.length>10000||!['all','trial','active','suspended','expired'].includes(audience)||!['draft','published'].includes(status))return fail(res,400,'শিরোনাম, বার্তা, audience ও status সঠিকভাবে দিন');
  if(startsAt&&endsAt&&startsAt>endsAt)return fail(res,400,'শেষের সময় শুরুর সময়ের পরে হতে হবে');
  const info=db.prepare('INSERT INTO platform_announcements(title,message,audience,status,starts_at,ends_at,created_by) VALUES(?,?,?,?,?,?,?)').run(title,message,audience,status,startsAt,endsAt,req.user.email||'');
  writePlatformAudit(req,'announcement_created','announcement',info.lastInsertRowid,{audience,status});
  res.status(201).json({ok:true,id:Number(info.lastInsertRowid)});
});
app.patch('/api/platform/announcements/:id',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),status=String(req.body.status||'');
  if(!id||!['draft','published','archived'].includes(status))return fail(res,400,'Valid announcement id and status required');
  const result=db.prepare('UPDATE platform_announcements SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status,id);
  if(!result.changes)return fail(res,404,'Announcement not found');
  writePlatformAudit(req,'announcement_status_updated','announcement',id,{status});res.json({ok:true});
});
app.get('/api/school-admin/announcements',auth,(req,res)=>{
  if(req.user.role!=='school_admin')return fail(res,403,'শুধু স্কুল অ্যাডমিনের জন্য');
  const school=db.prepare('SELECT status,plan FROM schools WHERE id=?').get(req.user.school_id);
  if(!school)return fail(res,404,'School not found');
  const announcements=db.prepare("SELECT id,title,message,starts_at,ends_at,created_at FROM platform_announcements WHERE status='published' AND (starts_at IS NULL OR starts_at<=CURRENT_TIMESTAMP) AND (ends_at IS NULL OR ends_at>=CURRENT_TIMESTAMP) AND (audience='all' OR audience=?) ORDER BY id DESC LIMIT 100").all(school.status);
  res.json({announcements});
});
function platformBackupDir(){return path.resolve(process.env.BACKUP_DIR||'./backups');}
function isPlatformOwnerRequest(req){const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();return Boolean(ownerEmail)&&req.user.email.toLowerCase()===ownerEmail;}
app.get('/api/platform/backups',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  if(!isPlatformOwnerRequest(req))return fail(res,403,'শুধু মূল মালিক অ্যাডমিন ব্যাকআপ দেখতে পারবেন');
  const dir=platformBackupDir();let backups=[];
  if(fs.existsSync(dir))backups=fs.readdirSync(dir,{withFileTypes:true}).filter(x=>x.isFile()&&/^school-platform-[0-9TZ-]+\.sqlite$/.test(x.name)).map(x=>{const full=path.join(dir,x.name),stat=fs.statSync(full);return {name:x.name,sizeBytes:stat.size,createdAt:stat.mtime.toISOString()};}).sort((a,b)=>b.createdAt.localeCompare(a.createdAt)).slice(0,100);
  res.json({backupDirectory:dir,backups});
});
app.post('/api/platform/backups',auth,allow('admin'),requirePlatformOwner,asyncRoute(async(req,res)=>{
  if(!isPlatformOwnerRequest(req))return fail(res,403,'শুধু মূল মালিক অ্যাডমিন ব্যাকআপ তৈরি করতে পারবেন');
  const dir=platformBackupDir();fs.mkdirSync(dir,{recursive:true});
  const filename='school-platform-'+new Date().toISOString().replace(/[:.]/g,'-')+'.sqlite';
  const full=path.join(dir,filename);
  await db.backup(full);
  const stat=fs.statSync(full);
  writePlatformAudit(req,'database_backup_created','backup',filename,{sizeBytes:stat.size});
  res.status(201).json({ok:true,backup:{name:filename,sizeBytes:stat.size,createdAt:stat.mtime.toISOString()},message:'ডাটাবেস ব্যাকআপ তৈরি হয়েছে। BACKUP_DIR অবশ্যই persistent disk-এ রাখুন।'});
}));
app.get('/api/platform/backups/:name/download',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  if(!isPlatformOwnerRequest(req))return fail(res,403,'শুধু মূল মালিক অ্যাডমিন ব্যাকআপ ডাউনলোড করতে পারবেন');
  const name=String(req.params.name||'');
  if(!/^school-platform-[0-9TZ-]+\.sqlite$/.test(name))return fail(res,400,'Invalid backup name');
  const full=path.join(platformBackupDir(),name);
  if(!fs.existsSync(full)||!fs.statSync(full).isFile())return fail(res,404,'Backup not found');
  res.download(full,name);
});
app.get('/api/platform/system-health',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  let integrity='unknown';try{integrity=db.pragma('quick_check',{simple:true});}catch(e){integrity='error';}
  const tables=['schools','school_admin_accounts','students','staff','platform_invoices','platform_support_tickets'];
  const counts={};for(const table of tables){try{counts[table]=db.prepare('SELECT COUNT(*) AS count FROM '+table).get().count;}catch(e){counts[table]=null;}}
  res.json({ok:integrity==='ok',application:'online',database:integrity==='ok'?'ok':'warning',databaseIntegrity:integrity,uptimeSeconds:Math.floor(process.uptime()),nodeVersion:process.version,counts,checkedAt:new Date().toISOString()});
});
app.get('/api/platform/reports.csv',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const rows=db.prepare("SELECT s.id,s.name,s.country,s.plan,s.status,s.trial_started_at,s.trial_ends_at,s.created_at,COALESCE((SELECT SUM(i.amount) FROM platform_invoices i WHERE i.school_id=s.id AND i.status='paid'),0) AS paid_total,COALESCE((SELECT SUM(i.amount) FROM platform_invoices i WHERE i.school_id=s.id AND i.status IN ('pending','overdue')),0) AS outstanding FROM schools s ORDER BY s.created_at DESC").all();
  const fields=['id','name','country','plan','status','trial_started_at','trial_ends_at','created_at','paid_total','outstanding'];
  const csvCell=value=>{const text=String(value??'');return '"'+(text.startsWith('=')||text.startsWith('+')||text.startsWith('-')||text.startsWith('@')?"'"+text:text).replace(/"/g,'""')+'"';};
  const csv=[fields.join(','),...rows.map(row=>fields.map(key=>csvCell(row[key])).join(','))].join('\r\n');
  res.set('Content-Type','text/csv; charset=utf-8').set('Content-Disposition','attachment; filename="school-platform-report.csv"').send('\uFEFF'+csv);
});
app.get('/api/platform/reports',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const schoolCounts=db.prepare("SELECT COUNT(*) AS total,SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active,SUM(CASE WHEN status='trial' THEN 1 ELSE 0 END) AS trial,SUM(CASE WHEN status='suspended' THEN 1 ELSE 0 END) AS suspended,SUM(CASE WHEN status='expired' THEN 1 ELSE 0 END) AS expired FROM schools").get();
  const invoices=db.prepare("SELECT currency,SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) AS paid_revenue,SUM(CASE WHEN status IN ('pending','overdue') THEN amount ELSE 0 END) AS outstanding,COUNT(*) AS invoice_count FROM platform_invoices GROUP BY currency").all();
  const registrations=db.prepare("SELECT status,COUNT(*) AS count FROM school_registration_requests GROUP BY status").all();
  const expiring=db.prepare("SELECT id,name,contact_email,plan,status,trial_ends_at FROM schools WHERE status='trial' AND trial_ends_at<=datetime('now','+7 days') ORDER BY trial_ends_at LIMIT 100").all();
  res.json({schoolCounts,invoices,registrations,expiring});
});
app.get('/api/platform/security-events',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const events=db.prepare('SELECT id,event_type,email,ip_address,user_agent,details,created_at FROM platform_security_events ORDER BY id DESC LIMIT 300').all();
  res.json({events});
});
app.get('/api/platform/audit-logs',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const logs=db.prepare('SELECT l.id,l.actor_user_id,u.email AS actor_email,l.action,l.entity_type,l.entity_id,l.details,l.created_at FROM audit_logs l LEFT JOIN users u ON u.id=l.actor_user_id ORDER BY l.id DESC LIMIT 300').all();
  res.json({logs});
});
app.post('/api/platform/schools/:id/extend-trial',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const id=parseId(req.params.id),days=Number(req.body.days);if(!id||!Number.isInteger(days)||days<1||days>365)return fail(res,400,'Choose 1–365 days');
  const school=db.prepare('SELECT id,status FROM schools WHERE id=?').get(id);if(!school)return fail(res,404,'School not found');
  db.prepare("UPDATE schools SET status='trial',trial_started_at=CASE WHEN status='trial' THEN trial_started_at ELSE CURRENT_TIMESTAMP END,trial_ends_at=datetime(CASE WHEN trial_ends_at>datetime('now') THEN trial_ends_at ELSE 'now' END, '+'||?||' days'),updated_at=CURRENT_TIMESTAMP WHERE id=?").run(days,id);
  writePlatformAudit(req,'trial_extended','school',id,{days});res.json({ok:true,school:db.prepare('SELECT id,name,status,trial_started_at,trial_ends_at FROM schools WHERE id=?').get(id)});
});

app.post('/api/auth/login', validateBody, (req,res) => {
  const email = String(req.body.email || '').trim().toLowerCase();
  const password = String(req.body.password || '');
  if (!email || !password) return fail(res,400,'Email and password required');
  const user = db.prepare('SELECT * FROM users WHERE email=? AND active=1').get(email);
  if (user && bcrypt.compareSync(password,user.password_hash)) {
    const token = jwt.sign({sub:user.id,role:user.role},JWT_SECRET,{expiresIn:'8h'});
    const configuredOwner=String(process.env.PLATFORM_ADMIN_EMAIL||process.env.ADMIN_EMAIL||'').trim().toLowerCase();
    const publicUser=safeUser(user);
    if(user.role==='admin') publicUser.isPlatformOwner=Boolean(configuredOwner)&&user.email.toLowerCase()===configuredOwner;
    return res.json({token,expiresIn:28800,user:publicUser});
  }
  const schoolAdmin=db.prepare("SELECT a.*,s.status AS school_status,s.trial_ends_at FROM school_admin_accounts a JOIN schools s ON s.id=a.school_id WHERE a.email=? AND a.active=1").get(email);
  const paymentAfterTrialRequired=db.prepare('SELECT value FROM platform_system_config WHERE key=?').get('paymentAfterTrial')?.value!=='false'; const trialValid=schoolAdmin&&(!paymentAfterTrialRequired||schoolAdmin.school_status!=='trial'||Date.parse(schoolAdmin.trial_ends_at+'Z')>=Date.now());
  if(!schoolAdmin||!bcrypt.compareSync(password,schoolAdmin.password_hash)||!trialValid||!['trial','active'].includes(schoolAdmin.school_status)) {
     db.prepare('INSERT INTO platform_security_events(event_type,email,ip_address,user_agent,details) VALUES(?,?,?,?,?)').run('failed_login',email.slice(0,254),String(req.ip||'').slice(0,100),String(req.get('user-agent')||'').slice(0,300),'Invalid credentials or inactive account');
     return fail(res,401,'ইমেইল/পাসওয়ার্ড ভুল অথবা স্কুলের অ্যাকাউন্ট সক্রিয় নেই');
   }
  const token=jwt.sign({sub:schoolAdmin.id,role:'school_admin',kind:'school_admin'},JWT_SECRET,{expiresIn:'8h'});
  res.json({token,expiresIn:28800,user:{id:schoolAdmin.id,name:schoolAdmin.name,email:schoolAdmin.email,role:'school_admin',schoolId:schoolAdmin.school_id,schoolStatus:schoolAdmin.school_status}});
});
app.get('/api/auth/me',auth,(req,res)=>res.json({user:safeUser(req.user)}));
app.post('/api/users',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const name=String(req.body.name||'').trim(), email=String(req.body.email||'').trim().toLowerCase(), password=String(req.body.password||''), role=String(req.body.role||'');
  if(!name||!/^\S+@\S+\.\S+$/.test(email)||password.length<12||!roles.includes(role)) return fail(res,400,'Name, valid email, role and password of at least 12 characters required');
  try {
    const info=db.prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)').run(name,email,bcrypt.hashSync(password,12),role);
    res.status(201).json({user:safeUser(db.prepare('SELECT id,name,email,role FROM users WHERE id=?').get(info.lastInsertRowid))});
  } catch(e) { if(String(e.message).includes('UNIQUE')) return fail(res,409,'Email already exists'); throw e; }
});

const schoolSettingKeys = ['schoolName','logoUrl','schoolCoverUrl','country','language','address','phone','email','academicYear','currency','timezone','smsProvider'];
const platformBrandingKeys = ['siteName','siteTagline','siteLogoUrl','siteHeroImageUrl','siteFaviconUrl','siteContactEmail','siteContactPhone','siteFooterText'];
const safeImageValue = value => {
  const text = String(value || '');
  if (text === '') return true;
  if (text.length > 2_100_000) return false;
  if (/^data:image\/(png|jpeg|webp|gif);base64,[A-Za-z0-9+/=]+$/i.test(text)) return true;
  return /^https:\/\/[^\s]+$/i.test(text);
};
app.get('/api/settings',auth,(req,res)=>{
  const rows=db.prepare('SELECT key,value FROM settings').all();
  const all=Object.fromEntries(rows.map(r=>[r.key,r.value]));
  res.json({settings:Object.fromEntries(schoolSettingKeys.filter(k=>all[k]!==undefined).map(k=>[k,all[k]]))});
});
app.put('/api/settings',auth,allow('admin'),express.json({limit:'10mb'}),validateBody,(req,res)=>{
  const save=db.prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
  for (const key of ['logoUrl','schoolCoverUrl']) {
    if (req.body[key] !== undefined && !safeImageValue(req.body[key])) return fail(res,400,'Invalid image format or image is too large');
  }
  const tx=db.transaction(()=>{ for(const key of schoolSettingKeys) if(req.body[key]!==undefined) save.run(key,String(req.body[key]).slice(0,2_100_000)); }); tx();
  const rows=db.prepare('SELECT key,value FROM settings').all();
  const all=Object.fromEntries(rows.map(r=>[r.key,r.value]));
  res.json({ok:true,settings:Object.fromEntries(schoolSettingKeys.filter(k=>all[k]!==undefined).map(k=>[k,all[k]]))});
});
app.get('/api/public/branding',(req,res)=>{
  const rows=db.prepare('SELECT key,value FROM settings WHERE key IN (?,?,?,?,?,?,?,?)').all(...platformBrandingKeys);
  const branding=Object.fromEntries(rows.map(r=>[r.key,r.value]));
  res.set('Cache-Control','no-store').json({branding});
});
app.put('/api/platform-branding',auth,allow('admin'),express.json({limit:'10mb'}),validateBody,(req,res)=>{
  const configuredOwner=String(process.env.PLATFORM_ADMIN_EMAIL || process.env.ADMIN_EMAIL || '').trim().toLowerCase();
  if (!configuredOwner || req.user.email.toLowerCase() !== configuredOwner) return fail(res,403,'শুধু প্ল্যাটফর্ম সুপার অ্যাডমিন এই সেটিংস পরিবর্তন করতে পারবেন');
  for (const key of ['siteLogoUrl','siteHeroImageUrl','siteFaviconUrl']) {
    if (req.body[key] !== undefined && !safeImageValue(req.body[key])) return fail(res,400,'Invalid image format or image is too large');
  }
  const save=db.prepare('INSERT INTO settings(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
  const tx=db.transaction(()=>{ for(const key of platformBrandingKeys) if(req.body[key]!==undefined) save.run(key,String(req.body[key]).slice(0,2_100_000)); }); tx();
  const rows=db.prepare('SELECT key,value FROM settings WHERE key IN (?,?,?,?,?,?,?,?)').all(...platformBrandingKeys);
  res.json({ok:true,settings:Object.fromEntries(rows.map(r=>[r.key,r.value]))});
});
  
// Payment gateway credentials are encrypted at rest and never returned by the read API.
const paymentConfigKey = crypto.createHash('sha256').update(JWT_SECRET + '|payment-gateway-config-v1').digest();
function encryptPaymentCredentials(value) {
  const iv = crypto.randomBytes(12);
  const cipher = crypto.createCipheriv('aes-256-gcm', paymentConfigKey, iv);
  const encrypted = Buffer.concat([cipher.update(JSON.stringify(value), 'utf8'), cipher.final()]);
  return [iv.toString('base64'), cipher.getAuthTag().toString('base64'), encrypted.toString('base64')].join('.');
}
function decryptPaymentCredentials(value) {
  if (!value) return {};
  const [iv, tag, encrypted] = value.split('.');
  const decipher = crypto.createDecipheriv('aes-256-gcm', paymentConfigKey, Buffer.from(iv, 'base64'));
  decipher.setAuthTag(Buffer.from(tag, 'base64'));
  return JSON.parse(Buffer.concat([decipher.update(Buffer.from(encrypted, 'base64')), decipher.final()]).toString('utf8'));
}
const gatewayFields = {
  bkash: ['appKey','appSecret','username','password'],
  nagad: ['merchantPrivateKey','pgPublicKey']
};
app.get('/api/payment-gateways', auth, allow('admin'), requirePlatformOwner, (req,res) => {
  const rows = db.prepare('SELECT provider,merchant_id,encrypted_credentials,enabled,updated_at FROM payment_gateway_settings').all();
  const gateways = {};
  for (const provider of ['bkash','nagad']) {
    const row = rows.find(r => r.provider === provider);
    let credentials = {};
    try { credentials = row ? decryptPaymentCredentials(row.encrypted_credentials) : {}; } catch { return fail(res,500,'Payment settings could not be decrypted. Check the server secret configuration.'); }
    gateways[provider] = {
      merchantId: row ? row.merchant_id : '',
      enabled: !!(row && row.enabled),
      configured: !!(row && row.merchant_id && gatewayFields[provider].every(key => !!credentials[key])),
      credentialStatus: Object.fromEntries(gatewayFields[provider].map(key => [key, !!credentials[key]])),
      updatedAt: row ? row.updated_at : null
    };
  }
  res.json({gateways});
});
app.put('/api/payment-gateways/:provider', auth, allow('admin'), requirePlatformOwner, validateBody, (req,res) => {
  const provider = String(req.params.provider || '').toLowerCase();
  if (!gatewayFields[provider]) return fail(res,400,'Unsupported payment provider');
  const merchantId = String(req.body.merchantId || '').trim().slice(0,120);
  const enabled = req.body.enabled === true ? 1 : 0;
  const supplied = req.body.credentials && typeof req.body.credentials === 'object' && !Array.isArray(req.body.credentials) ? req.body.credentials : {};
  const existing = db.prepare('SELECT encrypted_credentials FROM payment_gateway_settings WHERE provider=?').get(provider);
  let credentials = {};
  try { credentials = existing ? decryptPaymentCredentials(existing.encrypted_credentials) : {}; }
  catch { return fail(res,500,'Saved payment credentials could not be decrypted. Check the server secret configuration.'); }
  for (const key of gatewayFields[provider]) {
    if (supplied[key] !== undefined && String(supplied[key]).trim()) {
      if (String(supplied[key]).length > 12000) return fail(res,400,'Credential value is too long');
      credentials[key] = String(supplied[key]);
    }
  }
  if (enabled && (!merchantId || !gatewayFields[provider].every(key => !!credentials[key]))) {
    return fail(res,400,'Merchant ID and all required credentials must be saved before enabling this configuration');
  }
  const encrypted = encryptPaymentCredentials(credentials);
  db.prepare(`INSERT INTO payment_gateway_settings(provider,merchant_id,encrypted_credentials,enabled,updated_at)
    VALUES(?,?,?,?,CURRENT_TIMESTAMP)
    ON CONFLICT(provider) DO UPDATE SET merchant_id=excluded.merchant_id,encrypted_credentials=excluded.encrypted_credentials,enabled=excluded.enabled,updated_at=CURRENT_TIMESTAMP`)
    .run(provider,merchantId,encrypted,enabled);
  res.json({ok:true,message:'Payment gateway settings saved securely. Live checkout still requires provider API integration and callback verification.'});
});



// Student self-service panel API: every query is scoped to the authenticated student's linked record.
app.get('/api/student/me',auth,allow('student'),(req,res)=>{
 const student=db.prepare("SELECT id,school_id,student_code,name,class_name,roll,status FROM students WHERE user_id=? AND status='active'").get(req.user.id);
 if(!student)return fail(res,404,'No active student profile is linked to this login');
 if(!student.school_id)return fail(res,403,'এই শিক্ষার্থী প্রোফাইলটি এখনো কোনো স্কুলের সঙ্গে নিরাপদভাবে যুক্ত করা হয়নি');
 const attendance=db.prepare('SELECT attendance_date,status,note FROM attendance WHERE student_id=? AND school_id=? ORDER BY attendance_date DESC LIMIT 120').all(student.id,student.school_id);
 const fees=db.prepare('SELECT id,description,fee_type,billing_period,amount,paid_amount,due_date,status FROM fees WHERE student_id=? AND school_id=? ORDER BY due_date DESC,id DESC LIMIT 200').all(student.id,student.school_id);
 const homework=db.prepare('SELECT id,subject,title,description,due_date FROM homework WHERE class_name=? AND school_id=? ORDER BY due_date DESC LIMIT 100').all(student.class_name,student.school_id);
 const results=db.prepare('SELECT r.subject,r.marks,r.max_marks,e.name AS exam_name,e.exam_date FROM results r JOIN exams e ON e.id=r.exam_id AND e.school_id=r.school_id WHERE r.student_id=? AND r.school_id=? ORDER BY e.exam_date DESC,r.subject').all(student.id,student.school_id);
 const timetable=db.prepare("SELECT weekday,period,subject,starts_at,ends_at,room FROM school_timetable WHERE class_name=? AND school_id=? ORDER BY CASE weekday WHEN 'Saturday' THEN 1 WHEN 'Sunday' THEN 2 WHEN 'Monday' THEN 3 WHEN 'Tuesday' THEN 4 WHEN 'Wednesday' THEN 5 WHEN 'Thursday' THEN 6 ELSE 7 END,period").all(student.class_name,student.school_id);
 res.json({student,attendance,fees,homework,results,timetable});
});
app.get('/api/teacher/me',auth,allow('teacher'),(req,res)=>{
 const staff=db.prepare('SELECT id,school_id,name,designation FROM staff WHERE user_id=? AND active=1').get(req.user.id);
 if(!staff)return fail(res,404,'No active teacher profile is linked to this login');
 if(!staff.school_id)return fail(res,403,'এই শিক্ষক প্রোফাইলটি এখনো কোনো স্কুলের সঙ্গে নিরাপদভাবে যুক্ত করা হয়নি');
 const classes=db.prepare('SELECT DISTINCT class_name FROM school_timetable WHERE teacher_id=? AND school_id=? ORDER BY class_name').all(staff.id,staff.school_id).map(x=>x.class_name);
 res.json({teacher:{id:staff.id,name:staff.name,designation:staff.designation},classes});
});
function teacherStaffRecord(userId){return db.prepare('SELECT id,school_id FROM staff WHERE user_id=? AND active=1').get(userId)||null;}
function teacherStaffId(userId){const row=teacherStaffRecord(userId);return row?row.id:null;}
function teacherSchoolId(userId){const row=teacherStaffRecord(userId);return row?row.school_id:null;}
function teacherClassNames(userId){const staff=teacherStaffRecord(userId);return staff&&staff.school_id?db.prepare('SELECT DISTINCT class_name FROM school_timetable WHERE teacher_id=? AND school_id=? ORDER BY class_name').all(staff.id,staff.school_id).map(r=>r.class_name):[];}
function teacherCanAccessClass(userId,className){return teacherClassNames(userId).includes(String(className||''));}
app.get('/api/teacher/class-students',auth,allow('teacher'),(req,res)=>{
 const className=String(req.query.class_name||'');
 if(!teacherCanAccessClass(req.user.id,className))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 const schoolId=teacherSchoolId(req.user.id);if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
 const rows=db.prepare("SELECT id,name,class_name,roll,student_code FROM students WHERE class_name=? AND school_id=? AND status='active' ORDER BY CAST(roll AS INTEGER),roll,name").all(className,schoolId);
 res.json({students:rows});
});
app.get('/api/teacher/attendance',auth,allow('teacher'),(req,res)=>{
 const className=String(req.query.class_name||''),date=String(req.query.date||new Date().toISOString().slice(0,10));
 if(!teacherCanAccessClass(req.user.id,className))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 if(!/^\d{4}-\d{2}-\d{2}$/.test(date))return fail(res,400,'সঠিক তারিখ দিন');
 const schoolId=teacherSchoolId(req.user.id);if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
 const rows=db.prepare("SELECT s.id,s.name,s.roll,a.status,a.note FROM students s LEFT JOIN attendance a ON a.student_id=s.id AND a.school_id=? AND a.attendance_date=? WHERE s.class_name=? AND s.school_id=? AND s.status='active' ORDER BY CAST(s.roll AS INTEGER),s.roll,s.name").all(schoolId,date,className,schoolId);
 res.json({date,className,students:rows});
});
app.get('/api/teacher/timetable',auth,allow('teacher'),(req,res)=>{
 const staffId=teacherStaffId(req.user.id);if(!staffId)return fail(res,404,'শিক্ষক প্রোফাইল পাওয়া যায়নি');
 const schoolId=teacherSchoolId(req.user.id);if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
 res.json({timetable:db.prepare('SELECT class_name,weekday,period,subject,starts_at,ends_at,room FROM school_timetable WHERE teacher_id=? AND school_id=? ORDER BY class_name,weekday,period').all(staffId,schoolId)});
});
app.post('/api/timetable',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,teacherId=parseId(b.teacher_id),period=Number(b.period);
 if(!teacherId||!String(b.class_name||'').trim()||!String(b.weekday||'').trim()||!Number.isInteger(period)||period<1||!String(b.subject||'').trim())return fail(res,400,'শিক্ষক, ক্লাস, দিন, পিরিয়ড ও বিষয় দিতে হবে');
 const staff=db.prepare('SELECT id,school_id FROM staff WHERE id=? AND active=1').get(teacherId);if(!staff)return fail(res,404,'সক্রিয় শিক্ষক পাওয়া যায়নি');
 try{db.prepare(`INSERT INTO timetable(school_id,class_name,weekday,period,subject,teacher_id,starts_at,ends_at,room) VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(class_name,weekday,period) DO UPDATE SET school_id=excluded.school_id,subject=excluded.subject,teacher_id=excluded.teacher_id,starts_at=excluded.starts_at,ends_at=excluded.ends_at,room=excluded.room`).run(staff.school_id,String(b.class_name).trim(),String(b.weekday),period,String(b.subject).trim(),teacherId,b.starts_at||null,b.ends_at||null,b.room||null);res.json({ok:true});}
 catch(e){return fail(res,400,'রুটিন সংরক্ষণ করা যায়নি: '+e.message);}
});


app.get('/api/dashboard',auth,(req,res)=>{
  const count=table=>db.prepare('SELECT COUNT(*) n FROM '+table).get().n;
  const outstanding=db.prepare("SELECT COALESCE(SUM(amount-paid_amount),0) amount FROM fees WHERE status!='paid'").get().amount;
  res.json({students:count('students'),staff:count('staff'),exams:count('exams'),notices:count('notices'),outstandingFees:outstanding});
});
app.get('/api/students',auth,allow('admin','teacher','accountant','guardian'),(req,res)=>{
  const {className,status='active',q=''}=req.query;
  let sql='SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,created_at,user_id FROM students WHERE 1=1', args=[];
  if(className){sql+=' AND class_name=?';args.push(String(className));}
  if(status!=='all'){sql+=' AND status=?';args.push(String(status));}
  if(q){sql+=' AND (name LIKE ? OR student_code LIKE ? OR roll LIKE ?)';args.push('%'+q+'%','%'+q+'%','%'+q+'%');}
  if(req.user.role==='guardian') { const guardian=db.prepare('SELECT id FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.id); if(!guardian.length)return res.json({students:[]}); sql+=' AND id IN ('+guardian.map(()=>'?').join(',')+')';args.push(...guardian); }
  res.json({students:db.prepare(sql+' ORDER BY class_name,roll LIMIT 500').all(...args)});
});
app.post('/api/students',auth,allow('admin','teacher'),validateBody,(req,res)=>{
  const b=req.body, name=String(b.name||'').trim(), cls=String(b.class_name||'').trim(), roll=String(b.roll||'').trim();
  const email=String(b.email||'').trim().toLowerCase(), password=String(b.password||'');
  if(!name||!cls||!roll)return fail(res,400,'Student name, class and roll are required');
  if((email||password) && (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||password.length<12))return fail(res,400,'Student login needs a valid email and password of at least 12 characters');
  try {
    const create=db.transaction(()=>{
      let userId=null;
      if(email){const u=db.prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'student')").run(name,email,bcrypt.hashSync(password,12));userId=u.lastInsertRowid;}
      let schoolId=null;
      if(req.user.role==='teacher')schoolId=teacherSchoolId(req.user.id);
      else if(req.user.role==='admin'&&req.user.school_id)schoolId=req.user.school_id;
      if(req.user.role==='teacher'&&!schoolId)throw new Error('শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
      if(schoolId&&!db.prepare('SELECT id FROM school_classes WHERE school_id=? AND class_name=? AND active=1 LIMIT 1').get(schoolId,cls))throw new Error('এই শ্রেণিটি আপনার স্কুলের ক্লাস তালিকায় নেই');
      const x=db.prepare('INSERT INTO students(school_id,student_code,name,class_name,roll,guardian_name,guardian_phone,guardian_user_id,user_id) VALUES(?,?,?,?,?,?,?,?,?)').run(schoolId,b.student_code||null,name,cls,roll,b.guardian_name||null,b.guardian_phone||null,b.guardian_user_id||null,userId);
      return db.prepare('SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,user_id,school_id FROM students WHERE id=?').get(x.lastInsertRowid);
    });
    res.status(201).json({student:create()});
  } catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'Email or student code already exists');throw e;}
});
app.post('/api/students/:id/deactivate',auth,allow('admin'),(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid student id');
 const student=db.prepare('SELECT id,user_id FROM students WHERE id=?').get(id);if(!student)return fail(res,404,'Student not found');
 const tx=db.transaction(()=>{db.prepare("UPDATE students SET status='inactive' WHERE id=?").run(id);if(student.user_id)db.prepare('UPDATE users SET active=0 WHERE id=?').run(student.user_id);});
 tx();res.json({ok:true,message:'Student account deactivated; academic and payment history retained.'});
});
app.patch('/api/students/:id',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid id');
 const keys=['student_code','name','class_name','roll','guardian_name','guardian_phone','status']; const updates=keys.filter(k=>req.body[k]!==undefined);
 if(!updates.length)return fail(res,400,'No editable fields supplied');
 const stmt=db.prepare('UPDATE students SET '+updates.map(k=>k+'=?').join(',')+' WHERE id=?');
 const result=stmt.run(...updates.map(k=>req.body[k]),id);if(!result.changes)return fail(res,404,'Student not found');
 res.json({student:db.prepare('SELECT * FROM students WHERE id=?').get(id)});
});
app.get('/api/staff',auth,allow('admin','teacher'),(req,res)=>res.json({staff:db.prepare('SELECT id,user_id,name,designation,phone,joined_on,active FROM staff ORDER BY name LIMIT 500').all()}));
app.post('/api/staff',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,name=String(b.name||'').trim(),designation=String(b.designation||'').trim();
 const email=String(b.email||'').trim().toLowerCase(),password=String(b.password||'');
 if(!name||!designation)return fail(res,400,'Name and designation required');
 if((email||password)&&(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||password.length<12))return fail(res,400,'Teacher login needs a valid email and password of at least 12 characters');
 try{
  const create=db.transaction(()=>{
   let userId=null;
   if(email){const u=db.prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'teacher')").run(name,email,bcrypt.hashSync(password,12));userId=u.lastInsertRowid;}
   const x=db.prepare('INSERT INTO staff(user_id,name,designation,phone,joined_on) VALUES(?,?,?,?,?)').run(userId,String(name),String(designation),b.phone||null,b.joined_on||null);
   return db.prepare('SELECT id,user_id,name,designation,phone,joined_on,active FROM staff WHERE id=?').get(x.lastInsertRowid);
  });
  res.status(201).json({staff:create()});
 }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'Teacher email already exists');throw e;}
});

app.get('/api/attendance',auth,allow('admin','teacher','guardian','student'),(req,res)=>{
 const date=String(req.query.date||new Date().toISOString().slice(0,10));
 if(!/^\\d{4}-\\d{2}-\\d{2}$/.test(date))return fail(res,400,'সঠিক তারিখ দিন');
 let sql='SELECT a.*,s.name student_name,s.class_name,s.roll FROM attendance a JOIN students s ON s.id=a.student_id AND s.school_id=a.school_id WHERE a.attendance_date=?',args=[date];
 if(req.user.role==='student'){
  const st=db.prepare('SELECT id,school_id FROM students WHERE user_id=? AND status=\'active\'').get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  sql+=' AND a.student_id=? AND a.school_id=?';args.push(st.id,st.school_id);
 }else if(req.user.role==='guardian'){
  const linked=db.prepare('SELECT id,school_id FROM students WHERE guardian_user_id=? AND status=\'active\' AND school_id IS NOT NULL').all(req.user.id);
  if(!linked.length)return res.json({date,attendance:[]});
  sql+=' AND ('+linked.map(()=>'(a.student_id=? AND a.school_id=?)').join(' OR ')+')';
  linked.forEach(x=>args.push(x.id,x.school_id));
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id),classes=teacherClassNames(req.user.id);
  if(!schoolId||!classes.length)return res.json({date,attendance:[]});
  sql+=' AND a.school_id=? AND s.class_name IN ('+classes.map(()=>'?').join(',')+')';args.push(schoolId,...classes);
 }else if(req.user.role==='admin'&&req.user.school_id){
  sql+=' AND a.school_id=?';args.push(req.user.school_id);
 }
 res.json({date,attendance:db.prepare(sql+' ORDER BY s.class_name,s.roll').all(...args)});
});
app.post('/api/attendance/bulk',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const {date,records}=req.body;if(!/^\d{4}-\d{2}-\d{2}$/.test(String(date))||!Array.isArray(records)||records.length>500)return fail(res,400,'Valid date and up to 500 records required');
 const save=db.prepare("INSERT INTO attendance(school_id,student_id,attendance_date,status,note,marked_by) VALUES(?,?,?,?,?,?) ON CONFLICT(student_id,attendance_date) DO UPDATE SET school_id=excluded.school_id,status=excluded.status,note=excluded.note,marked_by=excluded.marked_by");
 const tx=db.transaction(()=>records.forEach(r=>{if(!parseId(r.student_id)||!['present','absent','late','leave'].includes(r.status))throw new Error('Invalid attendance record');const student=db.prepare('SELECT class_name,school_id FROM students WHERE id=?').get(Number(r.student_id));if(!student)throw new Error('Student not found');if(req.user.role==='teacher'){const schoolId=teacherSchoolId(req.user.id);if(!schoolId||student.school_id!==schoolId||!teacherCanAccessClass(req.user.id,student.class_name))throw new Error('শুধু নিজের স্কুলের দায়িত্বপ্রাপ্ত ক্লাসের উপস্থিতি নেওয়া যাবে');}save.run(student.school_id,Number(r.student_id),date,r.status,r.note||null,req.user.id)}));
 try{tx();res.json({ok:true,saved:records.length});}catch(e){return fail(res,400,e.message);}
});
app.get('/api/homework',auth,(req,res)=>{
 let sql='SELECT * FROM homework WHERE school_id IS NOT NULL',where=[],args=[];
 if(req.user.role==='student'){
  const st=db.prepare("SELECT class_name,school_id FROM students WHERE user_id=? AND status='active'").get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  where.push('school_id=? AND class_name=?');args.push(st.school_id,st.class_name);
 }else if(req.user.role==='guardian'){
  const linked=db.prepare("SELECT DISTINCT class_name,school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL AND class_name IS NOT NULL").all(req.user.id);
  if(!linked.length)return res.json({homework:[]});
  where.push('('+linked.map(()=>'(school_id=? AND class_name=?)').join(' OR ')+')');
  linked.forEach(x=>args.push(x.school_id,x.class_name));
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id),classes=teacherClassNames(req.user.id);
  if(!schoolId||!classes.length)return res.json({homework:[]});
  where.push('school_id=? AND class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(schoolId,...classes);
 }else if(req.user.role==='school_admin'){
  where.push('school_id=?');args.push(req.user.school_id);
 }else if(req.user.role==='admin'&&req.user.school_id){
  where.push('school_id=?');args.push(req.user.school_id);
 }
 if(where.length)sql+=' AND '+where.join(' AND ');
 res.json({homework:db.prepare(sql+' ORDER BY due_date DESC LIMIT 300').all(...args)});
});
app.post('/api/homework',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body;if(!b.class_name||!b.subject||!b.title)return fail(res,400,'Class, subject and title required');
 let schoolId=null;
 if(req.user.role==='teacher'){
   schoolId=teacherSchoolId(req.user.id);
   if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
   if(!teacherCanAccessClass(req.user.id,b.class_name))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 }
 const x=db.prepare('INSERT INTO homework(school_id,class_name,subject,title,description,due_date,created_by) VALUES(?,?,?,?,?,?,?)').run(schoolId,b.class_name,b.subject,b.title,b.description||null,b.due_date||null,req.user.id);
 res.status(201).json({homework:db.prepare('SELECT * FROM homework WHERE id=?').get(x.lastInsertRowid)});
});
app.get('/api/exams',auth,(req,res)=>{
 let sql='SELECT * FROM exams WHERE school_id IS NOT NULL',where=[],args=[];
 if(req.user.role==='student'){
  const st=db.prepare("SELECT class_name,school_id FROM students WHERE user_id=? AND status='active'").get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  where.push('school_id=? AND class_name=?');args.push(st.school_id,st.class_name);
 }else if(req.user.role==='guardian'){
  const linked=db.prepare("SELECT DISTINCT class_name,school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL AND class_name IS NOT NULL").all(req.user.id);
  if(!linked.length)return res.json({exams:[]});
  where.push('('+linked.map(()=>'(school_id=? AND class_name=?)').join(' OR ')+')');
  linked.forEach(x=>args.push(x.school_id,x.class_name));
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id),classes=teacherClassNames(req.user.id);
  if(!schoolId||!classes.length)return res.json({exams:[]});
  where.push('school_id=? AND class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(schoolId,...classes);
 }else if(req.user.role==='school_admin'){
  where.push('school_id=?');args.push(req.user.school_id);
 }else if(req.user.role==='admin'&&req.user.school_id){
  where.push('school_id=?');args.push(req.user.school_id);
 }
 if(where.length)sql+=' AND '+where.join(' AND ');
 res.json({exams:db.prepare(sql+' ORDER BY exam_date DESC LIMIT 300').all(...args)});
});
app.post('/api/exams',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body,name=String(b.name||'').trim(),className=String(b.class_name||'').trim();
 if(!name||!className)return fail(res,400,'Exam name and class required');
 let schoolId=null;
 if(req.user.role==='teacher'){
  schoolId=teacherSchoolId(req.user.id);
  if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
  if(!teacherCanAccessClass(req.user.id,className))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 }else if(req.user.role==='admin'&&req.user.school_id){schoolId=req.user.school_id;}
 if(schoolId&&!db.prepare('SELECT id FROM school_classes WHERE school_id=? AND class_name=? AND active=1 LIMIT 1').get(schoolId,className))return fail(res,400,'এই শ্রেণিটি আপনার স্কুলের ক্লাস তালিকায় নেই');
 const x=db.prepare('INSERT INTO exams(school_id,name,class_name,exam_date,academic_year) VALUES(?,?,?,?,?)').run(schoolId,name,className,b.exam_date||null,b.academic_year||null);
 res.status(201).json({exam:db.prepare('SELECT * FROM exams WHERE id=?').get(x.lastInsertRowid)});
});
app.post('/api/results',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body,examId=parseId(b.exam_id),studentId=parseId(b.student_id),subject=String(b.subject||'').trim(),marks=Number(b.marks),maxMarks=Number(b.max_marks);
 if(!examId||!studentId||!subject||subject.length>120||!Number.isFinite(marks)||!Number.isFinite(maxMarks)||maxMarks<=0||marks<0||marks>maxMarks)return fail(res,400,'Valid exam, student, subject and marks are required');
 const pair=db.prepare('SELECT e.class_name,e.school_id exam_school,s.class_name student_class,s.school_id student_school FROM exams e JOIN students s ON s.id=? WHERE e.id=?').get(studentId,examId);
 if(!pair)return fail(res,404,'Exam or student not found');
 if(pair.class_name!==pair.student_class)return fail(res,400,'Exam and student must belong to the same class');
 const legacyUnassigned=req.user.role==='admin'&&!req.user.school_id&&!pair.exam_school&&!pair.student_school;
 if(!legacyUnassigned&&(!pair.exam_school||pair.exam_school!==pair.student_school))return fail(res,403,'পরীক্ষা ও শিক্ষার্থী একই স্কুলের হতে হবে');
 if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id);
  if(!schoolId||pair.exam_school!==schoolId||!teacherCanAccessClass(req.user.id,pair.class_name))return fail(res,403,'এই শিক্ষার্থীর ফলাফল সম্পাদনার অনুমতি নেই');
 }else if(req.user.role==='admin'&&req.user.school_id&&pair.exam_school!==req.user.school_id)return fail(res,403,'অন্য স্কুলের ফলাফল সম্পাদনার অনুমতি নেই');
 db.prepare('INSERT INTO results(school_id,exam_id,student_id,subject,marks,max_marks) VALUES(?,?,?,?,?,?) ON CONFLICT(exam_id,student_id,subject) DO UPDATE SET school_id=excluded.school_id,marks=excluded.marks,max_marks=excluded.max_marks').run(pair.exam_school||null,examId,studentId,subject,marks,maxMarks);
 res.json({ok:true});
});
app.get('/api/results',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
 let sql='SELECT r.*,e.name exam_name,e.class_name,s.name student_name,s.roll FROM results r JOIN exams e ON e.id=r.exam_id AND e.school_id=r.school_id JOIN students s ON s.id=r.student_id AND s.school_id=r.school_id WHERE r.school_id IS NOT NULL',where=[],args=[];
 if(req.query.exam_id){where.push('r.exam_id=?');args.push(Number(req.query.exam_id));}
 if(req.user.role==='student'){
  const st=db.prepare("SELECT id,school_id FROM students WHERE user_id=? AND status='active'").get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  where.push('r.student_id=? AND r.school_id=?');args.push(st.id,st.school_id);
 }else if(req.user.role==='guardian'){
  const linked=db.prepare("SELECT id,school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL").all(req.user.id);
  if(!linked.length)return res.json({results:[]});
  where.push('('+linked.map(()=>'(r.student_id=? AND r.school_id=?)').join(' OR ')+')');
  linked.forEach(x=>args.push(x.id,x.school_id));
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id),classes=teacherClassNames(req.user.id);
  if(!schoolId||!classes.length)return res.json({results:[]});
  where.push('r.school_id=? AND e.class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(schoolId,...classes);
 }else if(req.user.role==='school_admin'){
  where.push('r.school_id=?');args.push(req.user.school_id);
 }else if(req.user.role==='admin'&&req.user.school_id){
  where.push('r.school_id=?');args.push(req.user.school_id);
 }
 if(where.length)sql+=' AND '+where.join(' AND ');
 res.json({results:db.prepare(sql+' ORDER BY e.exam_date DESC,s.class_name,s.roll,r.subject LIMIT 2000').all(...args)});
});
app.get('/api/fees',auth,allow('admin','accountant'),(req,res)=>{
 let sql='SELECT f.*,s.name student_name,s.class_name,s.roll FROM fees f JOIN students s ON s.id=f.student_id',args=[];
 if(req.query.student_id){sql+=' WHERE f.student_id=?';args.push(Number(req.query.student_id));}
 sql+=' ORDER BY f.due_date DESC,f.id DESC LIMIT 1000';
 res.json({fees:db.prepare(sql).all(...args)});
});
app.post('/api/fees',auth,allow('admin','accountant'),validateBody,(req,res)=>{
 const b=req.body, studentId=parseId(b.student_id), amount=Number(b.amount);
 const types=['monthly_tuition','exam_fee','admission_fee','session_fee','transport_fee','development_fee','other'];
 const feeType=types.includes(b.fee_type)?b.fee_type:'other';
 if(!studentId||!String(b.description||'').trim()||!Number.isFinite(amount)||amount<=0)return fail(res,400,'Student, description and positive amount required');
 const student=db.prepare('SELECT id FROM students WHERE id=?').get(studentId);if(!student)return fail(res,404,'Student not found');
 const x=db.prepare("INSERT INTO fees(student_id,description,amount,paid_amount,due_date,status,fee_type,billing_period) VALUES(?,?,?,0,?,'unpaid',?,?)").run(studentId,String(b.description).trim(),amount,b.due_date||null,feeType,b.billing_period||null);
 res.status(201).json({fee:db.prepare('SELECT * FROM fees WHERE id=?').get(x.lastInsertRowid)});
});
app.get('/api/fees/:id/payments',auth,allow('admin','accountant'),(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'Invalid fee id');
 const fee=db.prepare('SELECT id,student_id FROM fees WHERE id=?').get(id);if(!fee)return fail(res,404,'Fee not found');
 res.json({payments:db.prepare('SELECT id,receipt_no,amount,method,reference,created_at FROM fee_payments WHERE fee_id=? ORDER BY id DESC').all(id)});
});
app.post('/api/fees/:id/payment',auth,allow('admin','accountant'),validateBody,(req,res)=>{
 const id=parseId(req.params.id),amount=Number(req.body.amount),method=String(req.body.method||'cash');
 if(!id||!Number.isFinite(amount)||amount<=0||!['cash','bank','bkash','nagad'].includes(method))return fail(res,400,'Valid fee id, positive amount and payment method required');
 const fee=db.prepare('SELECT * FROM fees WHERE id=?').get(id);if(!fee)return fail(res,404,'Fee not found');
 const balance=Number((fee.amount-fee.paid_amount).toFixed(2));
 if(amount>balance+0.001)return fail(res,400,'Payment exceeds the outstanding balance');
 const receiptNo='RCPT-'+new Date().toISOString().slice(0,10).replace(/-/g,'')+'-'+String(Date.now()).slice(-6);
 const tx=db.transaction(()=>{
   db.prepare('INSERT INTO fee_payments(fee_id,receipt_no,amount,method,reference,received_by) VALUES(?,?,?,?,?,?)').run(id,receiptNo,amount,method,String(req.body.reference||'').slice(0,100)||null,req.user.id);
   const paid=Number((fee.paid_amount+amount).toFixed(2)),status=paid>=fee.amount?'paid':paid>0?'partial':'unpaid';
   db.prepare('UPDATE fees SET paid_amount=?,status=? WHERE id=?').run(paid,status,id);
 });
 tx();
 res.json({ok:true,receipt:{receipt_no:receiptNo,amount,method,created_at:new Date().toISOString()},fee:db.prepare('SELECT * FROM fees WHERE id=?').get(id)});
});
// Online checkout remains disabled until verified merchant credentials and provider callbacks are configured.
app.post('/api/payments/online',auth,validateBody,(req,res)=>{
 const provider=String(req.body.provider||'');
 if(!['bkash','nagad'].includes(provider))return fail(res,400,'Unsupported payment provider');
 return res.status(503).json({error:'Online payment gateway is not configured yet. Please use the school office payment option for now.'});
});
// Inventory management for school supplies and stock.
app.get('/api/inventory',auth,allow('admin','accountant'),(req,res)=>{
 const q=String(req.query.q||'').trim().slice(0,100);
 const items=q
  ?db.prepare("SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE item_name LIKE ? OR category LIKE ? ORDER BY item_name LIMIT 500").all('%'+q+'%','%'+q+'%')
  :db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items ORDER BY item_name LIMIT 500').all();
 res.json({items});
});
app.post('/api/inventory',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,itemName=String(b.item_name||'').trim(),category=String(b.category||'').trim(),unit=String(b.unit||'piece').trim(),notes=String(b.notes||'').trim(),quantity=Number(b.quantity??0);
 if(!itemName||itemName.length>200||category.length>100||unit.length>40||notes.length>2000)return fail(res,400,'ইনভেন্টরির তথ্য সঠিকভাবে দিন');
 if(!Number.isFinite(quantity)||quantity<0||quantity>1000000000)return fail(res,400,'পরিমাণ শূন্য বা তার বেশি হতে হবে');
 const x=db.prepare('INSERT INTO inventory_items(item_name,category,quantity,unit,notes,updated_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)').run(itemName,category||null,quantity,unit||'piece',notes||null);
 res.status(201).json({item:db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE id=?').get(x.lastInsertRowid)});
});
app.patch('/api/inventory/:id',auth,allow('admin','accountant'),validateBody,(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'সঠিক item ID দিন');
 const existing=db.prepare('SELECT * FROM inventory_items WHERE id=?').get(id);if(!existing)return fail(res,404,'ইনভেন্টরি আইটেম পাওয়া যায়নি');
 const b=req.body,quantity=b.quantity===undefined?existing.quantity:Number(b.quantity);
 if(!Number.isFinite(quantity)||quantity<0||quantity>1000000000)return fail(res,400,'পরিমাণ শূন্য বা তার বেশি হতে হবে');
 const notes=b.notes===undefined?existing.notes:String(b.notes).trim();
 if(notes&&notes.length>2000)return fail(res,400,'নোট ২০০০ অক্ষরের মধ্যে রাখুন');
 const itemName=b.item_name===undefined?existing.item_name:String(b.item_name).trim();
 const category=b.category===undefined?existing.category:String(b.category).trim();
 const unit=b.unit===undefined?existing.unit:String(b.unit).trim();
 if(!itemName||itemName.length>200||(category||'').length>100||(unit||'').length>40)return fail(res,400,'ইনভেন্টরির তথ্য সঠিকভাবে দিন');
 db.prepare('UPDATE inventory_items SET item_name=?,category=?,quantity=?,unit=?,notes=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(itemName,category||null,quantity,unit||'piece',notes||null,id);
 res.json({item:db.prepare('SELECT id,item_name,category,quantity,unit,notes,updated_at FROM inventory_items WHERE id=?').get(id)});
});
// Library management: catalogue, loans, and safe one-time returns.
app.get('/api/library/books',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
 const q=String(req.query.q||'').trim().slice(0,100);
 const clauses=['school_id IS NOT NULL'],args=[];
 if(req.user.role==='student'){
  const st=db.prepare("SELECT school_id FROM students WHERE user_id=? AND status='active'").get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  clauses.push('school_id=?');args.push(st.school_id);
 }else if(req.user.role==='guardian'){
  const schools=db.prepare("SELECT DISTINCT school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL").all(req.user.id).map(x=>x.school_id);
  if(!schools.length)return res.json({books:[]});
  clauses.push('school_id IN ('+schools.map(()=>'?').join(',')+')');args.push(...schools);
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id);
  if(!schoolId)return res.json({books:[]});
  clauses.push('school_id=?');args.push(schoolId);
 }else if(req.user.role==='school_admin'||(req.user.role==='admin'&&req.user.school_id)){
  clauses.push('school_id=?');args.push(req.user.school_id);
 }
 if(q){clauses.push('(title LIKE ? OR author LIKE ? OR isbn LIKE ?)');args.push('%'+q+'%','%'+q+'%','%'+q+'%');}
 const rows=db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE '+clauses.join(' AND ')+' ORDER BY title LIMIT 300').all(...args);
 res.json({books:rows});
});
app.post('/api/library/books',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,title=String(b.title||'').trim(),author=String(b.author||'').trim(),isbn=String(b.isbn||'').trim(),category=String(b.category||'').trim(),copies=Number(b.copies_total??1);
 if(!title||title.length>200||author.length>160||isbn.length>40||category.length>100)return fail(res,400,'বইয়ের তথ্য সঠিকভাবে দিন');
 if(!Number.isInteger(copies)||copies<1||copies>10000)return fail(res,400,'বইয়ের কপি ১ থেকে ১০,০০০ এর মধ্যে হতে হবে');
 const schoolId=req.user.school_id||null;
 try{
  const x=db.prepare('INSERT INTO library_books(school_id,isbn,title,author,category,copies_total,copies_available) VALUES(?,?,?,?,?,?,?)').run(schoolId,isbn||null,title,author||null,category||null,copies,copies);
  res.status(201).json({book:db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE id=?').get(x.lastInsertRowid)});
 }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই ISBN দিয়ে বই আগে থেকেই আছে');throw e;}
});
app.get('/api/library/loans',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
 let sql='SELECT l.id,l.school_id,l.book_id,l.student_id,l.issued_on,l.due_on,l.returned_on,b.title book_title,s.name student_name,s.class_name,s.roll FROM library_loans l JOIN library_books b ON b.id=l.book_id AND b.school_id=l.school_id JOIN students s ON s.id=l.student_id AND s.school_id=l.school_id WHERE l.school_id IS NOT NULL',args=[];
 if(req.user.role==='student'){
  const st=db.prepare("SELECT id,school_id FROM students WHERE user_id=? AND status='active'").get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  if(!st.school_id)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
  sql+=' AND l.student_id=? AND l.school_id=?';args.push(st.id,st.school_id);
 }else if(req.user.role==='guardian'){
  const linked=db.prepare("SELECT id,school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL").all(req.user.id);
  if(!linked.length)return res.json({loans:[]});
  sql+=' AND ('+linked.map(()=>'(l.student_id=? AND l.school_id=?)').join(' OR ')+')';
  linked.forEach(x=>args.push(x.id,x.school_id));
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id),classes=teacherClassNames(req.user.id);
  if(!schoolId||!classes.length)return res.json({loans:[]});
  sql+=' AND l.school_id=? AND s.class_name IN ('+classes.map(()=>'?').join(',')+')';args.push(schoolId,...classes);
 }else if(req.user.role==='school_admin'||(req.user.role==='admin'&&req.user.school_id)){
  sql+=' AND l.school_id=?';args.push(req.user.school_id);
 }
 res.json({loans:db.prepare(sql+' ORDER BY l.issued_on DESC,l.id DESC LIMIT 500').all(...args)});
});
app.post('/api/library/loans',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const bookId=parseId(req.body.book_id),studentId=parseId(req.body.student_id),issuedOn=String(req.body.issued_on||new Date().toISOString().slice(0,10)),dueOn=String(req.body.due_on||'');
 if(!bookId||!studentId||!/^\\d{4}-\\d{2}-\\d{2}$/.test(issuedOn)||!/^\\d{4}-\\d{2}-\\d{2}$/.test(dueOn)||dueOn<issuedOn)return fail(res,400,'বই, শিক্ষার্থী ও সঠিক ইস্যু/ফেরতের তারিখ দিন');
 const student=db.prepare("SELECT id,class_name,school_id FROM students WHERE id=? AND status='active'").get(studentId);
 if(!student)return fail(res,404,'সক্রিয় শিক্ষার্থী পাওয়া যায়নি');
 let schoolId=student.school_id;
 if(!schoolId)return fail(res,403,'শিক্ষার্থীর স্কুল প্রোফাইল যুক্ত করা হয়নি');
 if(req.user.role==='teacher'){
  const teacherSchool=teacherSchoolId(req.user.id);
  if(!teacherSchool||teacherSchool!==schoolId||!teacherCanAccessClass(req.user.id,student.class_name))return fail(res,403,'শুধু নিজের স্কুলের দায়িত্বপ্রাপ্ত ক্লাসের শিক্ষার্থীকে বই দেওয়া যাবে');
 }else if(req.user.role==='admin'&&req.user.school_id&&req.user.school_id!==schoolId)return fail(res,403,'অন্য স্কুলের শিক্ষার্থীকে বই দেওয়া যাবে না');
 const issue=db.transaction(()=>{
  const book=db.prepare('SELECT id,copies_available FROM library_books WHERE id=? AND school_id=?').get(bookId,schoolId);
  if(!book)throw new Error('এই স্কুলের বই পাওয়া যায়নি');
  if(book.copies_available<1)throw new Error('এই বইয়ের কোনো কপি বর্তমানে উপলব্ধ নেই');
  const active=db.prepare('SELECT id FROM library_loans WHERE book_id=? AND student_id=? AND school_id=? AND returned_on IS NULL').get(bookId,studentId,schoolId);
  if(active)throw new Error('এই শিক্ষার্থীর কাছে বইটির একটি কপি আগে থেকেই ইস্যু করা আছে');
  db.prepare('UPDATE library_books SET copies_available=copies_available-1 WHERE id=? AND school_id=? AND copies_available>0').run(bookId,schoolId);
  const x=db.prepare('INSERT INTO library_loans(school_id,book_id,student_id,issued_on,due_on,issued_by) VALUES(?,?,?,?,?,?)').run(schoolId,bookId,studentId,issuedOn,dueOn,req.user.id);
  return db.prepare('SELECT * FROM library_loans WHERE id=? AND school_id=?').get(x.lastInsertRowid,schoolId);
 });
 try{res.status(201).json({loan:issue()});}catch(e){return fail(res,400,e.message);}
});
app.post('/api/library/loans/:id/return',auth,allow('admin','teacher'),(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'সঠিক loan ID দিন');
 const ret=db.transaction(()=>{
  const loan=db.prepare('SELECT l.*,s.class_name,s.school_id student_school FROM library_loans l JOIN students s ON s.id=l.student_id AND s.school_id=l.school_id WHERE l.id=? AND l.school_id IS NOT NULL').get(id);
  if(!loan)throw new Error('বই ইস্যুর রেকর্ড পাওয়া যায়নি');
  if(loan.returned_on)return {alreadyReturned:true};
  if(req.user.role==='teacher'){
   const schoolId=teacherSchoolId(req.user.id);
   if(!schoolId||loan.school_id!==schoolId||!teacherCanAccessClass(req.user.id,loan.class_name))throw new Error('এই বই ফেরত নেওয়ার অনুমতি নেই');
  }else if(req.user.role==='admin'&&req.user.school_id&&loan.school_id!==req.user.school_id)throw new Error('অন্য স্কুলের বই ফেরত নেওয়ার অনুমতি নেই');
  const today=new Date().toISOString().slice(0,10);
  db.prepare('UPDATE library_loans SET returned_on=? WHERE id=? AND school_id=? AND returned_on IS NULL').run(today,id,loan.school_id);
  db.prepare('UPDATE library_books SET copies_available=MIN(copies_total,copies_available+1) WHERE id=? AND school_id=?').run(loan.book_id,loan.school_id);
  return {alreadyReturned:false};
 });
 try{const result=ret();res.json({ok:true,...result});}catch(e){return fail(res,e.message.includes('অনুমতি')?403:400,e.message);}
});
app.get('/api/notices',auth,(req,res)=>{
 let sql="SELECT id,school_id,title,body,audience,published,created_at FROM notices WHERE published=1 AND (audience='all' OR audience=?) AND school_id IS NOT NULL",args=[req.user.role];
 if(req.user.role==='school_admin'||(req.user.role==='admin'&&req.user.school_id)){sql+=' AND school_id=?';args.push(req.user.school_id);}
 else if(req.user.role==='student'||req.user.role==='guardian'){
  const linked=req.user.role==='student'
   ? db.prepare("SELECT school_id FROM students WHERE user_id=? AND status='active'").all(req.user.id)
   : db.prepare("SELECT DISTINCT school_id FROM students WHERE guardian_user_id=? AND status='active' AND school_id IS NOT NULL").all(req.user.id);
  const schools=[...new Set(linked.map(x=>x.school_id).filter(Boolean))];
  if(!schools.length)return res.json({notices:[]});
  sql+=' AND school_id IN ('+schools.map(()=>'?').join(',')+')';args.push(...schools);
 }else if(req.user.role==='teacher'){
  const schoolId=teacherSchoolId(req.user.id);if(!schoolId)return res.json({notices:[]});
  sql+=' AND school_id=?';args.push(schoolId);
 }
 res.json({notices:db.prepare(sql+' ORDER BY created_at DESC LIMIT 300').all(...args)});
});
app.post('/api/notices',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body,title=String(b.title||'').trim(),body=String(b.body||'').trim(),audience=String(b.audience||'all');
 if(!title||!body)return fail(res,400,'Notice title and body required');
 if(title.length>200||body.length>10000)return fail(res,400,'Notice title or body is too long');
 if(!['all','admin','teacher','student','guardian','accountant'].includes(audience))return fail(res,400,'Invalid notice audience');
 let schoolId=req.user.school_id||null;
 if(req.user.role==='teacher'){
  schoolId=teacherSchoolId(req.user.id);
  if(!schoolId)return fail(res,403,'শিক্ষক প্রোফাইলের স্কুল নির্ধারিত নেই');
 }
 const x=db.prepare('INSERT INTO notices(school_id,title,body,audience,published,created_by) VALUES(?,?,?,?,?,?)').run(schoolId,title,body,audience,b.published===false?0:1,req.user.id);
 res.status(201).json({notice:db.prepare('SELECT * FROM notices WHERE id=?').get(x.lastInsertRowid)});
});

function gradePoint(percent) {
  if (percent >= 80) return {letter:'A+',point:5.00};
  if (percent >= 70) return {letter:'A',point:4.00};
  if (percent >= 60) return {letter:'A-',point:3.50};
  if (percent >= 50) return {letter:'B',point:3.00};
  if (percent >= 40) return {letter:'C',point:2.00};
  if (percent >= 33) return {letter:'D',point:1.00};
  return {letter:'F',point:0.00};
}
app.get('/api/reports/marksheet',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
  const examId=parseId(req.query.exam_id), studentId=parseId(req.query.student_id);
  if(!examId||!studentId)return fail(res,400,'exam_id and student_id are required');
  if(req.user.role==='student') {
    const linked=db.prepare('SELECT id FROM students WHERE id=? AND user_id=?').get(studentId,req.user.id);
    if(!linked)return fail(res,403,'You may only view your own marksheet');
  }
  if(req.user.role==='guardian') {
    const linked=db.prepare('SELECT id FROM students WHERE id=? AND guardian_user_id=?').get(studentId,req.user.id);
    if(!linked)return fail(res,403,'You may only view your linked student marksheet');
  }
  const student=db.prepare('SELECT id,name,class_name,roll,student_code FROM students WHERE id=?').get(studentId);
  const exam=db.prepare('SELECT id,name,class_name,exam_date,academic_year FROM exams WHERE id=?').get(examId);
  if(!student||!exam)return fail(res,404,'Student or exam not found');
  if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,student.class_name))return fail(res,403,'এই শিক্ষার্থীর মার্কশিট দেখার অনুমতি নেই');
  if(student.class_name!==exam.class_name)return fail(res,400,'Exam and student must belong to the same class');
  const subjects=db.prepare('SELECT subject,marks,max_marks FROM results WHERE exam_id=? AND student_id=? ORDER BY subject').all(examId,studentId);
  if(!subjects.length)return res.json({student,exam,subjects:[],totalMarks:0,totalMaxMarks:0,percentage:0,gpa:0,grade:'N/A'});
  const enriched=subjects.map(s=>({...s,percentage:Number((s.marks/s.max_marks*100).toFixed(2)),...gradePoint(s.marks/s.max_marks*100)}));
  const totalMarks=subjects.reduce((n,s)=>n+s.marks,0),totalMaxMarks=subjects.reduce((n,s)=>n+s.max_marks,0);
  const percentage=Number((totalMarks/totalMaxMarks*100).toFixed(2));
  // Under the configured Bangladesh-style scale, any failed subject makes the overall GPA zero.
  const gpa=enriched.some(s=>s.point===0)?0:Number((enriched.reduce((n,s)=>n+s.point,0)/enriched.length).toFixed(2));
  res.json({student,exam,subjects:enriched,totalMarks,totalMaxMarks,percentage,gpa,grade:gpa===0&&enriched.some(s=>s.point===0)?'F':gradePoint(percentage).letter});
});
app.get('/api/reports/fees',auth,allow('admin','accountant'),(req,res)=>{
  const rows=db.prepare("SELECT status,COUNT(*) AS invoices,COALESCE(SUM(amount),0) AS billed,COALESCE(SUM(paid_amount),0) AS collected,COALESCE(SUM(amount-paid_amount),0) AS outstanding FROM fees GROUP BY status").all();
  const total=db.prepare('SELECT COUNT(*) AS invoices,COALESCE(SUM(amount),0) AS billed,COALESCE(SUM(paid_amount),0) AS collected,COALESCE(SUM(amount-paid_amount),0) AS outstanding FROM fees').get();
  res.json({total,byStatus:rows});
});

// Auditable receipt lookup and a payment ledger for the accounting workflow.
app.get('/api/fees/:id/receipt/:receiptNo',auth,allow('admin','accountant'),(req,res)=>{
  const id=parseId(req.params.id);
  const receiptNo=String(req.params.receiptNo||'').trim();
  if(!id||!receiptNo||receiptNo.length>80)return fail(res,400,'Valid fee id and receipt number required');
  const receipt=db.prepare(`SELECT p.id,p.receipt_no,p.amount,p.method,p.reference,p.created_at,
    f.id AS fee_id,f.description,f.fee_type,f.billing_period,f.amount AS fee_amount,
    s.id AS student_id,s.student_code,s.name AS student_name,s.class_name,s.roll,
    u.name AS received_by_name
    FROM fee_payments p JOIN fees f ON f.id=p.fee_id
    JOIN students s ON s.id=f.student_id LEFT JOIN users u ON u.id=p.received_by
    WHERE p.fee_id=? AND p.receipt_no=?`).get(id,receiptNo);
  if(!receipt)return fail(res,404,'Receipt not found');
  res.json({receipt});
});
app.get('/api/reports/fee-ledger',auth,allow('admin','accountant'),(req,res)=>{
  const from=String(req.query.from||'').trim(),to=String(req.query.to||'').trim(),studentId=req.query.student_id?parseId(req.query.student_id):null;
  const validDate=value=>!value||/^\d{4}-\d{2}-\d{2}$/.test(value);
  if(!validDate(from)||!validDate(to)|| (req.query.student_id&&!studentId))return fail(res,400,'Use valid from/to dates (YYYY-MM-DD) and student_id');
  if(from&&to&&from>to)return fail(res,400,'from must not be later than to');
  const where=[],args=[];
  if(from){where.push('date(p.created_at)>=date(?)');args.push(from);}
  if(to){where.push('date(p.created_at)<=date(?)');args.push(to);}
  if(studentId){where.push('s.id=?');args.push(studentId);}
  const clause=where.length?' WHERE '+where.join(' AND '):'';
  const payments=db.prepare(`SELECT p.id,p.receipt_no,p.amount,p.method,p.reference,p.created_at,
    f.id AS fee_id,f.description,f.fee_type,f.billing_period,
    s.id AS student_id,s.student_code,s.name AS student_name,s.class_name,s.roll,
    u.name AS received_by_name
    FROM fee_payments p JOIN fees f ON f.id=p.fee_id
    JOIN students s ON s.id=f.student_id LEFT JOIN users u ON u.id=p.received_by${clause}
    ORDER BY p.created_at DESC,p.id DESC LIMIT 2000`).all(...args);
  const total=db.prepare(`SELECT COUNT(*) AS payment_count,COALESCE(SUM(p.amount),0) AS collected
    FROM fee_payments p JOIN fees f ON f.id=p.fee_id JOIN students s ON s.id=f.student_id${clause}`).get(...args);
  const byMethod=db.prepare(`SELECT p.method,COUNT(*) AS payment_count,COALESCE(SUM(p.amount),0) AS collected
    FROM fee_payments p JOIN fees f ON f.id=p.fee_id JOIN students s ON s.id=f.student_id${clause}
    GROUP BY p.method ORDER BY p.method`).all(...args);
  res.json({filters:{from:from||null,to:to||null,studentId},total,byMethod,payments});
});

// Serve the frontend from the same origin as the API so login works without CORS setup.
const publicRoot = path.resolve(__dirname, '..');
app.get('/', (req,res) => res.sendFile(path.join(publicRoot, 'home.html')));
app.get('/index.html', (req,res) => res.sendFile(path.join(publicRoot, 'index.html')));
app.get('/school-admin.html', (req,res) => res.sendFile(path.join(publicRoot, 'school-admin.html')));
app.get('/login.html', (req,res) => res.sendFile(path.join(publicRoot, 'login.html')));
app.get(['/platform-control','/platform-control/'], (req,res) => res.sendFile(path.join(publicRoot, 'platform-admin.html')));
app.get('/platform-admin.html', (req,res) => res.sendFile(path.join(publicRoot, 'platform-admin.html')));
app.use('/src', express.static(path.join(publicRoot, 'src'), { dotfiles: 'deny', index: false }));

app.use('/api',(req,res)=>fail(res,404,'API endpoint not found'));
app.use((err,req,res,next)=>{console.error(err);res.status(500).json({error:process.env.NODE_ENV==='production'?'Internal server error':err.message});});

function processSubscriptionAutomation(){
  const expiredTrials=db.prepare("SELECT id,name,trial_ends_at FROM schools WHERE status='trial' AND trial_ends_at<=CURRENT_TIMESTAMP").all();
  const expiringTrials=db.prepare("SELECT id,name,trial_ends_at FROM schools WHERE status='trial' AND trial_ends_at>CURRENT_TIMESTAMP AND trial_ends_at<=datetime('now','+7 days')").all();
  const expiredSubscriptions=db.prepare("SELECT id,name,subscription_ends_at FROM schools WHERE status='active' AND subscription_ends_at IS NOT NULL AND subscription_ends_at<=CURRENT_TIMESTAMP").all();
  const expiringSubscriptions=db.prepare("SELECT id,name,subscription_ends_at FROM schools WHERE status='active' AND subscription_ends_at>CURRENT_TIMESTAMP AND subscription_ends_at<=datetime('now','+7 days')").all();
  const overdue=db.prepare("SELECT id,school_id,invoice_no FROM platform_invoices WHERE status='pending' AND due_date IS NOT NULL AND due_date<CURRENT_DATE").all();
  db.transaction(()=>{
    for(const school of expiredTrials){
      db.prepare("UPDATE schools SET status='expired',updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='trial'").run(school.id);
      db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(school.id,'trial_expired','trial-expired:'+school.id+':'+school.trial_ends_at,'স্কুলের ফ্রি ট্রায়াল শেষ হয়েছে','আপনার স্কুলের ফ্রি ট্রায়াল শেষ হয়েছে। সাবস্ক্রিপশন নবায়নের জন্য পেমেন্ট জমা দিন।');
    }
    for(const school of expiringTrials)db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(school.id,'trial_expiring','trial-expiring:'+school.id+':'+school.trial_ends_at,'ফ্রি ট্রায়াল শেষ হওয়ার পথে','আপনার স্কুলের ফ্রি ট্রায়াল '+school.trial_ends_at+' তারিখে শেষ হবে।');
    for(const school of expiredSubscriptions){
      db.prepare("UPDATE schools SET status='expired',updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='active'").run(school.id);
      db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(school.id,'subscription_expired','subscription-expired:'+school.id+':'+school.subscription_ends_at,'সাবস্ক্রিপশন শেষ হয়েছে','আপনার স্কুলের সাবস্ক্রিপশনের মেয়াদ শেষ হয়েছে। নবায়নের জন্য নতুন ইনভয়েসের পেমেন্ট জমা দিন।');
    }
    for(const school of expiringSubscriptions)db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(school.id,'subscription_expiring','subscription-expiring:'+school.id+':'+school.subscription_ends_at,'সাবস্ক্রিপশন শেষ হওয়ার পথে','আপনার স্কুলের সাবস্ক্রিপশন '+school.subscription_ends_at+' তারিখে শেষ হবে।');
    for(const invoice of overdue){
      db.prepare("UPDATE platform_invoices SET status='overdue' WHERE id=? AND status='pending'").run(invoice.id);
      db.prepare("INSERT OR IGNORE INTO platform_notifications(school_id,kind,dedupe_key,title,message) VALUES(?,?,?,?,?)").run(invoice.school_id,'payment_overdue','payment-overdue:'+invoice.id,'সাবস্ক্রিপশন পেমেন্ট বকেয়া','ইনভয়েস '+invoice.invoice_no+'-এর পেমেন্ট বকেয়া রয়েছে।');
    }
  })();
  return {expiredTrials:expiredTrials.length,expiringTrials:expiringTrials.length,expiredSubscriptions:expiredSubscriptions.length,expiringSubscriptions:expiringSubscriptions.length,overdueInvoices:overdue.length};
}
function bootstrapAdmin(){
 const email=String(process.env.ADMIN_EMAIL||'').trim().toLowerCase(),password=String(process.env.ADMIN_PASSWORD||''),name=String(process.env.ADMIN_NAME||'School Administrator');
 if(!email||!password)return;
 if(password.length<12){console.warn('ADMIN_PASSWORD must be at least 12 characters; admin bootstrap skipped');return;}
 const existing=db.prepare('SELECT id FROM users WHERE email=?').get(email);
 if(!existing){db.prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)').run(name,email,bcrypt.hashSync(password,12),'admin');console.log('Initial admin account created for',email);}
}
bootstrapAdmin();
try { processSubscriptionAutomation(); } catch (e) { console.error('Initial subscription automation failed:',e.message); }
const subscriptionAutomationTimer=setInterval(()=>{try { processSubscriptionAutomation(); } catch (e) { console.error('Subscription automation failed:',e.message); }},60*60*1000);
if(typeof subscriptionAutomationTimer.unref==='function')subscriptionAutomationTimer.unref();
app.listen(PORT,()=>console.log('School Management API listening on port '+PORT));
