'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const Database = require('better-sqlite3');

test('SQLite migration exporter handles tables whose primary key is not id', t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'school-migration-export-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  const source = path.join(dir, 'source.sqlite');
  const output = path.join(dir, 'out', 'export.json');
  const db = new Database(source);
  db.exec(`
    CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
    CREATE TABLE payment_gateway_settings (provider TEXT PRIMARY KEY, merchant_id TEXT NOT NULL DEFAULT '', encrypted_credentials TEXT NOT NULL DEFAULT '', enabled INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
    INSERT INTO users(id,name,email,password_hash,role) VALUES(1,'Test User','test@example.test','bcrypt-hash','admin');
    INSERT INTO settings(key,value) VALUES('schoolName','Test School');
    INSERT INTO payment_gateway_settings(provider,merchant_id,encrypted_credentials,enabled) VALUES('bkash','merchant-1','do-not-export',1);
  `);
  db.close();

  const run = spawnSync(process.execPath, [path.resolve(__dirname, '../scripts/export-sqlite-migration.js')], {
    encoding: 'utf8',
    env: { ...process.env, DATABASE_FILE: source, MIGRATION_EXPORT_FILE: output },
  });
  assert.equal(run.status, 0, run.stderr);
  const exported = JSON.parse(fs.readFileSync(output, 'utf8'));
  assert.equal(exported.format, 'school-saas-sqlite-export-v1');
  assert.equal(exported.counts.users, 1);
  assert.equal(exported.tables.settings[0].key, 'schoolName');
  assert.equal(exported.tables.payment_gateway_settings[0].encrypted_credentials, '');
  assert.equal(exported.tables.users[0].password_hash, 'bcrypt-hash');
});
