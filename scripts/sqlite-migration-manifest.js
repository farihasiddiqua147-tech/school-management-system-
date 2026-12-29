#!/usr/bin/env node
'use strict';

// Read-only, privacy-preserving inventory for the legacy SQLite -> Laravel migration.
// It reports schema, counts, selected non-sensitive enum values, and FK violations only.
// It never exports user rows, password hashes, credentials, tokens, or personal information.

const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const Database = require('better-sqlite3');

const TABLES = [
  'users', 'students', 'staff', 'attendance', 'homework', 'exams', 'results',
  'fees', 'fee_payments', 'notices', 'timetable', 'library_books',
  'library_loans', 'inventory_items', 'audit_logs', 'settings',
  'payment_gateway_settings'
];
const SAFE_DISTINCT_COLUMNS = {
  users: ['role', 'active'],
  students: ['status'],
  attendance: ['status'],
  fees: ['status', 'fee_type'],
  fee_payments: ['method'],
  notices: ['audience', 'published'],
  payment_gateway_settings: ['provider', 'enabled']
};

function buildManifest(db, sourceLabel = 'sqlite-copy') {
  const tables = new Set(db.prepare(
    "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
  ).all().map(row => row.name));
  const schemaRows = db.prepare(
    "SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
  ).all();
  const manifest = {
    generatedAt: new Date().toISOString(),
    sourceLabel,
    safety: {
      mode: 'read-only',
      rowDataExported: false,
      personalDataIncluded: false,
      passwordHashesIncluded: false,
      paymentCredentialsIncluded: false
    },
    sqliteVersion: db.prepare('SELECT sqlite_version() AS version').get().version,
    schemaSha256: crypto.createHash('sha256').update(JSON.stringify(schemaRows)).digest('hex'),
    tables: {},
    foreignKeyViolations: []
  };

  for (const table of TABLES) {
    if (!tables.has(table)) {
      manifest.tables[table] = { present: false };
      continue;
    }
    const columns = db.prepare('PRAGMA table_info("' + table.replace(/"/g, '""') + '")')
      .all().map(c => c.name);
    const count = db.prepare('SELECT COUNT(*) AS count FROM "' + table.replace(/"/g, '""') + '"').get().count;
    const entry = { present: true, rowCount: count, columns };
    const safeColumns = SAFE_DISTINCT_COLUMNS[table] || [];
    entry.distinctValues = {};
    for (const column of safeColumns) {
      if (!columns.includes(column)) continue;
      const quoted = '"' + column.replace(/"/g, '""') + '"';
      entry.distinctValues[column] = db.prepare(
        'SELECT DISTINCT ' + quoted + ' AS value FROM "' + table.replace(/"/g, '""') +
        '" WHERE ' + quoted + ' IS NOT NULL ORDER BY ' + quoted + ' LIMIT 100'
      ).all().map(row => row.value);
    }
    manifest.tables[table] = entry;
  }

  for (const violation of db.pragma('foreign_key_check')) {
    manifest.foreignKeyViolations.push({
      table: violation.table,
      rowid: violation.rowid,
      parent: violation.parent,
      foreignKeyIndex: violation.fkid
    });
  }
  return manifest;
}

function main(argv = process.argv.slice(2)) {
  let dbPath = process.env.DATABASE_FILE || './data/school.sqlite';
  let sourceLabel = 'read-only-copy';
  for (let i = 0; i < argv.length; i++) {
    if (argv[i] === '--db' && argv[i + 1]) dbPath = argv[++i];
    else if (argv[i] === '--label' && argv[i + 1]) sourceLabel = argv[++i];
    else if (argv[i] === '--help') {
      process.stdout.write('Usage: node scripts/sqlite-migration-manifest.js --db /path/to/READ-ONLY-COPY.sqlite [--label staging-copy]\n');
      return 0;
    } else {
      process.stderr.write('Unknown or incomplete argument: ' + argv[i] + '\n');
      return 2;
    }
  }
  const resolved = path.resolve(dbPath);
  if (!fs.existsSync(resolved)) {
    process.stderr.write('SQLite file not found. Supply a verified read-only COPY with --db.\n');
    return 2;
  }
  let db;
  try {
    db = new Database(resolved, { readonly: true, fileMustExist: true });
    db.pragma('query_only = ON');
    const manifest = buildManifest(db, sourceLabel);
    process.stdout.write(JSON.stringify(manifest, null, 2) + '\n');
    return manifest.foreignKeyViolations.length ? 1 : 0;
  } catch (error) {
    process.stderr.write('Manifest failed: ' + error.message + '\n');
    return 1;
  } finally {
    if (db) db.close();
  }
}

if (require.main === module) process.exitCode = main();
module.exports = { buildManifest, main };
