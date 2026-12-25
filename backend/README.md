# School Management SaaS — Laravel backend

This folder contains the new Laravel 12 + Sanctum backend and the first browser portals for the multi-school SaaS. It is intentionally separate from the existing Node.js application until the migration is reviewed and ready to deploy.

## Requirements

- PHP 8.2+
- Composer 2
- PostgreSQL 14+ for production (SQLite is configured for automated tests)

## Local setup

1. Copy .env.example to .env.
2. Configure a PostgreSQL database and strong SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD values.
3. Run:

   ```bash
   cd backend
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   php artisan serve
   ```

4. Open / for the public landing page, /register-school to register, /school-portal for school accounts, /subscription for renewal/payment-reference submissions, and /super-admin-dashboard for platform administration.

Never commit .env, secrets, tokens, real student records, or production database files. Do not use APP_DEBUG=true in production.

## Platform and school features

- Public school registration, plan selection, country/currency selection and English/Bangla language preference. School accounts remain pending until platform approval; the 30-day trial starts only after approval.
- Throttled password-recovery endpoints and bilingual reset pages. Reset tokens expire, active sessions are revoked after a successful password change, and the request endpoint does not disclose whether an email address has an account.
- Super Admin overview and searchable school registry, approve/reject/suspend controls, school subscription overrides, trial/expiry monitoring, plan creation/editing/availability and student limits.
- Platform branding settings: product and company names, logo, favicon, homepage banner, brand color, tagline, footer, support email, WhatsApp contact, maintenance mode, default language/currency, payment-method toggles, bKash payment number, bank instructions, a default VAT rate and optional country-specific VAT overrides.
- Per-country subscription price overrides on each plan and optional country-specific VAT rates (for example `country_vat_rates: {"US": 5, "GB": 20}`). A country without a VAT override uses the platform default VAT rate. Example plan-price JSON: `{"US":{"monthly_price":9.99,"currency":"USD"},"GB":{"monthly_price":7.99,"currency":"GBP"}}`. A country without an override falls back to that plan's base price and currency; configure all intended markets before charging international schools.
- Subscription coupon management with percentage/fixed discounts, validity windows, currency restriction, redemption limits and redemption counting after payment approval.
- Renewal invoices generated alongside school payment requests, linked to manual payment review, visible to the school owner and Super Admin, and marked paid only after approval; rejected requests can reuse an outstanding matching invoice.
- Manual subscription payment-reference flow for bKash, bank transfer and optional Nagad. The final amount is validated against the school's country-specific plan price, coupon discount and VAT rate resolved for that school's country. Provider transaction references are normalized and protected by a database uniqueness constraint so the same reference cannot be claimed by multiple schools for the same payment method. This does not move money or automatically verify transactions; an administrator must independently verify the reference before approval. Never enter a PIN, password or OTP.
- School support tickets with school-scoped visibility, platform replies, priorities, assignment, internal notes and statuses.
- School identity-verification requests and manual review; these store reference codes only, not uploaded identity documents.
- Platform security alerts, failed platform-admin sign-in alerts, payment rejection alerts, audit logs and platform reports, including approved revenue grouped by currency and upcoming subscription expiries.
- Responsive school portal with students, classes, routines, attendance, homework, exams, results, fees, payments, notices, guardians, users, library catalogue, inventory stock, reports and school settings/branding. Library availability and inventory quantities are validated; student/guardian library access is read-only. Student reports are printable; grading bands are school-configurable.
- School-scoped student and generic module records. Tenant-owned reads/writes are scoped to the authenticated user's school. Roles include super_admin, school_admin, teacher, student, guardian and accountant. Student accounts link to a student record; guardian academic records are filtered to linked students, and student/guardian class lists and routines are limited to their linked classes. Notice visibility respects the configured audience.
- Disabled accounts and maintenance-mode restrictions are enforced by protected API middleware. Sanctum tokens expire after seven days by default. Fee payments link to fee records and support instalments; outstanding balances are reconciled after each payment or payment deletion.

## Automated checks

GitHub Actions runs the Node.js test suite, Laravel feature/unit tests, PostgreSQL integration tests, PHP validation and desktop/mobile browser smoke tests for the Laravel portals. These checks must pass on the migration branch before staging verification or deployment; a queued run is not a passing result.

## Important endpoints

Public:
- GET `/api/health`, GET `/api/plans?country_code=BD`, GET `/api/platform-info`
- POST `/api/register-school`, POST `/api/login`, POST `/api/forgot-password`, POST `/api/reset-password`

Authenticated school account:
- GET `/api/me`, POST `/api/logout`, GET `/api/dashboard`, GET `/api/reports/fee-receipts/{payment}`, GET `/api/subscription-invoices`
- GET/POST/PATCH `/api/support-tickets`, PATCH `/api/support-tickets/{id}`
- GET/POST `/api/identity-verification`, POST `/api/coupons/validate`
- GET/POST `/api/subscription-payments`
- School data endpoints: `/api/students`, `/api/users`, `/api/school`, `/api/records/{module}`, `/api/reports/students/{student}`
- Library endpoints: GET/POST `/api/library/books`, GET/POST `/api/library/loans`, PATCH `/api/library/loans/{id}/return`.
- Inventory endpoints: GET/POST `/api/inventory`, PATCH/DELETE `/api/inventory/{id}`. Inventory changes are restricted to the school administrator; teachers and accountants can view stock.

Authenticated Super Admin:
- GET `/api/super-admin/overview`, GET `/api/super-admin/schools`
- POST `/api/super-admin/schools/{id}/approve`, POST `/api/super-admin/schools/{id}/suspend`, PATCH `/api/super-admin/schools/{id}/subscription`
- GET/POST `/api/super-admin/plans`, PATCH `/api/super-admin/plans/{id}`
- GET `/api/super-admin/settings`, PATCH `/api/super-admin/settings`, POST `/api/super-admin/settings/branding`, GET/PATCH `/api/super-admin/renewal-invoices`
- GET/POST/PATCH/DELETE `/api/super-admin/coupons`
- GET/PATCH `/api/super-admin/support-tickets`, GET/PATCH `/api/super-admin/security-alerts`
- GET/PATCH `/api/super-admin/identity-verification`, GET `/api/super-admin/reports`, GET `/api/super-admin/audit-logs`
- GET `/api/super-admin/subscription-payments`, POST `/api/super-admin/subscription-payments/{id}/review`

Use `Authorization: Bearer <token>` for protected APIs. JSON bodies use `Content-Type: application/json`; branding uploads use multipart form data.

## Scheduling

The Laravel scheduler runs the trial expiry command daily at 00:15 in the server timezone. Configure the host to run this every minute:

```bash
php artisan schedule:run
```

For Render, configure a Cron Job service that runs cd backend && php artisan schedule:run every minute, with the same environment variables and database as the web service. Do not rely on the scheduler until its cron job is deployed and verified.


## Deployment preparation (not deployed yet)

Follow the DEPLOYMENT_CHECKLIST.md file before and after deploying the Laravel service. The existing Node.js service and database must remain separate until the migration has passed staging verification.

The root Render Blueprint currently belongs to the existing Node.js service. Do not replace it with the Laravel configuration. Create a **separate** Render Docker web service with root directory backend, Dockerfile path ./Dockerfile, with the build context set to the backend folder. Create a separate managed PostgreSQL database for this service.

Configure these environment variables in the new service:
- APP_ENV=production, APP_DEBUG=false, APP_URL=https://your-new-service-host, and a valid APP_KEY.
- DB_CONNECTION=pgsql and DB_URL set to the new PostgreSQL connection string.
- SUPER_ADMIN_EMAIL and a strong SUPER_ADMIN_PASSWORD.
- SANCTUM_EXPIRATION=10080, FILESYSTEM_DISK=public, and LOG_LEVEL=info.

The Docker entrypoint runs migrations and seeds the plans/Super Admin on container startup. The Docker image requires a persistent disk mounted at /var/www/html/storage/app/public for uploaded school logos and covers. Also configure a Render Cron Job using the same database and environment that runs php artisan schedule:run every minute. Keep the Node service and its database intact until the Laravel service has been tested and a rollback plan is ready.

## Production readiness and known gaps

Before deploying the Laravel service, run `php artisan app:production-preflight` after setting production environment variables. It checks critical settings and exits non-zero when the environment is unsafe; it does not test network reachability, database migrations, email delivery, storage persistence, or browser workflows.

An optional generic HTTPS SMS gateway adapter is available through `App\\Services\\SmsGateway` and `App\\Services\\SchoolSmsNotifications`. It is disabled by default. When enabled and a school phone number exists, school approval/suspension and subscription-payment review events attempt to send SMS using the provider's JSON contract (`to`, `message`, optional `from`). Configure `SCHOOL_SMS_ENABLED=true`, `SCHOOL_SMS_ENDPOINT`, and `SCHOOL_SMS_TOKEN` only after confirming the provider API contract. Delivery failures are logged and never undo an approval/payment decision. No SMS vendor is hardcoded; provider-specific payloads may need an adapter. Never use a provider endpoint over plain HTTP or commit real credentials.

### Backup and rollback checklist

1. Before migration or upgrade, take a PostgreSQL backup with the provider's managed-backup/export facility or `pg_dump` using a least-privilege database account; store it outside the application container and verify the file is non-empty.
2. Perform a restore drill into a separate, disposable PostgreSQL database and verify core tables and a sample school record. A backup that has not been restored is not a verified backup.
3. Confirm the new service uses a separate database from the existing Node.js app. Do not point both applications at the same database.
4. Verify uploaded-file persistence independently of the container lifecycle and retain a copy of uploaded assets before changing storage configuration.
5. Keep the old Node service running until the Laravel app passes registration/approval, login/role isolation, student/attendance/results, fee payment, subscription renewal, password reset, upload, email, and mobile-browser checks. Rollback by routing users back to the old service; do not run destructive rollback migrations against shared production data.


This branch is still a migration candidate, not a verified production replacement. CI now includes browser smoke checks for the public page and school portal at desktop/mobile widths, but staging acceptance and a real mobile-device review are still required before cutover.

- The Laravel app has not been deployed, and its migrations have not been run against the production PostgreSQL database.
- bKash/bank/Nagad processing remains manual reference submission. No live gateway API, settlement, refunds or webhook verification is configured.
- Country-specific prices are supported, but an administrator must enter accurate plan overrides for each supported market; this code does not perform foreign-exchange conversion or determine country tax law.
- Country-specific VAT rates can be configured, but this is not a tax-law engine. Confirm applicable tax treatment and configure accurate rates before charging customers.
- Email notifications for school approval/suspension and subscription-payment approval/rejection are implemented. Configure `MAIL_MAILER=smtp` plus `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` to deliver them; the example defaults to `MAIL_MAILER=log` for local development. SMS delivery now has a configurable provider adapter wired to school approval/suspension and subscription-payment review events; provider failures do not reverse business decisions. Browser CI checks registration, Super Admin approval, school login, page rendering, language switching across public/subscription/admin/school portals, and responsive overflow; full staging acceptance and real backup/restore drills still need to be performed. Several academic modules still use tenant-scoped generic records rather than dedicated normalized relational tables, and complete Bangla translation of every label/error remains in progress. Library loans, inventory, fee instalments and outstanding-balance reconciliation have API coverage, but still need end-to-end browser verification.
- Uploaded files require `php artisan storage:link` and a persistent storage disk in production. The Docker entrypoint/migrations, scheduler, storage persistence and PostgreSQL behaviour must be verified in the target environment.
- The existing live Node.js app and root Render Blueprint are separate and remain unchanged. The Laravel portal is a separate frontend for the migration service and has not replaced the existing Node frontend/API. Keep PR #15 as draft and do not merge/deploy until migration and rollback steps are reviewed.
