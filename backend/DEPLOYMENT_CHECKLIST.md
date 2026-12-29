# School Management SaaS — unified EthioDeploy release checklist

The target is one complete school-management system on the existing EthioDeploy site, not a permanently separate second product. The Laravel branch is being prepared as the integrated application that serves the public website, school portal, subscription portal, Super Admin portal, and API together. Keep the current live deployment and its data untouched while code and acceptance tests are incomplete. Do not perform repeated trial deployments. Switch the existing site only after the full release gate below passes and a tested backup/rollback path is ready.

The current Laravel branch is not yet proven production-ready. Before switching the existing site, verify EthioDeploy can run the included PHP 8.3 Docker image, PostgreSQL, HTTPS, scheduled tasks, and persistent/object storage. If EthioDeploy cannot run that runtime on the existing service, the one-site requirement cannot be met by simply changing a Node start command; resolve the host/runtime constraint before deployment.

## Before creating the service

- [ ] Confirm the saas-laravel-migration branch CI and browser-smoke jobs are green; do not treat queued/running jobs as success.
- [ ] Create a new managed PostgreSQL database for Laravel. Never point the Laravel app and existing Node.js app at the same production database.
- [ ] Take a backup of any existing data that will be imported. Restore it into a disposable database and verify tables and representative records before relying on it.
- [ ] Decide the final service hostname and configure a real SMTP provider. Password reset and account notifications cannot be verified with the local log mail driver.
- [ ] Generate a unique Laravel APP_KEY and a unique Super Admin password of at least 16 characters. Store secrets only in the hosting provider's environment settings.

## Hosting requirements (provider-neutral; verify before deployment)

- [ ] Use a separate PHP/Laravel-capable service and a separate managed PostgreSQL database; do not assume a Node-only hosting service can run Laravel.
- [ ] Build from the `backend/` directory using its Dockerfile, or follow the provider's documented PHP container workflow.
- [ ] Confirm the selected provider supports PHP 8.3, Composer, PostgreSQL connections, HTTPS, scheduled commands, and persistent/object storage for uploads before choosing it.
- [ ] Build/deploy from `saas-laravel-migration` only after reviewing the CI results.
- [ ] Configure persistent or object storage for school logos, covers, and uploaded branding.
- [ ] Keep the existing Node.js service and its database unchanged until rollback and data mapping have been reviewed.
- [ ] If using EthioDeploy, first verify that the current account/service supports the required Laravel container, persistent uploads, and scheduler. Do not assume support or replace the current live Node.js service.

Configure these environment variables in the new service:

- [ ] APP_ENV=production
- [ ] APP_DEBUG=false
- [ ] APP_URL=https://<your-laravel-service-host>
- [ ] APP_KEY=<unique-generated-key>
- [ ] DB_CONNECTION=pgsql
- [ ] DB_URL=<new-laravel-postgresql-connection-string>
- [ ] SUPER_ADMIN_NAME, SUPER_ADMIN_EMAIL, and SUPER_ADMIN_PASSWORD (unique password, at least 16 characters)
- [ ] MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, and MAIL_FROM_NAME
- [ ] LOG_LEVEL=info, FILESYSTEM_DISK=public, and SANCTUM_EXPIRATION=10080
- [ ] Keep SCHOOL_SMS_ENABLED=false until a real provider's HTTPS endpoint and JSON contract have been verified. If enabled, configure SCHOOL_SMS_ENDPOINT, SCHOOL_SMS_TOKEN, and optionally SCHOOL_SMS_FROM.

The container entrypoint runs migrations and seeds plans/Super Admin on startup. Review the hosting logs for migration/seed errors. After the service is available, run php artisan app:production-preflight in the service shell; it must pass. This command is a configuration check, not a full acceptance test.

## Scheduler

- [ ] Create a separate scheduled/cron task on the chosen host with the same Laravel environment and database.
- [ ] Run `php artisan schedule:run` every minute from the Laravel `backend/` directory, using the provider's documented scheduler mechanism.
- [ ] Verify the scheduler invokes schools:expire-subscriptions and inspect logs after an expiry test in staging.

## Staging acceptance checks

- [ ] Register a school and verify it stays pending until Super Admin approval.
- [ ] Approve it and verify the 30-day trial begins only on approval.
- [ ] Verify login/logout and role permissions for school admin, teacher, accountant, student, and guardian.
- [ ] Confirm tenant isolation: one school's users cannot access another school's records.
- [ ] Create/edit students, classes, routines, attendance, homework, exams, results, notices, guardians, and users.
- [ ] Verify fees, partial payments, balance calculations, and printable receipts.
- [ ] Verify library loans/returns, inventory quantity updates, and school logo/cover uploads survive a service restart.
- [ ] Verify subscription renewal invoices and manually review payment references; do not assume a submitted bKash/Nagad/bank reference is automatically verified.
- [ ] Verify password reset and school status/payment emails through the real SMTP provider.
- [ ] Test SMS only after a provider is configured; confirm delivery to a test number and verify provider failure does not reverse approval/payment state.
- [ ] Test public and portal pages on desktop and a real mobile browser, including English/Bangla switching and horizontal overflow.
- [ ] Verify final domain, HTTPS, branding, payment-method settings, country prices, VAT overrides, support contacts, and default locale/currency.

## Backup and rollback

- [ ] Take a fresh PostgreSQL backup before importing or modifying real school data.
- [ ] Restore it to a separate database and verify the restore before cutover.
- [ ] Keep uploaded-file backups separate from the database backup.
- [ ] Keep the old Node.js service and its database available during staging and initial rollout.
- [ ] Roll back by routing users back to the old service. Do not run destructive rollback migrations against the old/shared database.
- [ ] Do not merge the migration branch or replace the existing service until all checks above pass and the migration/data-mapping plan is approved.

## Known scope limitations

- The current Laravel academic API still uses tenant-scoped generic school_records for several modules; dedicated normalized relational tables and a legacy-data import/mapping process are not complete.
- The Laravel browser portal is a separate frontend for the migration service; the old Node.js frontend/API has not been switched over or replaced.
- Subscription payment submission is a manual reference-review workflow, not a live bKash/Nagad/bank gateway integration.
- Country-specific prices and VAT must be configured by the platform administrator; no foreign-exchange or tax-law engine is included.
- Browser CI covers registration, Super Admin approval, school login, page rendering, language switching across the public/subscription/admin/school portals, and desktop/mobile layout overflow. It does not replace the full staging acceptance checks above.
