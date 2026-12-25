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

After the Laravel app is running, open `/super-admin-dashboard`. Sign in with the super-admin account configured using `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` before running `php artisan db:seed`. The dashboard loads pending registrations from the protected API and provides approve/suspend actions. Approving starts a fresh 30-day trial; suspending retains school records. This UI is a starter and should receive automated browser/API tests and a security review before production use.

## Initial API
- `GET /api/health` — health check
- `GET /api/plans` — active plans
- `POST /api/register-school` — creates a school, school-admin user and 30-day trial request
- `POST /api/login` — issues a Sanctum token only after school/subscription approval
- `GET /api/me` — current account (Bearer token)
- `GET /api/students`, `POST /api/students` — tenant-scoped starter endpoints
- `POST /api/logout` — revoke current token

Registration deliberately sets the school to `pending` and subscription to `pending_approval`. The super-admin approval UI/actions and trial-expiry job are not implemented yet. Do not expose this publicly until approval, billing, abuse controls and tests are completed.

## Tenant isolation
Student reads/writes always use the authenticated account's `school_id`; admission numbers are unique per school. Never accept a client-supplied school ID for tenant-owned writes. All future tenant tables must include a school foreign key and enforce tenant scoping.

## Not yet complete
The current frontend is not connected to this API. Remaining phases include super-admin approval, subscription suspension/expiry, full roles/permissions, classes, teachers, guardians, attendance, exams/results, fees/accounts, notices, school branding, complete Bangla/English switching, international currency/payment support, and automated tests. Composer install, migrations and tests have not been run in this environment. Do not point the live Render service at this folder yet.
