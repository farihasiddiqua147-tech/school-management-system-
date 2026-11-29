# SaaS rollout safety gate

## Current foundation

- Existing single-school records are assigned to a `legacy-school` tenant during an idempotent startup migration.
- Tenant ID columns and indexes are added to the existing school-owned tables.
- Initial subscription plan records and a subscription table are available.
- The configured platform owner can inspect school/subscription metadata and edit plan prices/trial limits.
- School registration intentionally remains disabled.

## Release blocker: tenant isolation is not complete

The current API contains queries that do not yet filter by `school_id`. Some schema constraints are also globally unique (for example, the settings key and user email), and payment gateway configuration is not yet tenant-specific. Therefore, this foundation must **not** be treated as safe multi-school SaaS and no additional school should be onboarded yet.

Before enabling registration, every read/write API must derive the tenant from the authenticated user, scope parent/child joins and reports by that tenant, and reject cross-tenant identifiers. Unique constraints must be revised to use tenant-aware keys where appropriate. Add integration tests with at least two schools and verify that all roles cannot read or mutate another school's students, attendance, exams, results, fees, payments, notices, timetable, library, inventory, settings, and reports.

## Remaining release gates

1. Complete route-by-route tenant isolation and two-school negative tests.
2. Add a distinct platform-owner authorization model and school registration/approval workflow.
3. Add subscription lifecycle processing, trial expiry, payment-provider callbacks and idempotency.
4. Add full translation dictionaries and switch all user-visible strings based on the selected language.
5. Move uploaded media to persistent object storage and verify backups/restore.
6. Run all automated tests, security checks, and verify both Render services before public release.
