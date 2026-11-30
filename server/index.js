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
// Link student records to individual login accounts.
const studentColumns = db.prepare("PRAGMA table_info(students)").all().map(c => c.name);
if (!studentColumns.includes('user_id')) db.exec("ALTER TABLE students ADD COLUMN user_id INTEGER REFERENCES users(id)");
db.exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_students_user_id ON students(user_id) WHERE user_id IS NOT NULL");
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

// SaaS tenant/subscription foundation. Existing records stay in one legacy school.
// IMPORTANT: school onboarding remains disabled until every data route is tenant-scoped.
db.exec(`
  INSERT OR IGNORE INTO subscription_plans(code,name,price_monthly,price_yearly,trial_days,max_students,features_json,active)
  VALUES
    ('starter','Starter',0,0,14,300,'["students","attendance","fees","results"]',1),
    ('standard','Standard',0,0,14,1500,'["students","attendance","fees","results","library","inventory","reports"]',1),
    ('premium','Premium',0,0,14,NULL,'["all_modules","priority_support","advanced_reports"]',1);
  INSERT OR IGNORE INTO schools(slug,name,country,language,currency,timezone,status)
  VALUES('legacy-school', 'Legacy School', 'BD', 'bn', 'BDT', 'Asia/Dhaka', 'active');
`);
const legacySchool = db.prepare("SELECT id FROM schools WHERE slug='legacy-school'").get();
db.exec(`CREATE TABLE IF NOT EXISTS platform_settings (key TEXT PRIMARY KEY, value TEXT NOT NULL, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)`);
db.prepare("INSERT OR IGNORE INTO platform_settings(key,value,updated_at) SELECT key,value,updated_at FROM settings WHERE key IN ('siteName','siteTagline','siteLogoUrl','siteHeroImageUrl','siteContactEmail')").run();
const schoolSettingStorageKey = (schoolId, key) => Number(schoolId) === Number(legacySchool.id) ? key : String(schoolId) + ':' + key;

// Payment gateway configuration must be unique per school, not global per provider.
// Keep the old table for migration compatibility; runtime reads/writes use this tenant-safe table.
db.exec(`
  CREATE TABLE IF NOT EXISTS school_payment_gateway_settings (
    school_id INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE,
    provider TEXT NOT NULL CHECK(provider IN ('bkash','nagad')),
    merchant_id TEXT NOT NULL DEFAULT '',
    encrypted_credentials TEXT NOT NULL DEFAULT '',
    enabled INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (school_id, provider)
  );
  CREATE INDEX IF NOT EXISTS idx_school_payment_gateway_settings_school ON school_payment_gateway_settings(school_id);
`);
const tenantTables = [
  'users','settings','students','staff','attendance','homework','exams','results','fees',
  'notices','timetable','library_books','library_loans','inventory_items','audit_logs',
  'fee_payments','payment_gateway_settings'
];
for (const table of tenantTables) {
  const columns = db.prepare('PRAGMA table_info("' + table + '")').all().map(c => c.name);
  if (!columns.includes('school_id')) {
    db.exec('ALTER TABLE "' + table + '" ADD COLUMN school_id INTEGER REFERENCES schools(id)');
  }
  db.prepare('UPDATE "' + table + '" SET school_id=? WHERE school_id IS NULL').run(legacySchool.id);
  db.exec('CREATE INDEX IF NOT EXISTS "idx_' + table + '_school_id" ON "' + table + '"(school_id)');
  db.exec(`
    CREATE TRIGGER IF NOT EXISTS "trg_${table}_legacy_school"
    AFTER INSERT ON "${table}" WHEN NEW.school_id IS NULL
    BEGIN
      UPDATE "${table}" SET school_id=${Number(legacySchool.id)} WHERE rowid=NEW.rowid;
    END;
  `);
}

// Copy legacy gateway configuration only after the old table has received its school_id column.
db.exec(`
  INSERT OR IGNORE INTO school_payment_gateway_settings
    (school_id,provider,merchant_id,encrypted_credentials,enabled,updated_at)
    SELECT COALESCE(school_id,${Number(legacySchool.id)}),provider,merchant_id,encrypted_credentials,enabled,updated_at
    FROM payment_gateway_settings;
`);


app.use(helmet());
app.use(cors({ origin: process.env.CORS_ORIGIN ? process.env.CORS_ORIGIN.split(',').map(s => s.trim()) : true }));
// Branding images are stored as validated data URLs until a persistent object-storage adapter is configured.
app.use(express.json({ limit: '100kb', type: req => !['/api/settings','/api/platform-branding'].includes(req.path) }));
app.use('/api/auth', rateLimit({ windowMs: 15 * 60 * 1000, limit: 30, standardHeaders: true, legacyHeaders: false }));

const roles = ['admin','teacher','student','guardian','accountant'];
const safeUser = u => ({ id: u.id, name: u.name, email: u.email, role: u.role, schoolId: u.school_id });
const fail = (res, status, message) => res.status(status).json({ error: message });
function auth(req,res,next) {
  const header = req.headers.authorization || '';
  if (!header.startsWith('Bearer ')) return fail(res,401,'Login required');
  try {
    const payload = jwt.verify(header.slice(7), JWT_SECRET);
    const user = db.prepare('SELECT id,name,email,role,active,school_id FROM users WHERE id=?').get(payload.sub);
    if (!user || !user.active) return fail(res,401,'Account unavailable');
    // Fail closed for any non-legacy tenant until every data route has verified school_id scoping.
    // This prevents a provisioned second school from reaching legacy global queries by accident.
    if (Number(user.school_id) !== Number(legacySchool.id) && !req.path.startsWith('/api/super-admin/')) {
      return fail(res,503,'Multi-school access is temporarily disabled until tenant-isolation checks are complete');
    }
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

app.post('/api/auth/login', validateBody, (req,res) => {
  const email = String(req.body.email || '').trim().toLowerCase();
  const password = String(req.body.password || '');
  if (!email || !password) return fail(res,400,'Email and password required');
  const user = db.prepare('SELECT * FROM users WHERE email=? AND active=1').get(email);
  if (!user || !bcrypt.compareSync(password,user.password_hash)) return fail(res,401,'Invalid email or password');
  const token = jwt.sign({sub:user.id,role:user.role},JWT_SECRET,{expiresIn:'8h'});
  res.json({token,expiresIn:28800,user:safeUser(user)});
});
app.get('/api/auth/me',auth,(req,res)=>res.json({user:safeUser(req.user)}));
app.post('/api/users',auth,allow('admin'),validateBody,(req,res)=>{
  const name=String(req.body.name||'').trim(), email=String(req.body.email||'').trim().toLowerCase(), password=String(req.body.password||''), role=String(req.body.role||'');
  if(!name||!/^\S+@\S+\.\S+$/.test(email)||password.length<12||!roles.includes(role)) return fail(res,400,'Name, valid email, role and password of at least 12 characters required');
  try {
    const info=db.prepare('INSERT INTO users(name,email,password_hash,role,school_id) VALUES(?,?,?,?,?)').run(name,email,bcrypt.hashSync(password,12),role,req.user.school_id);
    res.status(201).json({user:safeUser(db.prepare('SELECT id,name,email,role FROM users WHERE id=?').get(info.lastInsertRowid))});
  } catch(e) { if(String(e.message).includes('UNIQUE')) return fail(res,409,'Email already exists'); throw e; }
});

const schoolSettingKeys = ['schoolName','logoUrl','schoolCoverUrl','country','language','address','phone','email','academicYear','currency','timezone','smsProvider'];
const platformBrandingKeys = ['siteName','siteTagline','siteLogoUrl','siteHeroImageUrl','siteContactEmail'];
const safeImageValue = value => {
  const text = String(value || '');
  if (text === '') return true;
  if (text.length > 2_100_000) return false;
  if (/^data:image\/(png|jpeg|webp|gif);base64,[A-Za-z0-9+/=]+$/i.test(text)) return true;
  return /^https:\/\/[^\s]+$/i.test(text);
};
app.get('/api/settings',auth,(req,res)=>{
  const rows=db.prepare('SELECT key,value FROM settings WHERE school_id=?').all(req.user.school_id);
  const all={}; for (const r of rows) { const prefix=String(req.user.school_id)+':'; const key=r.key.startsWith(prefix)?r.key.slice(prefix.length):r.key; all[key]=r.value; }
  res.json({settings:Object.fromEntries(schoolSettingKeys.filter(k=>all[k]!==undefined).map(k=>[k,all[k]]))});
});
app.put('/api/settings',auth,allow('admin'),express.json({limit:'10mb'}),validateBody,(req,res)=>{
  const save=db.prepare('INSERT INTO settings(key,value,updated_at,school_id) VALUES(?,?,CURRENT_TIMESTAMP,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP,school_id=excluded.school_id');
  for (const key of ['logoUrl','schoolCoverUrl']) {
    if (req.body[key] !== undefined && !safeImageValue(req.body[key])) return fail(res,400,'Invalid image format or image is too large');
  }
  const tx=db.transaction(()=>{ for(const key of schoolSettingKeys) if(req.body[key]!==undefined) save.run(schoolSettingStorageKey(req.user.school_id,key),String(req.body[key]).slice(0,2_100_000),req.user.school_id); }); tx();
  const rows=db.prepare('SELECT key,value FROM settings WHERE school_id=?').all(req.user.school_id);
  const all={}; for (const r of rows) { const prefix=String(req.user.school_id)+':'; const key=r.key.startsWith(prefix)?r.key.slice(prefix.length):r.key; all[key]=r.value; }
  res.json({ok:true,settings:Object.fromEntries(schoolSettingKeys.filter(k=>all[k]!==undefined).map(k=>[k,all[k]]))});
});
app.get('/api/public/branding',(req,res)=>{
  const rows=db.prepare('SELECT key,value FROM platform_settings WHERE key IN (?,?,?,?,?)').all(...platformBrandingKeys);
  const branding=Object.fromEntries(rows.map(r=>[r.key,r.value]));
  res.set('Cache-Control','no-store').json({branding});
});
app.put('/api/platform-branding',auth,allow('admin'),express.json({limit:'10mb'}),validateBody,(req,res)=>{
  const configuredOwner=String(process.env.PLATFORM_ADMIN_EMAIL || process.env.ADMIN_EMAIL || '').trim().toLowerCase();
  if (!configuredOwner || req.user.email.toLowerCase() !== configuredOwner) return fail(res,403,'শুধু প্ল্যাটফর্ম সুপার অ্যাডমিন এই সেটিংস পরিবর্তন করতে পারবেন');
  for (const key of ['siteLogoUrl','siteHeroImageUrl']) {
    if (req.body[key] !== undefined && !safeImageValue(req.body[key])) return fail(res,400,'Invalid image format or image is too large');
  }
  const save=db.prepare('INSERT INTO platform_settings(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP');
  const tx=db.transaction(()=>{ for(const key of platformBrandingKeys) if(req.body[key]!==undefined) save.run(key,String(req.body[key]).slice(0,2_100_000)); }); tx();
  const rows=db.prepare('SELECT key,value FROM platform_settings WHERE key IN (?,?,?,?,?)').all(...platformBrandingKeys);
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
app.get('/api/payment-gateways', auth, allow('admin'), (req,res) => {
  const rows = db.prepare('SELECT provider,merchant_id,encrypted_credentials,enabled,updated_at FROM school_payment_gateway_settings WHERE school_id=?').all(req.user.school_id);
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
app.put('/api/payment-gateways/:provider', auth, allow('admin'), validateBody, (req,res) => {
  const provider = String(req.params.provider || '').toLowerCase();
  if (!gatewayFields[provider]) return fail(res,400,'Unsupported payment provider');
  const merchantId = String(req.body.merchantId || '').trim().slice(0,120);
  const enabled = req.body.enabled === true ? 1 : 0;
  const supplied = req.body.credentials && typeof req.body.credentials === 'object' && !Array.isArray(req.body.credentials) ? req.body.credentials : {};
  const existing = db.prepare('SELECT encrypted_credentials FROM school_payment_gateway_settings WHERE school_id=? AND provider=?').get(req.user.school_id,provider);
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
  db.prepare(`INSERT INTO school_payment_gateway_settings(school_id,provider,merchant_id,encrypted_credentials,enabled,updated_at)
    VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)
    ON CONFLICT(school_id,provider) DO UPDATE SET merchant_id=excluded.merchant_id,encrypted_credentials=excluded.encrypted_credentials,enabled=excluded.enabled,updated_at=CURRENT_TIMESTAMP`)
    .run(req.user.school_id,provider,merchantId,encrypted,enabled);
  res.json({ok:true,message:'Payment gateway settings saved securely. Live checkout still requires provider API integration and callback verification.'});
});



// Student self-service panel API: every query is scoped to the authenticated student's linked record.
app.get('/api/student/me',auth,allow('student'),(req,res)=>{
 const student=db.prepare("SELECT id,student_code,name,class_name,roll,status FROM students WHERE user_id=? AND status='active'").get(req.user.id);
 if(!student)return fail(res,404,'No active student profile is linked to this login');
 const attendance=db.prepare('SELECT attendance_date,status,note FROM attendance WHERE student_id=? ORDER BY attendance_date DESC LIMIT 120').all(student.id);
 const fees=db.prepare('SELECT id,description,fee_type,billing_period,amount,paid_amount,due_date,status FROM fees WHERE student_id=? ORDER BY due_date DESC,id DESC LIMIT 200').all(student.id);
 const homework=db.prepare('SELECT id,subject,title,description,due_date FROM homework WHERE class_name=? ORDER BY due_date DESC LIMIT 100').all(student.class_name);
 const results=db.prepare('SELECT r.subject,r.marks,r.max_marks,e.name AS exam_name,e.exam_date FROM results r JOIN exams e ON e.id=r.exam_id WHERE r.student_id=? ORDER BY e.exam_date DESC,r.subject').all(student.id);
 const timetable=db.prepare('SELECT weekday,period,subject,starts_at,ends_at,room FROM timetable WHERE class_name=? ORDER BY CASE weekday WHEN "Saturday" THEN 1 WHEN "Sunday" THEN 2 WHEN "Monday" THEN 3 WHEN "Tuesday" THEN 4 WHEN "Wednesday" THEN 5 WHEN "Thursday" THEN 6 ELSE 7 END,period').all(student.class_name);
 res.json({student,attendance,fees,homework,results,timetable});
});

// Teacher self-service panel API, limited to classes associated with the teacher's staff record.
app.get('/api/teacher/me',auth,allow('teacher'),(req,res)=>{
 const staff=db.prepare('SELECT id,name,designation FROM staff WHERE user_id=? AND active=1').get(req.user.id);
 if(!staff)return fail(res,404,'No active teacher profile is linked to this login');
 const classes=db.prepare('SELECT DISTINCT class_name FROM timetable WHERE teacher_id=? ORDER BY class_name').all(staff.id).map(x=>x.class_name);
 res.json({teacher:staff,classes});
});
function teacherStaffId(userId){const row=db.prepare('SELECT id FROM staff WHERE user_id=? AND active=1').get(userId);return row?row.id:null;}
function teacherClassNames(userId){const staffId=teacherStaffId(userId);return staffId?db.prepare('SELECT DISTINCT class_name FROM timetable WHERE teacher_id=? ORDER BY class_name').all(staffId).map(r=>r.class_name):[];}
function teacherCanAccessClass(userId,className){return teacherClassNames(userId).includes(String(className||''));}
app.get('/api/teacher/class-students',auth,allow('teacher'),(req,res)=>{
 const className=String(req.query.class_name||'');if(!teacherCanAccessClass(req.user.id,className))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 const rows=db.prepare("SELECT id,name,class_name,roll,student_code FROM students WHERE class_name=? AND status='active' ORDER BY CAST(roll AS INTEGER),roll,name").all(className);
 res.json({students:rows});
});
app.get('/api/teacher/attendance',auth,allow('teacher'),(req,res)=>{
 const className=String(req.query.class_name||''),date=String(req.query.date||new Date().toISOString().slice(0,10));
 if(!teacherCanAccessClass(req.user.id,className))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 if(!/^\d{4}-\d{2}-\d{2}$/.test(date))return fail(res,400,'সঠিক তারিখ দিন');
 const rows=db.prepare('SELECT s.id,s.name,s.roll,a.status,a.note FROM students s LEFT JOIN attendance a ON a.student_id=s.id AND a.attendance_date=? WHERE s.class_name=? AND s.status=\'active\' ORDER BY CAST(s.roll AS INTEGER),s.roll,s.name').all(date,className);
 res.json({date,className,students:rows});
});
app.get('/api/teacher/timetable',auth,allow('teacher'),(req,res)=>{
 const staffId=teacherStaffId(req.user.id);if(!staffId)return fail(res,404,'শিক্ষক প্রোফাইল পাওয়া যায়নি');
 res.json({timetable:db.prepare('SELECT class_name,weekday,period,subject,starts_at,ends_at,room FROM timetable WHERE teacher_id=? ORDER BY class_name,weekday,period').all(staffId)});
});
app.post('/api/timetable',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,teacherId=parseId(b.teacher_id),period=Number(b.period);
 if(!teacherId||!String(b.class_name||'').trim()||!String(b.weekday||'').trim()||!Number.isInteger(period)||period<1||!String(b.subject||'').trim())return fail(res,400,'শিক্ষক, ক্লাস, দিন, পিরিয়ড ও বিষয় দিতে হবে');
 const staff=db.prepare('SELECT id FROM staff WHERE id=? AND active=1').get(teacherId);if(!staff)return fail(res,404,'সক্রিয় শিক্ষক পাওয়া যায়নি');
 try{db.prepare(`INSERT INTO timetable(class_name,weekday,period,subject,teacher_id,starts_at,ends_at,room) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(class_name,weekday,period) DO UPDATE SET subject=excluded.subject,teacher_id=excluded.teacher_id,starts_at=excluded.starts_at,ends_at=excluded.ends_at,room=excluded.room`).run(String(b.class_name).trim(),String(b.weekday),period,String(b.subject).trim(),teacherId,b.starts_at||null,b.ends_at||null,b.room||null);res.json({ok:true});}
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
      if(email){const u=db.prepare("INSERT INTO users(name,email,password_hash,role,school_id) VALUES(?,?,?,'student',?)").run(name,email,bcrypt.hashSync(password,12),req.user.school_id);userId=u.lastInsertRowid;}
      const x=db.prepare('INSERT INTO students(student_code,name,class_name,roll,guardian_name,guardian_phone,guardian_user_id,user_id,school_id) VALUES(?,?,?,?,?,?,?,?,?)').run(b.student_code||null,name,cls,roll,b.guardian_name||null,b.guardian_phone||null,b.guardian_user_id||null,userId,req.user.school_id);
      return db.prepare('SELECT id,student_code,name,class_name,roll,guardian_name,guardian_phone,status,user_id FROM students WHERE id=?').get(x.lastInsertRowid);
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
   if(email){const u=db.prepare("INSERT INTO users(name,email,password_hash,role,school_id) VALUES(?,?,?,'teacher',?)").run(name,email,bcrypt.hashSync(password,12),req.user.school_id);userId=u.lastInsertRowid;}
   const x=db.prepare('INSERT INTO staff(user_id,name,designation,phone,joined_on,school_id) VALUES(?,?,?,?,?,?)').run(userId,String(name),String(designation),b.phone||null,b.joined_on||null,req.user.school_id);
   return db.prepare('SELECT id,user_id,name,designation,phone,joined_on,active FROM staff WHERE id=?').get(x.lastInsertRowid);
  });
  res.status(201).json({staff:create()});
 }catch(e){if(String(e.message).includes('UNIQUE'))return fail(res,409,'Teacher email already exists');throw e;}
});

app.get('/api/attendance',auth,allow('admin','teacher','guardian','student'),(req,res)=>{
 const date=String(req.query.date||new Date().toISOString().slice(0,10));
 if(!/^\d{4}-\d{2}-\d{2}$/.test(date))return fail(res,400,'সঠিক তারিখ দিন');
 let sql='SELECT a.*,s.name student_name,s.class_name,s.roll FROM attendance a JOIN students s ON s.id=a.student_id WHERE attendance_date=?',args=[date];
 if(req.user.role==='student'){const st=db.prepare('SELECT id FROM students WHERE user_id=?').get(req.user.id);if(!st)return fail(res,404,'Student profile not linked');sql+=' AND s.id=?';args.push(st.id);}
 if(req.user.role==='guardian'){const ids=db.prepare('SELECT id FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.id);if(!ids.length)return res.json({date,attendance:[]});sql+=' AND s.id IN ('+ids.map(()=>'?').join(',')+')';args.push(...ids);}
 if(req.user.role==='teacher'){const classes=teacherClassNames(req.user.id);if(!classes.length)return res.json({date,attendance:[]});sql+=' AND s.class_name IN ('+classes.map(()=>'?').join(',')+')';args.push(...classes);}
 res.json({date,attendance:db.prepare(sql+' ORDER BY s.class_name,s.roll').all(...args)});
});
app.post('/api/attendance/bulk',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const {date,records}=req.body;if(!/^\d{4}-\d{2}-\d{2}$/.test(String(date))||!Array.isArray(records)||records.length>500)return fail(res,400,'Valid date and up to 500 records required');
 const save=db.prepare("INSERT INTO attendance(student_id,attendance_date,status,note,marked_by) VALUES(?,?,?,?,?) ON CONFLICT(student_id,attendance_date) DO UPDATE SET status=excluded.status,note=excluded.note,marked_by=excluded.marked_by");
 const tx=db.transaction(()=>records.forEach(r=>{if(!parseId(r.student_id)||!['present','absent','late','leave'].includes(r.status))throw new Error('Invalid attendance record');if(req.user.role==='teacher'){const student=db.prepare('SELECT class_name FROM students WHERE id=?').get(Number(r.student_id));if(!student||!teacherCanAccessClass(req.user.id,student.class_name))throw new Error('শুধু দায়িত্বপ্রাপ্ত ক্লাসের উপস্থিতি নেওয়া যাবে');}save.run(Number(r.student_id),date,r.status,r.note||null,req.user.id)}));
 try{tx();res.json({ok:true,saved:records.length});}catch(e){return fail(res,400,e.message);}
});
app.get('/api/homework',auth,(req,res)=>{
 let sql='SELECT * FROM homework',where=[],args=[];
 if(req.user.role==='student'){const st=db.prepare('SELECT class_name FROM students WHERE user_id=?').get(req.user.id);if(!st)return fail(res,404,'Student profile not linked');where.push('class_name=?');args.push(st.class_name);}
 if(req.user.role==='guardian'){const classes=[...new Set(db.prepare('SELECT class_name FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.class_name).filter(Boolean))];if(!classes.length)return res.json({homework:[]});where.push('class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(...classes);}
 if(req.user.role==='teacher'){const classes=teacherClassNames(req.user.id);if(!classes.length)return res.json({homework:[]});where.push('class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(...classes);}
 if(where.length)sql+=' WHERE '+where.join(' AND ');
 res.json({homework:db.prepare(sql+' ORDER BY due_date DESC LIMIT 300').all(...args)});
});
app.post('/api/homework',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body;if(!b.class_name||!b.subject||!b.title)return fail(res,400,'Class, subject and title required');
 if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,b.class_name))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 const x=db.prepare('INSERT INTO homework(class_name,subject,title,description,due_date,created_by) VALUES(?,?,?,?,?,?)').run(b.class_name,b.subject,b.title,b.description||null,b.due_date||null,req.user.id);
 res.status(201).json({homework:db.prepare('SELECT * FROM homework WHERE id=?').get(x.lastInsertRowid)});
});
app.get('/api/exams',auth,(req,res)=>{
 let sql='SELECT * FROM exams',where=[],args=[];
 if(req.user.role==='student'){const st=db.prepare('SELECT class_name FROM students WHERE user_id=?').get(req.user.id);if(!st)return fail(res,404,'Student profile not linked');where.push('class_name=?');args.push(st.class_name);}
 if(req.user.role==='guardian'){const classes=[...new Set(db.prepare('SELECT class_name FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.class_name).filter(Boolean))];if(!classes.length)return res.json({exams:[]});where.push('class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(...classes);}
 if(req.user.role==='teacher'){const classes=teacherClassNames(req.user.id);if(!classes.length)return res.json({exams:[]});where.push('class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(...classes);}
 if(where.length)sql+=' WHERE '+where.join(' AND ');
 res.json({exams:db.prepare(sql+' ORDER BY exam_date DESC LIMIT 300').all(...args)});
});
app.post('/api/exams',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body;if(!b.name||!b.class_name)return fail(res,400,'Exam name and class required');
 if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,b.class_name))return fail(res,403,'এই ক্লাসটি আপনার দায়িত্বে বরাদ্দ নেই');
 const x=db.prepare('INSERT INTO exams(name,class_name,exam_date,academic_year) VALUES(?,?,?,?)').run(b.name,b.class_name,b.exam_date||null,b.academic_year||null);
 res.status(201).json({exam:db.prepare('SELECT * FROM exams WHERE id=?').get(x.lastInsertRowid)});
});
app.post('/api/results',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body;if(!parseId(b.exam_id)||!parseId(b.student_id)||!String(b.subject||'').trim()||!Number.isFinite(Number(b.marks))||!Number.isFinite(Number(b.max_marks))||Number(b.max_marks)<=0||Number(b.marks)<0||Number(b.marks)>Number(b.max_marks))return fail(res,400,'Valid exam, student, subject and marks are required');
 const pair=db.prepare('SELECT e.class_name,s.class_name student_class FROM exams e JOIN students s ON s.id=? WHERE e.id=?').get(b.student_id,b.exam_id);
 if(!pair)return fail(res,404,'Exam or student not found');
 if(pair.class_name!==pair.student_class)return fail(res,400,'Exam and student must belong to the same class');
 if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,pair.class_name))return fail(res,403,'এই শিক্ষার্থীর ফলাফল সম্পাদনার অনুমতি নেই');
 db.prepare('INSERT INTO results(exam_id,student_id,subject,marks,max_marks) VALUES(?,?,?,?,?) ON CONFLICT(exam_id,student_id,subject) DO UPDATE SET marks=excluded.marks,max_marks=excluded.max_marks').run(b.exam_id,b.student_id,String(b.subject).trim(),b.marks,b.max_marks);
 res.json({ok:true});
});
app.get('/api/results',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
 let sql='SELECT r.*,e.name exam_name,e.class_name,s.name student_name,s.roll FROM results r JOIN exams e ON e.id=r.exam_id JOIN students s ON s.id=r.student_id',where=[],args=[];
 if(req.query.exam_id){where.push('r.exam_id=?');args.push(Number(req.query.exam_id));}
 if(req.user.role==='student'){const st=db.prepare('SELECT id FROM students WHERE user_id=?').get(req.user.id);if(!st)return fail(res,404,'Student profile not linked');where.push('r.student_id=?');args.push(st.id);}
 if(req.user.role==='guardian'){const ids=db.prepare('SELECT id FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.id);if(!ids.length)return res.json({results:[]});where.push('r.student_id IN ('+ids.map(()=>'?').join(',')+')');args.push(...ids);}
 if(req.user.role==='teacher'){const classes=teacherClassNames(req.user.id);if(!classes.length)return res.json({results:[]});where.push('e.class_name IN ('+classes.map(()=>'?').join(',')+')');args.push(...classes);}
 if(where.length)sql+=' WHERE '+where.join(' AND ');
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
 const books=q
  ?db.prepare("SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE title LIKE ? OR author LIKE ? OR isbn LIKE ? ORDER BY title LIMIT 300").all('%'+q+'%','%'+q+'%','%'+q+'%')
  :db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books ORDER BY title LIMIT 300').all();
 res.json({books});
});
app.post('/api/library/books',auth,allow('admin'),validateBody,(req,res)=>{
 const b=req.body,title=String(b.title||'').trim(),author=String(b.author||'').trim(),isbn=String(b.isbn||'').trim(),category=String(b.category||'').trim();
 const copies=Number(b.copies_total??1);
 if(!title||title.length>200||author.length>160||isbn.length>40||category.length>100)return fail(res,400,'বইয়ের তথ্য সঠিকভাবে দিন');
 if(!Number.isInteger(copies)||copies<1||copies>10000)return fail(res,400,'বইয়ের কপি ১ থেকে ১০,০০০ এর মধ্যে হতে হবে');
 try {
  const x=db.prepare('INSERT INTO library_books(isbn,title,author,category,copies_total,copies_available) VALUES(?,?,?,?,?,?)').run(isbn||null,title,author||null,category||null,copies,copies);
  res.status(201).json({book:db.prepare('SELECT id,isbn,title,author,category,copies_total,copies_available FROM library_books WHERE id=?').get(x.lastInsertRowid)});
 } catch(e) { if(String(e.message).includes('UNIQUE'))return fail(res,409,'এই ISBN দিয়ে বই আগে থেকেই আছে'); throw e; }
});
app.get('/api/library/loans',auth,allow('admin','teacher','student','guardian'),(req,res)=>{
 let sql="SELECT l.id,l.book_id,l.student_id,l.issued_on,l.due_on,l.returned_on,b.title book_title,s.name student_name,s.class_name,s.roll FROM library_loans l JOIN library_books b ON b.id=l.book_id JOIN students s ON s.id=l.student_id WHERE 1=1",args=[];
 if(req.user.role==='student'){
  const st=db.prepare('SELECT id FROM students WHERE user_id=?').get(req.user.id);
  if(!st)return fail(res,404,'Student profile not linked');
  sql+=' AND l.student_id=?';args.push(st.id);
 } else if(req.user.role==='guardian'){
  const ids=db.prepare('SELECT id FROM students WHERE guardian_user_id=?').all(req.user.id).map(x=>x.id);
  if(!ids.length)return res.json({loans:[]});
  sql+=' AND l.student_id IN ('+ids.map(()=>'?').join(',')+')';args.push(...ids);
 } else if(req.user.role==='teacher'){
  const classes=teacherClassNames(req.user.id);
  if(!classes.length)return res.json({loans:[]});
  sql+=' AND s.class_name IN ('+classes.map(()=>'?').join(',')+')';args.push(...classes);
 }
 res.json({loans:db.prepare(sql+' ORDER BY l.created_at DESC LIMIT 500').all(...args)});
});
app.post('/api/library/loans',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const bookId=parseId(req.body.book_id),studentId=parseId(req.body.student_id),issuedOn=String(req.body.issued_on||new Date().toISOString().slice(0,10)),dueOn=String(req.body.due_on||'');
 if(!bookId||!studentId||!/^\d{4}-\d{2}-\d{2}$/.test(issuedOn)||!/^\d{4}-\d{2}-\d{2}$/.test(dueOn)||dueOn<issuedOn)return fail(res,400,'বই, শিক্ষার্থী ও সঠিক ইস্যু/ফেরতের তারিখ দিন');
 const student=db.prepare('SELECT id,class_name FROM students WHERE id=? AND active=1').get(studentId);
 if(!student)return fail(res,404,'সক্রিয় শিক্ষার্থী পাওয়া যায়নি');
 if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,student.class_name))return fail(res,403,'শুধু দায়িত্বপ্রাপ্ত ক্লাসের শিক্ষার্থীকে বই দেওয়া যাবে');
 const issue=db.transaction(()=>{
  const book=db.prepare('SELECT id,copies_available FROM library_books WHERE id=?').get(bookId);
  if(!book)throw new Error('বই পাওয়া যায়নি');
  if(book.copies_available<1)throw new Error('এই বইয়ের কোনো কপি বর্তমানে উপলব্ধ নেই');
  const active=db.prepare('SELECT id FROM library_loans WHERE book_id=? AND student_id=? AND returned_on IS NULL').get(bookId,studentId);
  if(active)throw new Error('এই শিক্ষার্থীর কাছে বইটির একটি কপি আগে থেকেই ইস্যু করা আছে');
  db.prepare('UPDATE library_books SET copies_available=copies_available-1 WHERE id=? AND copies_available>0').run(bookId);
  const x=db.prepare('INSERT INTO library_loans(book_id,student_id,issued_on,due_on,issued_by) VALUES(?,?,?,?,?)').run(bookId,studentId,issuedOn,dueOn,req.user.id);
  return db.prepare('SELECT * FROM library_loans WHERE id=?').get(x.lastInsertRowid);
 });
 try {res.status(201).json({loan:issue()});}catch(e){return fail(res,400,e.message);}
});
app.post('/api/library/loans/:id/return',auth,allow('admin','teacher'),(req,res)=>{
 const id=parseId(req.params.id);if(!id)return fail(res,400,'সঠিক loan ID দিন');
 const ret=db.transaction(()=>{
  const loan=db.prepare('SELECT l.*,s.class_name FROM library_loans l JOIN students s ON s.id=l.student_id WHERE l.id=?').get(id);
  if(!loan)throw new Error('বই ইস্যুর রেকর্ড পাওয়া যায়নি');
  if(loan.returned_on)return {alreadyReturned:true};
  if(req.user.role==='teacher'&&!teacherCanAccessClass(req.user.id,loan.class_name))throw new Error('এই বই ফেরত নেওয়ার অনুমতি নেই');
  const today=new Date().toISOString().slice(0,10);
  db.prepare('UPDATE library_loans SET returned_on=? WHERE id=? AND returned_on IS NULL').run(today,id);
  db.prepare('UPDATE library_books SET copies_available=MIN(copies_total,copies_available+1) WHERE id=?').run(loan.book_id);
  return {alreadyReturned:false};
 });
 try {const result=ret();res.json({ok:true,...result});}catch(e){return fail(res,e.message.includes('অনুমতি')?403:400,e.message);}
});
app.get('/api/notices',auth,(req,res)=>{
 const notices=db.prepare("SELECT id,title,body,audience,published,created_at FROM notices WHERE published=1 AND (audience='all' OR audience=?) ORDER BY created_at DESC LIMIT 300").all(req.user.role);
 res.json({notices});
});
app.post('/api/notices',auth,allow('admin','teacher'),validateBody,(req,res)=>{
 const b=req.body,title=String(b.title||'').trim(),body=String(b.body||'').trim(),audience=String(b.audience||'all');
 if(!title||!body)return fail(res,400,'Notice title and body required');
 if(title.length>200||body.length>10000)return fail(res,400,'Notice title or body is too long');
 if(!['all','admin','teacher','student','guardian','accountant'].includes(audience))return fail(res,400,'Invalid notice audience');
 const x=db.prepare('INSERT INTO notices(title,body,audience,published,created_by) VALUES(?,?,?,?,?)').run(title,body,audience,b.published===false?0:1,req.user.id);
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


// Platform owner-only SaaS overview. No public multi-school registration is exposed yet.
function requirePlatformOwner(req,res,next) {
  const ownerEmail=String(process.env.PLATFORM_ADMIN_EMAIL || process.env.ADMIN_EMAIL || '').trim().toLowerCase();
  if (!ownerEmail || String(req.user.email || '').toLowerCase() !== ownerEmail) return fail(res,403,'Platform owner access required');
  next();
}
app.get('/api/super-admin/overview',auth,allow('admin'),requirePlatformOwner,(req,res)=>{
  const schools=db.prepare("SELECT id,slug,name,country,language,currency,timezone,status,created_at FROM schools ORDER BY id").all();
  const plans=db.prepare("SELECT id,code,name,price_monthly,price_yearly,trial_days,max_students,features_json,active FROM subscription_plans ORDER BY price_monthly,id").all()
    .map(p=>({...p,features:JSON.parse(p.features_json || '[]')})).map(({features_json,...p})=>p);
  const subscriptions=db.prepare(`SELECT s.id,s.school_id,sc.name AS school_name,s.plan_id,p.code AS plan_code,p.name AS plan_name,s.status,s.trial_ends_at,s.current_period_start,s.current_period_end,s.created_at
    FROM subscriptions s JOIN schools sc ON sc.id=s.school_id JOIN subscription_plans p ON p.id=s.plan_id
    ORDER BY s.created_at DESC LIMIT 500`).all();
  res.set('Cache-Control','no-store').json({ok:true,registrationEnabled:false,schools,plans,subscriptions,counts:{
    schools:schools.length,pending:schools.filter(s=>s.status==='pending').length,active:schools.filter(s=>s.status==='active').length,
    suspended:schools.filter(s=>s.status==='suspended').length,subscriptions:subscriptions.length
  }});
});
app.patch('/api/super-admin/plans/:code',auth,allow('admin'),requirePlatformOwner,validateBody,(req,res)=>{
  const code=String(req.params.code||'').trim().toLowerCase();
  const priceMonthly=Number(req.body.priceMonthly),priceYearly=Number(req.body.priceYearly),trialDays=Number(req.body.trialDays),maxStudents=req.body.maxStudents===null?null:Number(req.body.maxStudents);
  if(!/^[a-z0-9-]{2,40}$/.test(code)||!Number.isFinite(priceMonthly)||priceMonthly<0||!Number.isFinite(priceYearly)||priceYearly<0||!Number.isInteger(trialDays)||trialDays<0||trialDays>90||(maxStudents!==null&&(!Number.isInteger(maxStudents)||maxStudents<1)))return fail(res,400,'Valid plan prices, trial days (0–90), and student limit are required');
  const plan=db.prepare('SELECT id FROM subscription_plans WHERE code=?').get(code);
  if(!plan)return fail(res,404,'Subscription plan not found');
  db.prepare('UPDATE subscription_plans SET price_monthly=?,price_yearly=?,trial_days=?,max_students=?,active=?,created_at=created_at WHERE code=?')
    .run(priceMonthly,priceYearly,trialDays,maxStudents,req.body.active===false?0:1,code);
  res.json({ok:true,plan:db.prepare('SELECT id,code,name,price_monthly,price_yearly,trial_days,max_students,features_json,active FROM subscription_plans WHERE code=?').get(code)});
});

// Serve the frontend from the same origin as the API so login works without CORS setup.
const publicRoot = path.resolve(__dirname, '..');
app.get('/', (req,res) => res.sendFile(path.join(publicRoot, 'index.html')));
app.get('/index.html', (req,res) => res.sendFile(path.join(publicRoot, 'index.html')));
app.get('/login.html', (req,res) => res.sendFile(path.join(publicRoot, 'login.html')));
app.use('/src', express.static(path.join(publicRoot, 'src'), { dotfiles: 'deny', index: false }));

app.use('/api',(req,res)=>fail(res,404,'API endpoint not found'));
app.use((err,req,res,next)=>{console.error(err);res.status(500).json({error:process.env.NODE_ENV==='production'?'Internal server error':err.message});});

function bootstrapAdmin(){
 const email=String(process.env.ADMIN_EMAIL||'').trim().toLowerCase(),password=String(process.env.ADMIN_PASSWORD||''),name=String(process.env.ADMIN_NAME||'School Administrator');
 if(!email||!password)return;
 if(password.length<12){console.warn('ADMIN_PASSWORD must be at least 12 characters; admin bootstrap skipped');return;}
 const existing=db.prepare('SELECT id FROM users WHERE email=?').get(email);
 if(!existing){db.prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?)').run(name,email,bcrypt.hashSync(password,12),'admin');console.log('Initial admin account created for',email);}
}
bootstrapAdmin();
app.listen(PORT,()=>console.log('School Management API listening on port '+PORT));
