#!/usr/bin/env node
'use strict';

// Create a portable, read-only migration export from a verified SQLite backup.
// The output contains personal data and password hashes; never commit or publicly share it.
const Database = require('better-sqlite3');
const fs = require('node:fs');
const path = require('node:path');

const TABLES = [
  'users', 'settings', 'students', 'staff', 'attendance', 'homework',
  'exams', 'results', 'fees', 'fee_payments', 'notices', 'timetable',
  'library_books', 'library_loans', 'inventory_items', 'audit_logs',
  'payment_gateway_settings',
];

function main() {
  const sourcePath = path.resolve(process.env.DATABASE_FILE || './data/school.sqlite');
  const outputPath = path.resolve(process.env.MIGRATION_EXPORT_FILE || './backups/legacy-migration-export.json');
  if (!fs.existsSync(sourcePath)) throw new Error(`SQLite source not found: ${sourcePath}`);

  const db = new Database(sourcePath, { readonly: true, fileMustExist: true });
  let document;
  try {
    const integrity = db.pragma('integrity_check', { simple: true });
    if (integrity !== 'ok') throw new Error(`SQLite integrity check failed: ${integrity}`);
    const fkErrors = db.pragma('foreign_key_check');
    if (fkErrors.length) throw new Error(`SQLite foreign-key check found ${fkErrors.length} issue(s); export stopped.`);

    const existing = new Set(db.prepare("SELECT name FROM sqlite_master WHERE type='table'").all().map(row => row.name));
    const tables = {};
    const counts = {};
    for (const table of TABLES) {
      if (!existing.has(table)) {
        tables[table] = [];
        counts[table] = 0;
        continue;
      }
      const columns = db.prepare(`PRAGMA table_info("${table}")`).all();
      const orderColumn = columns.some(column => column.name === 'id')
        ? 'id'
        : (columns.find(column => column.pk)?.name || columns[0]?.name);
      if (!orderColumn) throw new Error(`Could not determine a stable sort column for ${table}`);
      const rows = db.prepare(`SELECT * FROM "${table}" ORDER BY "${orderColumn}"`).all();
      // Gateway secrets are environment/provider-specific and must be reconfigured
      // in the new service, not copied into a migration artifact.
      tables[table] = table === 'payment_gateway_settings'
        ? rows.map(row => ({ ...row, encrypted_credentials: '' }))
        : rows;
      counts[table] = rows.length;
    }
    document = {
      format: 'school-saas-sqlite-export-v1',
      exported_at: new Date().toISOString(),
      source: path.basename(sourcePath),
      integrity_check: integrity,
      foreign_key_violations: 0,
      counts,
      tables,
    };
  } finally {
    db.close();
  }

  fs.mkdirSync(path.dirname(outputPath), { recursive: true });
  const tempPath = `${outputPath}.tmp`;
  fs.writeFileSync(tempPath, JSON.stringify(document), { mode: 0o600, flag: 'wx' });
  fs.renameSync(tempPath, outputPath);
  try { fs.chmodSync(outputPath, 0o600); } catch {}
  const verify = JSON.parse(fs.readFileSync(outputPath, 'utf8'));
  if (verify.format !== 'school-saas-sqlite-export-v1' || !verify.tables || !verify.counts) {
    fs.unlinkSync(outputPath);
    throw new Error('Export verification failed.');
  }
  process.stdout.write(`Verified migration export created at ${outputPath}\n`);
  process.stdout.write('Row counts: ' + JSON.stringify(verify.counts) + '\n');
  process.stdout.write('Security: this file contains personal data and password hashes. Keep it private and delete it after migration sign-off.\n');
}

try { main(); } catch (error) {
  console.error(`Migration export failed: ${error.message}`);
  process.exitCode = 1;
}
