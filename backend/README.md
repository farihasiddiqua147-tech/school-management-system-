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

## Initial feature set

- Public school registration, selectable Basic/Standard/Premium plan, country/currency preferences and English/Bangla UI preference.
- Super Admin overview, searchable school directory, school approval and suspension.
- A 30-day trial begins when a school is approved. Daily schools:expire-subscriptions command suspends expired trials and paid subscriptions while retaining school records.
- Plan price, student limit and active/inactive management from Super Admin.
- School portal with student create/edit/soft-deactivate, module-specific forms for classes, routines, attendance, homework, exams, results, fees, payments, notices and guardian records, role-based user accounts, printable student reports/marksheet summaries, and school settings/branding.
- School-scoped student and generic module records. All tenant-owned reads and writes are scoped to the authenticated user's school_id.
- Roles: super_admin, school_admin, teacher, student, guardian, accountant. Disabled accounts are rejected by protected API middleware, and Sanctum tokens expire after seven days by default. Student accounts must be linked to a student record; guardian accounts can link to multiple students; student/guardian access to attendance/homework/results is filtered to linked students.
- School logo and cover upload (images only; logo up to 2 MB, cover up to 5 MB).
- Manual subscription payment-reference flow for bKash/bank transfer, including school renewal and Super Admin approval/rejection. This does not move money or verify transactions automatically. A Super Admin must independently verify the reference before approving it. Do not enter a PIN, password, or OTP into the reference field.
- Plan-based module access and student-count limit checks. Result entry calculates percentage, grade and GPA using a school-configurable grading scheme. Full fee payments are linked to fee records, and deleting a payment reopens its fee record; partial payments are not supported yet.

## Important endpoints

Public:
- GET /api/health
- GET /api/plans
- POST /api/register-school
- POST /api/login

Authenticated school account:
- GET /api/me, POST /api/logout, GET /api/dashboard
- GET/POST/PATCH/DELETE /api/students (delete is a soft status change)
- GET/POST /api/users, PATCH /api/users/{id}/status
- GET/PATCH /api/school, POST /api/school/branding
- GET/POST /api/records/{module}, PATCH/DELETE /api/records/{module}/{id}
- GET/POST /api/subscription-payments

Authenticated Super Admin:
- GET /api/super-admin/overview
- GET /api/super-admin/schools, GET /api/super-admin/schools/pending
- POST /api/super-admin/schools/{id}/approve, POST /api/super-admin/schools/{id}/suspend
- GET/POST /api/super-admin/plans, PATCH /api/super-admin/plans/{id}
- GET /api/super-admin/subscription-payments, POST /api/super-admin/subscription-payments/{id}/review

Use Authorization: Bearer <token> for protected APIs. Set Content-Type: application/json for JSON bodies; branding uses multipart form data.

## Scheduling

The Laravel scheduler runs the trial expiry command daily at 00:15 in the server timezone. Configure the host to run this every minute:

```bash
php artisan schedule:run
```

For Render, configure a Cron Job service that runs cd backend && php artisan schedule:run every minute, with the same environment variables and database as the web service. Do not rely on the scheduler until its cron job is deployed and verified.


## Deployment preparation (not deployed yet)

The root Render Blueprint currently belongs to the existing Node.js service. Do not replace it with the Laravel configuration. Create a **separate** Render Docker web service with root directory backend, Dockerfile path ./Dockerfile, with the build context set to the backend folder. Create a separate managed PostgreSQL database for this service.

Configure these environment variables in the new service:
- APP_ENV=production, APP_DEBUG=false, APP_URL=https://your-new-service-host, and a valid APP_KEY.
- DB_CONNECTION=pgsql and DB_URL set to the new PostgreSQL connection string.
- SUPER_ADMIN_EMAIL and a strong SUPER_ADMIN_PASSWORD.
- SANCTUM_EXPIRATION=10080, FILESYSTEM_DISK=public, and LOG_LEVEL=info.

The Docker entrypoint runs migrations and seeds the plans/Super Admin on container startup. The Docker image requires a persistent disk mounted at /var/www/html/storage/app/public for uploaded school logos and covers. Also configure a Render Cron Job using the same database and environment that runs php artisan schedule:run every minute. Keep the Node service and its database intact until the Laravel service has been tested and a rollback plan is ready.

## Production limitations — do not deploy blindly

This is a growing migration branch, not yet a verified production replacement. Automated tests and CI must pass before deployment. Payment verification is manual; there is no live bKash/payment gateway integration. Plan prices are currently seeded in BDT, so country-specific currency selection does not yet convert plan prices or enable international settlement. The modules use a generic tenant-scoped record schema for several school workflows; dedicated relational workflows, GPA/grading calculations, receipt printing, guardian-to-multiple-student linking, email/SMS providers, audit trail, backups, and comprehensive end-to-end/browser tests still need further work. The legacy Node.js frontend has not been removed or merged into this Laravel app. The Laravel portal pages are the first replacement UI, and must be browser-tested on desktop and mobile before production. Keep the existing live service unchanged until a migration and rollback plan is tested.
