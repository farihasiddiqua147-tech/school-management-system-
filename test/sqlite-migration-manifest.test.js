'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const Database = require('better-sqlite3');
const { buildManifest } = require('../scripts/sqlite-migration-manifest');

test('manifest reports counts and schema without exporting sensitive values', () => {
  const db = new Database(':memory:');
  db.exec(`
    PRAGMA foreign_keys = ON;
    CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, role TEXT, active INTEGER);
    CREATE TABLE students (id INTEGER PRIMARY KEY, name TEXT, status TEXT);
    CREATE TABLE payment_gateway_settings (provider TEXT, merchant_id TEXT, encrypted_credentials TEXT, enabled INTEGER);
    INSERT INTO users VALUES (1, 'private@example.test', 'secret-hash', 'admin', 1);
    INSERT INTO students VALUES (1, 'Private Student', 'active');
    INSERT INTO payment_gateway_settings VALUES ('bkash', 'private-merchant', 'private-encrypted-secret', 0);
  `);
  const manifest = buildManifest(db, 'test-fixture');
  const serialized = JSON.stringify(manifest);
  assert.equal(manifest.tables.users.rowCount, 1);
  assert.deepEqual(manifest.tables.users.distinctValues.role, ['admin']);
  assert.equal(manifest.safety.rowDataExported, false);
  assert.equal(manifest.safety.personalDataIncluded, false);
  assert.equal(manifest.safety.passwordHashesIncluded, false);
  assert.equal(manifest.safety.paymentCredentialsIncluded, false);
  assert.equal(serialized.includes('private@example.test'), false);
  assert.equal(serialized.includes('secret-hash'), false);
  assert.equal(serialized.includes('Private Student'), false);
  assert.equal(serialized.includes('private-encrypted-secret'), false);
  assert.equal(serialized.includes('private-merchant'), false);
  db.close();
});

test('manifest tolerates optional tables missing from an older SQLite schema', () => {
  const db = new Database(':memory:');
  db.exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT);');
  const manifest = buildManifest(db);
  assert.equal(manifest.tables.users.present, true);
  assert.equal(manifest.tables.fee_payments.present, false);
  assert.deepEqual(manifest.foreignKeyViolations, []);
  db.close();
});

test('manifest records foreign-key violations without exporting row contents', () => {
  const db = new Database(':memory:');
  db.exec(`
    PRAGMA foreign_keys = OFF;
    CREATE TABLE parents (id INTEGER PRIMARY KEY);
    CREATE TABLE children (id INTEGER PRIMARY KEY, parent_id INTEGER REFERENCES parents(id), private_note TEXT);
    INSERT INTO children VALUES (7, 999, 'sensitive note');
  `);
  const manifest = buildManifest(db);
  assert.equal(manifest.foreignKeyViolations.length, 1);
  assert.equal(manifest.foreignKeyViolations[0].table, 'children');
  assert.equal(JSON.stringify(manifest).includes('sensitive note'), false);
  db.close();
});
