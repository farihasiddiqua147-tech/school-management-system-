# School Management SaaS — Laravel Migration Plan

## Goal
Convert this repository from its current JavaScript/Node.js single-school application into a multi-tenant School Management SaaS. The backend target is **Laravel (PHP)** with **PostgreSQL**. Keep the existing project intact on `main`; all migration work belongs on `saas-laravel-migration`.

This document is the implementation contract, not a claim that the migration is already complete.

## SaaS rules aligned with the restaurant SaaS

- One platform serves multiple independent schools. Every school has its own tenant, users, settings, records, files and reports.
- A platform-level **Super Admin** manages schools, plan definitions, subscriptions, approvals, status, global branding and platform settings.
- School signup collects school and owner/admin details. New schools follow a configurable review/approval flow.
- Subscription plans (e.g. Basic, Standard, Premium) are configurable by Super Admin. Provide a 30-day first-month trial, trial/paid status, expiry tracking, renewal flow, and configurable feature limits. Do not hard-code plan prices or claim a payment succeeded without provider confirmation or an authorized manual verification.
- Expired trials and unpaid/expired subscriptions must follow configurable access rules. Keep data preserved; do not delete school records when suspending access.
- Country, language and currency settings: Bangla and English must switch the whole UI without mixed-language strings; use BDT for Bangladesh and a configured local currency for other countries.
- School profile: editable school name, address/contact details, logo and cover image. Platform-level brand name/logo/icon and support contact must be editable in Super Admin settings, with no stale hard-coded brand shown during loading.
- Responsive mobile and desktop interface; preserve the current project's useful UI and PWA assets where practical while moving data and business logic to Laravel.
- Public school information/landing page and login must clearly distinguish platform-level pages from each school's tenant area.

## Roles and school modules

- Platform: Super Admin.
- Per school: School Admin, Teacher, Student, Guardian/Parent, Accountant.
- Academics: admissions, student profiles, classes/sections, academic years, subjects, teacher assignments, attendance, routines, homework, exams, marks, GPA, results and printable marksheets.
- Finance: configurable fee categories, invoices, payment records, receipts, dues, income/expenses and reports.
- Communication: notices and announcements; SMS/email integration should be provider-configurable and must not pretend to send messages when no provider is configured.
- School settings, user/role management, dashboards, audit trail and reports.

## Non-negotiable tenant security

- Every school-owned record must be associated with a `school_id` (or be accessed through an equally strict tenant relationship).
- Resolve tenant context on the server from an authenticated, authorized school membership; never trust a client-supplied `school_id` by itself.
- Apply tenant scoping to every query, API endpoint, export, report, upload, search, notification and payment lookup.
- Test cross-tenant access explicitly: a user from School A must not read, modify, export or infer School B's data.
- Platform Super Admin access must be explicit and audited. Enforce role-based authorization server-side, validate inputs, hash passwords securely, protect sessions/CSRF, and keep secrets out of source control.
- Use PostgreSQL migrations and seeders; include indexes and foreign keys for tenant relationships. Add automated tests for tenant isolation and subscription-state access.

## Target architecture

- Backend: supported Laravel release, PHP version compatible with the selected Laravel release, Laravel validation/authentication/policies/middleware.
- Database: PostgreSQL, including production configuration through environment variables.
- UI: reuse and adapt existing HTML/CSS/JavaScript and PWA assets where sensible; connect them to authenticated Laravel routes/API. Do not keep browser storage as the source of truth for school records.
- Storage: configurable object/local storage for school logos, covers and documents, with tenant-safe access controls.
- Integrations: payment, SMS and email providers behind configuration/adapters; never commit credentials.
- Deployment: provide Laravel-ready environment example, migration/seed commands, health check and deployment documentation for a PHP-capable host. The current Node-oriented Render configuration must not be treated as Laravel-ready without replacement.

## Delivery phases and acceptance criteria

1. **Audit and foundation:** inventory current UI/API/data, identify existing features and gaps, establish Laravel app structure, environment example, PostgreSQL configuration and CI checks.
2. **Tenant/auth foundation:** schools, memberships, roles, secure login, tenant context, Super Admin, tenant-isolation tests.
3. **SaaS lifecycle:** signup, approval, plans, 30-day trial, subscription state, renewal/payment verification, expiry and suspension rules.
4. **School operations:** migrate/implement academics, attendance, exams/results, fees/accounts and communication modules.
5. **Branding and localization:** configurable platform/school branding, separate logo/icon/cover fields, full Bangla-English switching, country/currency settings and responsive polish.
6. **Verification and deployment:** automated tests, database migration checks, security review, clean setup instructions and deployment on a PHP/Laravel-capable host.

Do not mark a phase complete until its code exists and its acceptance checks pass. Keep secrets and production data out of commits. Do not overwrite `main` or replace the live deployment as part of this planning commit.
