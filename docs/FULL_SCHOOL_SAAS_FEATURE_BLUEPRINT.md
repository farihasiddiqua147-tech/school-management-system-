# Full School Management SaaS Feature Blueprint

This document defines the intended product scope. A listed feature is a requirement, not a claim that it is already implemented.

## A. Public platform website
- Responsive home, product/features, pricing, FAQ, contact, support, privacy, terms, and status pages.
- Editable platform name, tagline, logo, hero/cover image, brand colors, contact details, social links, and SEO metadata.
- Country, language, currency, timezone, and date-format presentation.
- School signup/application form, approval status page, and custom domain/subdomain support.

## B. Platform owner / super-admin
- Secure owner-only access separate from school administrators.
- School application queue; approve, reject, suspend, reactivate, and audit changes.
- Tenant directory with country, language, plan, status, trial and billing dates.
- Plan CRUD: monthly/yearly pricing, trial days, student/user/storage limits, enabled modules.
- Subscription, invoices, payment events, failed payments, refunds, and manual adjustments.
- Platform-wide operational metrics, support tickets, announcements, and audit logs.
- Platform branding and global configuration.

## C. Per-school tenant administration
- Separate school profile, logo, cover image, contact details, academic year, locale, currency, timezone, grading scheme, and fee rules.
- Tenant-scoped users, settings, modules, uploaded files, reports, payment settings, and audit logs.
- Role-based permissions and optional multi-branch/campus support.
- Data export, backup/restore workflow, retention rules, and school closure/export procedure.

## D. Academic operations
- Admissions, student records, student/guardian relationships, transfers, alumni, ID cards, and documents.
- Classes, sections, groups, subjects, sessions/academic years, calendars, holidays, and class capacity.
- Teacher/staff directory, subject/class assignments, lesson plans, timetable, substitute teacher and room scheduling.
- Daily attendance, bulk attendance, late/leave records, attendance reports, guardian alerts.
- Homework, assignments, submissions, learning resources, and optional LMS/online-class integrations.
- Exams, exam schedules, mark entry, moderation, grading schemes, GPA/CGPA, merit lists, report cards, transcripts, certificates, and result publishing.
- Student promotion, section changes, and year-end rollover.

## E. Finance and operations
- Admission, tuition, exam, transport, hostel, library, and miscellaneous fees; discounts, scholarships, fines, instalments, arrears, receipts.
- Income/expense ledger, budgets, cash/bank accounts, vendor payments, payroll, payslips, and financial statements.
- Payment gateway abstraction, signed callbacks/webhooks, idempotency, refunds, reconciliation, and downloadable invoices.
- Library catalogue, copies, issues/returns, reservations, fines.
- Transport routes/stops/vehicles/drivers, student assignments, attendance, and transport fees.
- Hostel/boarding, cafeteria, inventory, procurement, asset register, maintenance, and stock movements.
- Optional clinic/health records with strict permissions, visitor management, and incident reporting.

## F. Portals and communications
- Separate dashboards for platform owner, school admin, teacher, student, guardian, accountant, librarian, transport staff, and other authorized roles.
- In-app notifications, announcements, email and SMS provider settings, delivery logs, retries, templates, and opt-out rules.
- Parent-teacher messaging with moderation/retention controls, support ticketing, and feedback.
- Mobile-responsive UI and future PWA/mobile app support.

## G. Internationalization
- Complete translation dictionaries for every visible label, validation message, email, report, and notification; no mixed-language UI.
- Locale-aware number/date/time formatting, school timezone, country dialing codes, currency and tax settings.
- Configurable grading systems and academic calendars by region.
- RTL support where applicable and accessible keyboard/screen-reader behavior.

## H. Security, reliability, and release gates
- Strict server-side tenant scoping for every read/write, join, export, report, and background job.
- Cross-tenant negative tests for every role and every module; never trust school_id supplied by the browser.
- Password hashing, secure session/token handling, rate limits, input validation, CSRF protections where applicable, secure headers, secrets management, and least-privilege access.
- Audit trail for sensitive changes; log redaction; dependency/security scanning.
- Database migrations, backups, restore drills, monitoring, alerting, health checks, and disaster recovery.
- Automated unit/integration/e2e tests, accessibility checks, performance checks, staging sign-off, and production rollback plan.

## Current implementation notes
- Existing product remains primarily a single-school app with a SaaS schema foundation.
- A fail-closed guard blocks non-legacy school data access until all routes are tenant-scoped.
- School settings now use school_id-aware storage keys, and platform branding has a separate platform_settings table.
- Signup, approval, full subscription lifecycle, full translations, persistent object storage, and complete route-by-route tenant isolation remain release blockers.
