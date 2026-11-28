# SaaS Product Blueprint — School Management System

## Product direction
Build a multi-school School Management SaaS for schools using mobile phones and computers. Each school must have an isolated tenant space, its own staff, students, guardians, classes, academic records, fees, and settings.

## Roles and access
- **Platform owner / super admin:** manage schools, subscriptions, global settings, platform reports, and support access with audit logging.
- **School admin:** manage the school's users, academic setup, notices, reports, and settings.
- **Teacher:** manage assigned classes and subjects, attendance, marks, routine, homework, and diary.
- **Student:** view their own profile, routine, syllabus, homework, attendance, results, and fee status.
- **Guardian:** view linked child records, attendance, results, fees, and notices.
- **Accountant:** manage fee collection, receipts, expenses, and finance reports.

## Core modules
1. Authentication, password reset, role-based authorization, and session security.
2. Tenant provisioning, school profile, academic years, classes, sections, subjects, and enrollment.
3. Student, guardian, teacher, and staff records.
4. Attendance, class routine, homework, diary, notices, and syllabus.
5. Exams, subject marks, GPA calculation, transcripts, and mark sheets.
6. Fees, fee ledger, receipts, expenses, and accounting reports.
7. School subscription plans, trial expiry, paid-school suspension rules, and renewal workflow.
8. Bengali and English UI, responsive layouts, and accessible forms.
9. Audit logs, backups, restore rehearsals, automated tests, and operational monitoring.

## Important implementation constraints
- The current application uses SQLite through better-sqlite3. Setting DATABASE_URL alone does not migrate the application to PostgreSQL. A database abstraction/migration and a real PostgreSQL adapter are required before PostgreSQL is considered supported.
- Tenant identity must be derived from the authenticated session and checked on every school-scoped read/write. Never trust a client-supplied school ID as the sole authorization check.
- Enforce permissions on the server/API as well as hiding unauthorized UI controls.
- Do not store passwords or long-lived secrets in source control. Use the hosting provider's secret/environment-variable facility.
- Payment, SMS, and email integrations require provider credentials and must fail safely when not configured.
- Subscription suspension must not delete school data. Define read-only/export and reactivation behavior explicitly.

## Suggested delivery sequence
### Phase 1 — Stability and security
- Inventory current routes, models, and pages.
- Run tests and production build; fix existing failures.
- Review authentication, password handling, session cookies, authorization, and input validation.
- Add tenant-boundary tests before enabling multi-school onboarding.

### Phase 2 — Data and tenant architecture
- Define tenant ownership and relationships for all school-owned records.
- Add migrations and repository/service boundaries.
- Implement PostgreSQL adapter and migration/backup strategy; verify deployment persistence.
- Add tests proving one school's users cannot read or modify another school's data.

### Phase 3 — Complete workflows
- Finish CRUD pages and APIs for users, classes, sections, subjects, enrollment, attendance, routines, homework, exams, and notices.
- Complete GPA/transcript generation and finance ledger/report workflows.
- Add validation, empty/loading/error states, and responsive UI.

### Phase 4 — SaaS operations and integrations
- Finish school onboarding, plan limits, trial, renewal, payment status, suspension, and reactivation.
- Integrate chosen payment, SMS, and email providers only after credentials and webhook verification are configured.
- Add audit logs, scheduled maintenance tasks, health checks, monitoring, and tested backup restoration.

### Phase 5 — Release readiness
- Run unit, integration, authorization, tenant-isolation, and end-to-end tests.
- Test backup restore and database migration on a staging copy.
- Verify environment variables, HTTPS, logs, error handling, and rollback procedure.
- Release only after critical tests pass.

## Definition of done
A module is complete only when its UI, API, authorization, validation, persistence, tests, and documentation work together. A successful deployment by itself does not prove the product is production-ready.
