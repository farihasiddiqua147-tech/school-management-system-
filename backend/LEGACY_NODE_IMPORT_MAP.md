# Legacy Node.js / SQLite to Laravel SaaS import map

Status: implementation plan grounded in `server/schema.sql` and the runtime migrations in `server/index.js`. This is a mapping contract, not proof that production data has been exported or imported. Do not point the importer at the live SQLite file; use a read-only copy and a disposable Laravel PostgreSQL database first.

## Source and target

- Legacy database: SQLite file selected by `DATABASE_FILE` (defaults to `./data/school.sqlite` in the Node service).
- Legacy schema: `server/schema.sql`, plus runtime additions in `server/index.js` (`students.user_id`, fee metadata, `fee_payments`, and `payment_gateway_settings`).
- Target: Laravel `backend/` PostgreSQL database.
- Tenant rule: the legacy database represents one school unless an export proves otherwise. Map its school-owned records to one explicitly selected Laravel `school_id`; never infer a tenant from a row's name or email.
- ID rule: do not assume legacy IDs equal target IDs. Maintain per-table source-ID-to-target-ID maps, and use those maps for every foreign key.
- Production rule: keep the old Node service and SQLite file unchanged until counts, financial totals, login/role mapping, and rollback have been signed off.

## Table mapping

| Legacy SQLite table | Laravel target / handling |
|---|---|
| `users` | `users`: map role only through an explicit role mapping; attach every imported user to the chosen `school_id`. Do not import a legacy platform admin as a school admin automatically. Preserve password hashes only if the hash algorithm is confirmed compatible and a tested login migration is approved; otherwise require password reset. |
| `students` | `students`: map `student_code` to `admission_number`, `roll` to `roll_number`, plus name, class, guardian contact, status. Map `user_id` and `guardian_user_id` through the user ID map. Check duplicate admission numbers and class/section differences before import. |
| `staff` | Map to Laravel `users` and the staff/profile representation only after verifying the Laravel staff model/table. Keep a source-ID map; do not silently discard designation, phone, joined date, or active state. |
| `attendance` | `attendance_records`: map student IDs, date, status, marked-by user and note. Detect duplicate student/date keys and reconcile before insert. |
| `homework` | `homework_assignments`: map class name to an unambiguous Laravel class/section, preserve title, subject, description, due date, and creator. Report rows where class mapping is ambiguous. |
| `exams` | `exam_records`: preserve name, class name, exam date and academic year. Create an explicit source-exam-ID map before importing results. |
| `results` | `exam_result_records`: map exam and student IDs, subject, marks and maximum marks. Preserve historical marks; do not recompute grades/GPA unless the historical grading policy is known. |
| `fees` | `fee_invoices`: map student, description/title, amount, due date, status, fee type and billing period where target fields exist. Compare `paid_amount` with imported payment rows before reconciling invoice status. |
| `fee_payments` | `fee_payments`: map `fee_id` through the invoice ID map; preserve receipt number, amount, method, reference, receiver and timestamp. Check the sum against each fee's `paid_amount`. |
| `timetable` | `class_routines`: map class name/section, subject, weekday, period, start/end and room. The old `teacher_id` references `staff.id`; do not treat it as a Laravel user ID. |
| `notices` | Map to the Laravel notice/announcement feature only after verifying its target schema and audience semantics. Preserve published state and creator mapping. |
| `library_books`, `library_loans` | No target mapping is assumed until Laravel library tables and relationships are verified. Preserve ISBN, copy counts, loan dates and return state in the staging export. |
| `inventory_items` | No target mapping is assumed until the Laravel inventory schema is verified. Preserve quantities, units and update timestamps. |
| `settings` | Import only an explicit allowlist of school branding, locale, country, currency, timezone and academic year. Never import platform secrets or blindly overwrite SaaS-wide settings. |
| `audit_logs` | Preserve as historical audit data only if a compatible target table is confirmed. Map actor IDs; never reinterpret old actor IDs as new user IDs. |
| `payment_gateway_settings` | Do not copy encrypted credentials unless encryption key ownership, format and rotation are verified. Reconfigure payment providers in the new service and test them separately. |

## Required export manifest

Before writing an importer, generate from a read-only SQLite copy:

1. SQLite version, schema including runtime-added columns, and a timestamped export manifest.
2. Per-table row counts, min/max IDs, distinct role/status/method values and foreign-key violation report.
3. Sanitized sample rows for mapping review. Exclude password hashes, encrypted credentials, tokens, and unnecessary personal data from samples.
4. Full staging export only through a restricted, access-controlled process. Do not commit database dumps, user records, hashes, credentials or exports to GitHub.
5. A mapping file from each legacy ID to each Laravel ID, plus an error report for unresolved references.

## Required importer behavior

- Require an explicit target school and fail closed if it is missing or not approved.
- Validate the full source snapshot before writing. Support dry-run mode with counts and row-level errors.
- Use stable source IDs and idempotent upserts; wrap each school/module import in a transaction.
- Validate all foreign keys and same-school ownership, including students, guardians, teachers, exams, invoices and payments.
- Reject or quarantine duplicates and invalid references; never silently drop or attach them to a different school.
- Reconcile source/target counts, attendance duplicates, exam-result totals, invoice amounts, payment sums and balances.
- Produce a report suitable for review and require an explicit staging sign-off before any cutover.

## Current blocker

The checked-in schema is enough to define this mapping, but it does not contain the live SQLite database or its production records. Therefore the real data export, target-ID mapping, reconciliation and importer acceptance tests cannot be truthfully marked complete until a verified read-only backup is available. Keep the existing Node.js deployment and its data unchanged meanwhile.
