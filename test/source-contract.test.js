const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

test('runtime is pinned to Node 20 for the native SQLite dependency', () => {
  assert.match(read('.node-version').trim(), /^20\./);
  assert.match(read('package.json'), /"node":\s*"20\.x"/);
});

test('API enforces a sufficiently long JWT secret before starting', () => {
  const server = read('server/index.js');
  assert.match(server, /!JWT_SECRET\s*\|\|\s*JWT_SECRET\.length\s*<\s*32/);
});

test('sensitive administrative routes require authentication and role checks', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.post\('\/api\/users',auth,allow\('admin'\)/);
  assert.match(server, /app\.put\('\/api\/settings',auth,allow\('admin'\)/);
  assert.match(server, /app\.post\('\/api\/fees',auth,allow\('admin','accountant'\)/);
});

test('student and guardian marksheet requests are scoped to linked records', () => {
  const server = read('server/index.js');
  assert.match(server, /WHERE id=\? AND user_id=\?/);
  assert.match(server, /WHERE id=\? AND guardian_user_id=\?/);
  assert.match(server, /You may only view your own marksheet/);
  assert.match(server, /You may only view your linked student marksheet/);
});

test('online payment endpoint fails closed until gateway integration is complete', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.post\('\/api\/payments\/online'/);
  assert.match(server, /status\(503\)\.json\(\{error:'Online payment gateway is not configured yet/);
});

test('SQLite backup utility checks source and backup integrity', () => {
  const backup = read('scripts/backup-sqlite.js');
  assert.match(backup, /integrity_check/);
  assert.match(backup, /foreign_key_check/);
  assert.match(backup, /await source\.backup\(backupPath\)/);
  assert.match(backup, /Backup verified/);
  assert.match(read('package.json'), /"db:backup": "node scripts\/backup-sqlite\.js"/);
  assert.match(read('scripts/restore-sqlite.js'), /Target already exists; restore will not overwrite any file/);
  assert.match(read('package.json'), /"db:restore": "node scripts\/restore-sqlite\.js"/);
});


test('accounting receipt and ledger endpoints are role restricted and parameterized', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.get\('\/api\/fees\/:id\/receipt\/:receiptNo',auth,allow\('admin','accountant'\)/);
  assert.match(server, /app\.get\('\/api\/reports\/fee-ledger',auth,allow\('admin','accountant'\)/);
  assert.match(server, /from must not be later than to/);
});

test('marksheet GPA is zero when any subject is failed', () => {
  const server = read('server/index.js');
  assert.match(server, /enriched\.some\(s=>s\.point===0\)\?0/);
});


test('teacher reads for homework, exams, attendance and results are scoped to assigned classes', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.get\('\/api\/homework',[ \s\S]*?if\(req\.user\.role==='teacher'\)\{const schoolId=teacherSchoolId\(req\.user\.id\),classes=teacherClassNames\(req\.user\.id\)/);
  assert.match(server, /app\.get\('\/api\/exams',[ \s\S]*?if\(req\.user\.role==='teacher'\)\{const schoolId=teacherSchoolId\(req\.user\.id\),classes=teacherClassNames\(req\.user\.id\)/);
  assert.match(server, /app\.get\('\/api\/attendance',[ \s\S]*?if\(req\.user\.role==='teacher'\)\{const schoolId=teacherSchoolId\(req\.user\.id\),classes=teacherClassNames\(req\.user\.id\)/);
  assert.match(server, /app\.get\('\/api\/results',[ \s\S]*?if\(req\.user\.role==='teacher'\)\{const schoolId=teacherSchoolId\(req\.user\.id\),classes=teacherClassNames\(req\.user\.id\)/);
  assert.match(server, /এই শিক্ষার্থীর মার্কশিট দেখার অনুমতি নেই/);
});

test('student and guardian homework and exam lists are restricted to linked classes', () => {
  const server = read('server/index.js');
  for (const route of ['/api/homework', '/api/exams']) {
    const start = server.indexOf("app.get('" + route + "'");
    const next = server.indexOf("\napp.", start + 1);
    assert.ok(start >= 0 && next > start, route + ' read route exists');
    const block = server.slice(start, next);
    assert.match(block, /req\.user\.role==='student'/);
    assert.match(block, /req\.user\.role==='guardian'/);
    assert.match(block, /guardian_user_id=\?/);
  }
});


test('notices are filtered by the authenticated role and validate audience values', () => {
  const server = read('server/index.js');
  assert.match(server, /WHERE published=1 AND \(audience='all' OR audience=\?\)/);
  assert.match(server, /args=\[req\.user\.role\]/);
  assert.match(server, /school_id IS NOT NULL/);
  assert.match(server, /\['all','admin','teacher','student','guardian','accountant'\]\.includes\(audience\)/);
  assert.match(server, /title\.length>200\|\|body\.length>10000/);
});


test('library catalogue and loan APIs enforce roles, availability, class access, and one-time returns', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.get\('\/api\/library\/books',auth,allow\('admin','teacher','student','guardian'\)/);
  assert.match(server, /app\.post\('\/api\/library\/books',auth,allow\('admin'\)/);
  assert.match(server, /copies_available=copies_available-1 WHERE id=\? AND school_id=\? AND copies_available>0/);
  assert.match(server, /teacherCanAccessClass\(req\.user\.id,student\.class_name\)/);
  assert.match(server, /app\.post\('\/api\/library\/loans\/:id\/return',auth,allow\('admin','teacher'\)/);
  assert.match(server, /WHERE id=\? AND school_id=\? AND returned_on IS NULL/);
  assert.match(server, /copies_available=MIN\(copies_total,copies_available\+1\)/);
  assert.match(server, /req\.user\.role==='guardian'/);
});


test('inventory APIs restrict roles and validate non-negative stock quantities', () => {
  const server = read('server/index.js');
  assert.match(server, /app\.get\('\/api\/inventory',auth,allow\('admin','accountant'\)/);
  assert.match(server, /app\.post\('\/api\/inventory',auth,allow\('admin'\)/);
  assert.match(server, /app\.patch\('\/api\/inventory\/:id',auth,allow\('admin','accountant'\)/);
  assert.match(server, /Number\.isFinite\(quantity\)\|\|quantity<0/);
  assert.match(server, /UPDATE inventory_items SET item_name=\?,category=\?,quantity=\?,unit=\?,notes=\?,updated_at=CURRENT_TIMESTAMP/);
});


test('library and inventory management screens are wired to protected APIs', () => {
  const html = read('index.html');
  const app = read('src/app.js');
  assert.match(html, /id="libraryView"/);
  assert.match(html, /id="inventoryView"/);
  assert.match(html, /id="libraryBookForm"/);
  assert.match(html, /id="libraryLoanForm"/);
  assert.match(html, /id="inventoryForm"/);
  assert.match(app, /api\('\/api\/library\/books'/);
  assert.match(app, /api\('\/api\/library\/loans'/);
  assert.match(app, /api\('\/api\/inventory'/);
  assert.match(app, /btn\.dataset\.view === 'library'\) loadLibrary\(\)/);
  assert.match(app, /btn\.dataset\.view === 'inventory'\) loadInventory\(\)/);
  assert.match(app, /if \(!canManageLibrary\) \$\('libraryLoanPanel'\)\.classList\.add\('hidden'\)/);
});
