# School Management SaaS — Laravel API

This is the first Laravel backend foundation, isolated in `backend/`. The existing Node.js app and live deployment configuration have not been changed.

## Requirements
- PHP 8.2+, Composer 2, PostgreSQL 14+
- Laravel 12 and Sanctum 4 (installed by Composer)

## Run locally
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# Create PostgreSQL database school_saas and configure DB_* in .env.
# Set a strong SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD in .env before seeding.
php artisan migrate --seed
php artisan serve
```

## Super-admin dashboard

After the Laravel app is running, open `/super-admin-dashboard`. Sign in with the super-admin account configured using `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` before running `php artisan db:seed`. The dashboard loads school counts and the school directory from protected APIs, and provides approval/suspension actions. Approving starts a fresh 30-day trial; suspending retains school records. This UI is a starter and should receive automated browser/API tests and a security review before production use.

## Initial API
- `GET /api/health` — health check
- `GET /api/plans` — active plans
- `GET /api/super-admin/overview` — protected school/subscription counts
- `GET /api/super-admin/schools` — protected, searchable/paginated school directory (optional `status` and `search` filters)
- `GET /api/super-admin/schools/pending` — pending registrations
- `POST /api/super-admin/schools/{id}/approve` and `/suspend` — protected access control actions
- `POST /api/register-school` — creates a school, school-admin user and 30-day trial request
- `POST /api/login` — issues a Sanctum token only after school/subscription approval
- `GET /api/me` — current account (Bearer token)
- `GET /api/students`, `POST /api/students` — tenant-scoped starter endpoints
- `POST /api/logout` — revoke current token

Registration deliberately sets the school to `pending` and subscription to `pending_approval`. Approval starts a new 30-day trial. The scheduled `schools:expire-trials` command marks expired trials and suspends those schools without deleting records. Configure Laravel's scheduler on the host (for example, run `php artisan schedule:run` every minute) for automatic expiry.

## Tenant isolation
Student reads/writes always use the authenticated account's `school_id`; admission numbers are unique per school. Never accept a client-supplied school ID for tenant-owned writes. All future tenant tables must include a school foreign key and enforce tenant scoping.

## Not yet complete
The current frontend is not connected to this API. Remaining phases include full roles/permissions, classes, teachers, guardians, attendance, exams/results, fees/accounts, notices, school branding, complete Bangla/English switching, international currency/payment support, production billing, and broader automated tests. Composer install, migrations and tests have not been run in this environment. Do not point the live Render service at this folder yet.
