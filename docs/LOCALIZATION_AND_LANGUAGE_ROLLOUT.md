# Localization and Language Rollout Plan

Status: planned; this document does not mean that every language is implemented yet.

## Product goal

The school management SaaS must never show a mixed-language interface after a language is selected. Translation must cover navigation, forms, buttons, validation and API errors, dashboards, reports, receipts, notifications, email/SMS templates, and empty/loading states. User-generated school content should not be translated automatically.

## Launch sequence

### Phase 1 — launch languages
- `bn` — Bengali (Bangladesh); default for the current Bangladesh-first deployment.
- `en` — English; international fallback and first secondary launch language.

### Phase 2 — high-priority international languages
- `ar` — Arabic; full right-to-left (RTL) layout support.
- `hi` — Hindi.
- `ur` — Urdu; full right-to-left (RTL) layout support.
- `fr` — French.
- `es` — Spanish.

### Phase 3 — additional regional coverage
- `id` — Indonesian.
- `ms` — Malay.

## Required behavior

1. Store the school's default locale separately from each user's preferred display locale.
2. Apply a selected locale consistently across all pages and modules; do not mix hard-coded Bengali/English strings with translated labels.
3. Use translation keys and reviewed locale dictionaries rather than scattering conditional language checks throughout UI code.
4. Use locale-aware formatting for dates, numbers, currency, and plural forms; use the school's configured timezone and currency for school records.
5. Set document language and direction (`ltr`/`rtl`) from the active locale. RTL must be tested for navigation, forms, tables, charts, receipts, and mixed Latin identifiers.
6. Translate server validation/error messages and generated emails/SMS, not just the browser UI.
7. Keep student names, school-entered content, addresses, and other user-provided data unchanged unless a user explicitly enters a translation.
8. Add automated coverage that switches each supported locale and checks key screens for missing translation keys and mixed-language regressions.
9. Do not advertise a locale as supported until all critical screens, reports, and communication templates have been reviewed by a fluent reviewer.

## Release gates

- Bengali and English dictionaries cover every critical screen.
- No missing-key fallback on authentication, student records, attendance, fees, exams/results, settings, reports, and super-admin screens.
- Arabic and Urdu pass RTL layout tests before they are enabled for customers.
- Language preference persists correctly after login and across sessions.
- Locale changes never alter stored academic data, money amounts, or dates; they only affect presentation.
