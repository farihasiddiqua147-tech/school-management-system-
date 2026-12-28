# Tenant Isolation Rollout Plan

## Current state

The API currently opens one SQLite database file for the whole installation. Authentication resolves a user from the global `users` table, while school-owned records (students, staff, attendance, homework, exams, results, fees, notices, timetable, library, inventory, and settings) are queried without a school identifier. This is a single-school deployment, not a secure multi-school SaaS yet.

**Do not onboard multiple real schools until the tenant-scoping implementation and cross-school tests are complete.** Adding a `school_id` column by itself is not sufficient.

## Required data model

- `schools`: stable ID, display name, status, created/updated timestamps, and subscription state.
- `users.school_id`: school association for school roles. A future platform-owner role must be explicitly separate from school administrators.
- Every school-owned record must carry `school_id`, including payment-gateway configuration and audit records.
- `settings` must use a composite key (`school_id`, `key`) so two schools can have settings with the same key.
- Existing single-school data must be backed up and assigned to one explicit legacy school during a tested migration.
- Foreign keys and unique constraints must include tenant ownership where needed (for example, class/roll or receipt uniqueness policy).

## Authentication and authorization contract

1. Login returns the user's server-stored `school_id`; clients cannot choose or override it.
2. The authentication middleware loads the active user from the database and attaches the verified school ID to the request.
3. Every school-scoped read, update, delete, report, receipt, and payment lookup includes that verified school ID in its database predicate.
4. Every create operation sets `school_id` server-side, never from request JSON.
5. Related-record operations verify that both records belong to the same school (for example, a result's exam and student).
6. Platform-owner operations use a distinct role and separately audited routes. A school admin must never become a platform owner by changing client-side role data.
7. Responses should avoid revealing whether another school's record exists; cross-tenant IDs should behave like not-found.

## Endpoint inventory to scope

- Identity and school configuration: `/api/auth/*`, `/api/users`, `/api/settings`, `/api/payment-gateways*`
- Student and staff: `/api/student/*`, `/api/teacher/*`, `/api/students*`, `/api/staff*`
- Academic operations: `/api/timetable*`, `/api/attendance*`, `/api/homework*`, `/api/exams*`, `/api/results*`, `/api/notices*`
- Finance and reports: `/api/fees*`, `/api/payments/*`, `/api/reports/*`

Dashboard totals and all nested joins must also be tenant-scoped; securing only list endpoints is not sufficient.

## Required implementation sequence

1. Add tenant schema and a reversible/idempotent migration; take and verify a backup before migration.
2. Add school-aware repositories/helpers and attach the database-verified school ID in authentication.
3. Scope all route reads and writes, including joins, reports, receipts, deactivation, and payment operations.
4. Add two-school integration fixtures and test isolation for every resource family and role.
5. Run the full test suite against a temporary database; rehearse migration and restore against a copy.
6. Deploy to staging, verify legacy data, then enable onboarding only after all critical tests pass.

## Acceptance tests

- School A cannot list, fetch, modify, deactivate, pay, or generate a receipt/report for School B records, even when it knows their numeric IDs.
- A school admin cannot create a record with another school's ID by putting `school_id` in JSON.
- Cross-school foreign-key combinations (such as School A student + School B exam) are rejected.
- Two schools can independently store the same setting keys and school-specific payment configuration.
- Existing single-school records remain accessible to their assigned legacy school after migration.
- Anonymous and wrong-role requests continue to receive 401/403 as appropriate.
- A failed migration can be rolled back or restored from a verified backup.

## PostgreSQL note

The running application currently uses `better-sqlite3`. Setting `DATABASE_URL` does not add PostgreSQL support. PostgreSQL adapter work is a separate change and must not be mixed into the initial tenant migration without database parity tests.
