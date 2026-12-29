# Academic data normalization and safe migration plan

Status: phased implementation on the `saas-laravel-migration` branch. `attendance_records`, `exam_records`, and `exam_result_records` have migrations, models, backfill commands, and dual-write for attendance/exam/results while reads remain on `school_records`. The `school_classes`, `class_routines`, `homework_assignments`, `fee_invoices`, and `fee_payments` tables/models and `school:backfill-academic-ledger` command are implemented; the command now validates class-section mapping and rejects ambiguous class names without a section. CI verification for these latest changes is pending, and dual-write/read cutover remains incomplete. Production data import/cutover remains incomplete. This document does not perform a production migration and must not be treated as approval to replace the existing Node.js service.

## Current source of truth

The current Laravel academic API stores several modules in `school_records` with a tenant ID, module name, title, record date, status, amount, and JSON payload. The current API and portal depend on that shape. Keep it as the compatibility source until normalized tables have parity tests and a verified import/export mapping.

## Target relational model

| Target table | Important fields | Legacy source |
|---|---|---|
| `school_classes` | school_id, name, section, class_teacher_id, room | `school_records.module=classes`, payload.class_name/section/teacher_name/room (table/model and backfill command implemented; dual-write and read cutover pending) |
| `class_routines` | school_id, class_id, subject, weekday, start_time, end_time, room | `school_records.module=routines`, payload.class_name/subject/start_time/end_time/room (table/model and backfill command implemented; dual-write and read cutover pending) |
| `attendance_records` | school_id, student_id, attendance_date, status, created_by, source_record_id | `school_records.module=attendance`, payload.student_id, record_date, status (table/model/backfill implemented; dual-write enabled; reads remain legacy) |
| `homework_assignments` | school_id, class_id nullable, student_id nullable, title, description, due_date, created_by | `school_records.module=homework` (table/model added; backfill, dual-write and read cutover pending) |
| `exam_records` | school_id, title, subject, exam_date, total_marks, source_record_id | `school_records.module=exams` (table/model/backfill implemented; dual-write enabled; reads remain legacy) |
| `exam_result_records` | school_id, exam_id nullable during legacy import, student_id, marks_obtained, total_marks, percentage, grade, gpa, source_record_id | `school_records.module=results` (table/model/backfill implemented; dual-write enabled; reads remain legacy) |
| `fee_invoices` | school_id, student_id, title, amount, due_date, status, source_record_id | `school_records.module=fees` (table/model added; backfill, dual-write and read cutover pending) |
| `fee_payments` | school_id, invoice_id, student_id, amount, paid_at, method, transaction_reference, source_record_id | `school_records.module=payments` (table/model added; backfill, dual-write and read cutover pending) |

Every normalized record must retain `school_id`; foreign keys and authorization must prevent cross-school relationships. Keep `source_record_id` unique where present so import can be retried safely.

## Import rules

1. Export the source database schema and representative records from a **read-only backup**, including row counts and all distinct module names/statuses. Do not infer the old Node.js schema from the Laravel schema.
2. Restore that export into a disposable PostgreSQL database and verify the backup before writing any importer.
3. Create target tables and indexes in additive migrations. Do not rename or drop `school_records` during the compatibility period.
4. Import in a transaction per school and module, in stable ID order. Preserve source IDs in mapping columns rather than assuming IDs can be reused.
5. Validate every referenced student, exam, fee, and payment belongs to the same school. Put invalid rows into an explicit error report; never silently attach them to another school.
6. Preserve historical results without an exam link as legacy rows with nullable `exam_id`; do not guess which exam they belong to. New result entries should require a selected exam.
7. Attendance duplicates must be reported and reconciled before creating the unique key `(school_id, student_id, attendance_date)`. Never silently delete duplicate attendance.
8. Recompute grades only when the school's historical grading scheme is known and the policy is approved. Otherwise preserve imported grade/GPA and flag them for review.
9. Reconcile per-module source/target counts, totals, orphan references, duplicate keys, payment sums, fee balances, and representative student reports. Store a signed-off import report.
10. Run a staging dual-read comparison or compatibility test suite before routing any users to normalized reads. Keep rollback to the original service and database available.

## Cutover gates

- [ ] Source database schema and backup are documented and restorable.
- [ ] Import is idempotent and has automated tests for retries, missing references, duplicates, and cross-school references.
- [ ] All module counts and financial totals reconcile.
- [ ] Attendance uniqueness and exam/result links pass PostgreSQL integration tests.
- [ ] School, teacher, student, guardian, and accountant permissions pass tenant-isolation tests.
- [ ] Portal UI reads/writes the normalized API without losing legacy records.
- [ ] Staging acceptance checklist is complete and a rollback rehearsal passes.

Until every gate is checked, keep the existing Node.js service and database unchanged. The current manual bKash/Nagad/bank-reference review is not a live payment gateway.


## Implemented backfill commands (Laravel branch)

Run these only against a **restored staging copy**, after taking a fresh backup. They do not import data from the old Node.js database; they backfill from this Laravel database's existing `school_records` table.

1. `php artisan school:backfill-attendance --dry-run`
2. `php artisan school:backfill-exams --dry-run`
3. `php artisan school:backfill-exam-results --dry-run`\n4. `php artisan school:backfill-academic-ledger --dry-run`

Review every reported error before running the corresponding command without `--dry-run`. Run exams before exam results so legacy result-to-exam references can be mapped. Run the academic ledger command only after reviewing its validation output; it maps classes before routines/homework and invoices before payments. Each command is designed to validate source rows first and use the legacy source ID for retry-safe upserts. Do not run production backfills until a restorable backup and reconciliation procedure are approved.
