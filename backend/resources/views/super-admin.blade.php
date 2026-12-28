<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title id="page-title">School SaaS · Super Admin</title>
<style>
:root{color-scheme:light;--ink:#172033;--muted:#667085;--line:#e5e9f0;--bg:#f5f7fb;--brand:#3659d9;--green:#087443;--red:#b42318}
*{box-sizing:border-box}body{margin:0;background:var(--bg);font:15px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink)}button,input,select,textarea{font:inherit}button{cursor:pointer;border:0;border-radius:10px;padding:10px 14px;font-weight:650}.primary{background:var(--brand);color:#fff}.secondary{background:#eef2ff;color:#2947b8}.danger{background:#fff0ef;color:var(--red)}.muted{color:var(--muted)}.shell{max-width:1160px;margin:auto;padding:24px}.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px}.brand{display:flex;gap:12px;align-items:center}.mark{width:42px;height:42px;border-radius:13px;background:#e5eaff;color:var(--brand);display:grid;place-items:center;font-weight:900;font-size:19px}.card{background:white;border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:0 4px 20px #16213b06}.login{max-width:430px;margin:8vh auto}.field{display:grid;gap:6px;margin:14px 0}.field label{font-weight:650;font-size:13px}.field input{width:100%;border:1px solid #d5dbe6;border-radius:10px;padding:12px;outline-color:var(--brand)}#school-search,#school-status-filter{border:1px solid #d5dbe6;border-radius:9px;padding:10px;min-width:140px;background:#fff}h1,h2,p{margin-top:0}h1{font-size:25px;margin-bottom:3px}h2{font-size:18px}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0}.stat .number{font-size:28px;font-weight:800;margin-top:6px}.section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:700px}th,td{text-align:left;padding:13px 12px;border-bottom:1px solid var(--line);vertical-align:middle}th{color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.04em}td small{display:block;color:var(--muted);margin-top:3px}.pill{display:inline-block;padding:4px 9px;border-radius:99px;background:#fff3d6;color:#875600;font-size:12px;font-weight:700}.actions{display:flex;gap:8px;flex-wrap:wrap}.notice{padding:11px 13px;border-radius:10px;margin:12px 0;background:#eef2ff;color:#2947b8}.notice.error{background:#fff0ef;color:var(--red)}.notice:empty{display:none}.settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px}.divider{height:1px;background:var(--line);margin:22px 0}.field select,.field textarea{width:100%;border:1px solid #d5dbe6;border-radius:10px;padding:12px;background:#fff;outline-color:var(--brand)}.actions label{font-size:13px}.actions input[type=checkbox]{width:auto}.table-wrap input,.table-wrap select{max-width:220px;border:1px solid #d5dbe6;border-radius:8px;padding:8px}.table-wrap textarea{min-width:180px;border:1px solid #d5dbe6;border-radius:8px;padding:8px}.hidden{display:none!important}.empty{text-align:center;padding:38px;color:var(--muted)}@media(max-width:650px){.shell{padding:14px}.top{align-items:flex-start}.stats,.settings-grid{grid-template-columns:1fr}.card{padding:16px}.section-head{align-items:flex-start;flex-direction:column}h1{font-size:22px}.actions{align-items:stretch}.actions button{flex:1}}
</style>
</head>
<body>
<div class="shell">
<header class="top"><div class="brand"><div class="mark" id="platform-mark">S</div><div><strong id="platform-brand-name">School SaaS</strong><div class="muted" style="font-size:12px">Platform administration</div></div></div><div class="actions"><select id="admin-language" aria-label="Language" style="border:1px solid #d5dbe6;border-radius:9px;padding:9px;background:#fff"><option value="en">English</option><option value="bn">বাংলা</option></select><button id="logout" class="secondary hidden">Log out</button></div></header>
<section id="login-card" class="card login">
<h1>Super Admin</h1><p class="muted">Sign in to review school registrations and subscriptions.</p>
<form id="login-form"><div class="field"><label for="email">Admin email</label><input id="email" type="email" autocomplete="username" required></div><div class="field"><label for="password">Password</label><input id="password" type="password" autocomplete="current-password" required></div><button class="primary" type="submit" style="width:100%">Sign in</button></form>
<div id="login-message" class="notice" role="status"></div>
<p style="font-size:13px"><a href="/password/forgot">Forgot password?</a></p>
<p class="muted" style="font-size:12px;margin:16px 0 0">Admin credentials must be configured securely on the server. Do not use a public or shared password.</p>
</section>
<main id="dashboard" class="hidden">
<div class="section-head"><div><h1>Platform overview</h1><p class="muted">Review new schools and control access without deleting school records.</p></div><button id="refresh" class="secondary">Refresh list</button></div>
<div class="stats">
<div class="card stat"><div class="muted">Pending schools</div><div id="pending-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Active schools</div><div id="active-count" class="number">—</div><small class="muted">Currently approved</small></div>
<div class="card stat"><div class="muted">Suspended schools</div><div id="suspended-count" class="number">—</div><small class="muted">Records are retained</small></div>
<div class="card stat"><div class="muted">Rejected registrations</div><div id="rejected-count" class="number">—</div><small class="muted">Rejected records are retained</small></div>
<div class="card stat"><div class="muted">Trial subscriptions</div><div id="trial-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Expiring in 7 days</div><div id="expiring-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Pending payments</div><div id="pending-payment-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Open support tickets</div><div id="open-ticket-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Security alerts</div><div id="open-alert-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Verification pending</div><div id="pending-verification-count" class="number">—</div></div>
</div>
<section class="card"><div class="section-head"><div><h2 style="margin-bottom:3px">School registrations & access</h2><div class="muted">Approve pending schools, or suspend active access without deleting records.</div></div><div class="actions"><input id="school-search" placeholder="Search school or email"><select id="school-status-filter"><option value="">All statuses</option><option value="pending">Pending</option><option value="active">Active</option><option value="suspended">Suspended</option><option value="rejected">Rejected</option></select><button id="search-schools" class="secondary">Search</button></div></div><div id="message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Owner / Email</th><th>Plan</th><th>Requested</th><th>Actions</th></tr></thead><tbody id="school-rows"></tbody></table></div><div id="empty" class="empty hidden">No pending registrations found.</div></section>
<section class="card" style="margin-top:16px"><div class="section-head"><div><h2 style="margin-bottom:3px">Subscription plans</h2><div class="muted">Create plans, edit module limits and set country-specific prices.</div></div></div>
<form id="plan-create-form"><div class="settings-grid">
<div class="field"><label for="new-plan-name">Plan name</label><input id="new-plan-name" required maxlength="80"></div>
<div class="field"><label for="new-plan-code">Plan code</label><input id="new-plan-code" required maxlength="40" pattern="[A-Za-z0-9_-]+"></div>
<div class="field"><label for="new-plan-price">Base monthly price</label><input id="new-plan-price" type="number" min="0" step="0.01" required></div>
<div class="field"><label for="new-plan-currency">Base currency</label><input id="new-plan-currency" value="BDT" minlength="3" maxlength="3" required></div>
<div class="field"><label for="new-plan-limit">Student limit (blank = unlimited)</label><input id="new-plan-limit" type="number" min="1" step="1"></div>
<div class="field"><label for="new-plan-features">Features (comma separated)</label><input id="new-plan-features" placeholder="students,classes,attendance,exams,results,fees,library,inventory" required></div>
</div><div class="field"><label for="new-plan-country-prices">Country price overrides (JSON, optional)</label><textarea id="new-plan-country-prices" rows="2" placeholder='{"US":{"monthly_price":4.99,"currency":"USD"},"GB":{"monthly_price":3.99,"currency":"GBP"}}'></textarea></div><button class="primary" type="submit">Create plan</button><div id="plan-message" class="notice" role="status"></div></form>
<div class="table-wrap"><table><thead><tr><th>Plan</th><th>Base price</th><th>Student limit</th><th>Features / country prices</th><th>Availability</th><th>Actions</th></tr></thead><tbody id="plan-rows"></tbody></table></div></section>
<section class="card" style="margin-top:16px"><div class="section-head"><div><h2 style="margin-bottom:3px">Subscription payment requests</h2><div class="muted">Verify the transaction reference outside this dashboard before approving.</div></div></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Plan</th><th>Payment</th><th>Reference</th><th>Submitted</th><th>Review</th></tr></thead><tbody id="payment-rows"></tbody></table></div><div id="payment-empty" class="empty hidden">No pending payment requests.</div></section>

<section class="card" style="margin-top:16px" id="invoices-card">
<div class="section-head"><div><h2>Subscription renewal invoices</h2><div class="muted">Invoices are generated with school renewal payment requests and marked paid only after admin approval.</div></div><button id="reload-invoices" class="secondary">Refresh invoices</button></div>
<div id="invoice-message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>School / plan</th><th>Amount</th><th>Status</th><th>Due date</th><th>Actions</th></tr></thead><tbody id="invoice-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="platform-settings-card">
<div class="section-head"><div><h2>Platform settings & branding</h2><div class="muted">Manage product identity, support contact, localization defaults and payment options.</div></div><button id="load-settings" class="secondary">Reload settings</button></div>
<form id="settings-form">
<div class="settings-grid">
<div class="field"><label for="setting-product-name">Product name</label><input id="setting-product-name" required maxlength="80"></div>
<div class="field"><label for="setting-company-name">Company / brand name</label><input id="setting-company-name" required maxlength="120"></div>
<div class="field"><label for="setting-support-email">Support email</label><input id="setting-support-email" type="email" maxlength="254"></div>
<div class="field"><label for="setting-whatsapp">WhatsApp support</label><input id="setting-whatsapp" type="tel" maxlength="32" placeholder="+8801XXXXXXXXX"></div>
<div class="field"><label for="setting-locale">Default language</label><select id="setting-locale"><option value="en">English</option><option value="bn">বাংলা</option></select></div>
<div class="field"><label for="setting-currency">Default currency</label><input id="setting-currency" maxlength="3" minlength="3" value="BDT"></div>
<div class="field"><label for="setting-vat">VAT rate (%)</label><input id="setting-vat" type="number" min="0" max="100" step="0.01" value="0"></div>
<div class="field"><label for="setting-country-vat-rates">Country VAT overrides (ISO country code to rate %, JSON)</label><textarea id="setting-country-vat-rates" rows="3" placeholder='{"US":5,"GB":20}'></textarea><small class="muted">Overrides the default VAT rate for matching school countries. Confirm applicable tax rules before configuring rates.</small></div>
<div class="field"><label for="setting-bkash-number">bKash payment / merchant number</label><input id="setting-bkash-number" maxlength="32" placeholder="01XXXXXXXXX"></div>
<div class="field"><label for="setting-color">Primary brand color</label><input id="setting-color" type="color" value="#3659d9"></div>
<div class="field"><label for="setting-tagline">Tagline</label><input id="setting-tagline" maxlength="160"></div>
</div>
<div class="field"><label for="setting-footer">Footer text</label><textarea id="setting-footer" rows="2" maxlength="300"></textarea></div>
<div class="field"><label for="setting-bank-instructions">Bank transfer instructions</label><textarea id="setting-bank-instructions" rows="3" maxlength="2000" placeholder="Bank name, account details and transfer reference instructions"></textarea></div>
<div class="actions" style="margin:12px 0"><label><input id="setting-maintenance" type="checkbox" style="width:auto;margin-right:6px"> Maintenance mode</label><label><input id="setting-bkash" type="checkbox" style="width:auto;margin-right:6px"> bKash transfer</label><label><input id="setting-bank" type="checkbox" style="width:auto;margin-right:6px"> Bank transfer</label><label><input id="setting-nagad" type="checkbox" style="width:auto;margin-right:6px"> Nagad (manual)</label></div>
<div class="notice" id="settings-message" role="status"></div><button class="primary" type="submit">Save platform settings</button>
</form>
<div class="divider"></div><h3>Website assets</h3><p class="muted">Logo, favicon and banner are separate files. Images are stored in the public storage disk; enable the Laravel storage link in deployment setup.</p>
<form id="branding-form"><div class="settings-grid">
<div class="field"><label for="brand-logo">Platform logo (PNG/JPG/WebP, max 2 MB)</label><input id="brand-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"></div>
<div class="field"><label for="brand-favicon">Favicon (max 256 KB)</label><input id="brand-favicon" name="favicon" type="file" accept="image/png,image/jpeg,image/webp"></div>
<div class="field"><label for="brand-banner">Homepage banner (max 5 MB)</label><input id="brand-banner" name="banner" type="file" accept="image/png,image/jpeg,image/webp"></div>
</div><button class="secondary" type="submit">Upload selected assets</button><div id="branding-message" class="notice" role="status"></div></form>
<div id="branding-preview" class="actions"></div>
</section>

<section class="card" style="margin-top:16px" id="coupons-card">
<div class="section-head"><div><h2>Coupons & discounts</h2><div class="muted">Create fixed or percentage discounts for subscription renewals.</div></div><button id="reload-coupons" class="secondary">Refresh</button></div>
<form id="coupon-form"><div class="settings-grid">
<div class="field"><label for="coupon-code">Coupon code</label><input id="coupon-code" required minlength="3" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_-]*"></div>
<div class="field"><label for="coupon-description">Description</label><input id="coupon-description" maxlength="500"></div>
<div class="field"><label for="coupon-type">Discount type</label><select id="coupon-type"><option value="percent">Percentage</option><option value="fixed">Fixed amount</option></select></div>
<div class="field"><label for="coupon-value">Discount value</label><input id="coupon-value" type="number" min="0.01" max="10000000" step="0.01" value="10" required></div>
<div class="field"><label for="coupon-currency">Currency</label><select id="coupon-currency"><option value="BDT">BDT</option><option value="USD">USD</option></select></div>
<div class="field"><label for="coupon-limit">Maximum redemptions (blank = unlimited)</label><input id="coupon-limit" type="number" min="1" step="1"></div>
<div class="field"><label for="coupon-start">Starts at (optional)</label><input id="coupon-start" type="datetime-local"></div>
<div class="field"><label for="coupon-end">Ends at (optional)</label><input id="coupon-end" type="datetime-local"></div>
</div><button class="primary" type="submit">Create coupon</button><div id="coupon-message" class="notice" role="status"></div></form>
<div class="table-wrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Usage</th><th>Validity</th><th>Status</th><th>Actions</th></tr></thead><tbody id="coupon-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="support-card">
<div class="section-head"><div><h2>School support tickets</h2><div class="muted">Reply to school owners, assign tickets and update their status.</div></div><button id="reload-tickets" class="secondary">Refresh</button></div>
<div class="field"><label for="ticket-status-filter">Filter status</label><select id="ticket-status-filter"><option value="">All</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="waiting_customer">Waiting for school</option><option value="resolved">Resolved</option><option value="closed">Closed</option></select></div>
<div id="ticket-message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>Ticket / School</th><th>Request</th><th>Priority / status</th><th>Reply / action</th></tr></thead><tbody id="ticket-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="alerts-card">
<div class="section-head"><div><h2>Security alerts</h2><div class="muted">Investigate and close security or account-risk alerts.</div></div><button id="reload-alerts" class="secondary">Refresh</button></div>
<div id="alert-message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>Severity</th><th>School</th><th>Alert</th><th>Status</th><th>Actions</th></tr></thead><tbody id="alert-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="verification-card">
<div class="section-head"><div><h2>School identity verification</h2><div class="muted">Review school registration references manually; do not treat submitted references as independently verified documents.</div></div><button id="reload-verification" class="secondary">Refresh</button></div>
<div id="verification-message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Verification type</th><th>Reference</th><th>Status</th><th>Review</th></tr></thead><tbody id="verification-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="reports-card">
<div class="section-head"><div><h2>Platform reports</h2><div class="muted">School growth, subscription health, renewals and manually verified revenue.</div></div><button id="reload-reports" class="secondary">Refresh reports</button></div>
<div class="settings-grid"><div class="stat"><div class="muted">Total schools</div><div id="report-total-schools" class="number">—</div></div><div class="stat"><div class="muted">Trial subscriptions</div><div id="report-trials" class="number">—</div></div><div class="stat"><div class="muted">Active subscriptions</div><div id="report-active-subs" class="number">—</div></div><div class="stat"><div class="muted">Expiring in 7 days</div><div id="report-expiring" class="number">—</div></div><div class="stat"><div class="muted">Approved payments (selected range)</div><div id="report-payments" class="number">—</div></div></div>
<h3>Recent registrations</h3><div class="table-wrap"><table><thead><tr><th>School</th><th>Email</th><th>Country</th><th>Status</th><th>Registered</th></tr></thead><tbody id="report-registration-rows"></tbody></table></div>
<h3 style="margin-top:20px">Subscriptions expiring within 7 days</h3><div class="table-wrap"><table><thead><tr><th>School</th><th>Plan</th><th>Current status</th><th>Expires</th></tr></thead><tbody id="report-expiring-rows"></tbody></table></div>
<h3 style="margin-top:20px">Pending payment requests</h3><div class="table-wrap"><table><thead><tr><th>School</th><th>Plan</th><th>Amount</th><th>Reference</th></tr></thead><tbody id="report-pending-payment-rows"></tbody></table></div>
</section>

<section class="card" style="margin-top:16px" id="audit-card">
<div class="section-head"><div><h2>Platform audit log</h2><div class="muted">Review administrative changes with actor, target and timestamp.</div></div><button id="reload-audit" class="secondary">Refresh log</button></div>
<div id="audit-message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th><th>Metadata</th></tr></thead><tbody id="audit-rows"></tbody></table></div>
</section>
</main>
</div>
<script>
(function(){
const loginCard=document.getElementById('login-card'),dashboard=document.getElementById('dashboard'),logout=document.getElementById('logout');
const tokenKey='schoolSaasSuperAdminToken';let token=sessionStorage.getItem(tokenKey)||'',platformPlans=[];
let adminLang='en';
const adminTranslations={
'Platform administration':'প্ল্যাটফর্ম পরিচালনা','Log out':'লগআউট','Super Admin':'সুপার অ্যাডমিন',
'Sign in to review school registrations and subscriptions.':'স্কুল নিবন্ধন ও সাবস্ক্রিপশন পর্যালোচনা করতে লগইন করুন।',
'Admin email':'অ্যাডমিন ইমেইল','Password':'পাসওয়ার্ড','Sign in':'লগইন',
'Admin credentials must be configured securely on the server. Do not use a public or shared password.':'অ্যাডমিনের লগইন তথ্য সার্ভারে নিরাপদভাবে সেট করতে হবে। সবার ব্যবহারের পাসওয়ার্ড ব্যবহার করবেন না।',
'Platform overview':'প্ল্যাটফর্মের সারসংক্ষেপ','Review new schools and control access without deleting school records.':'নতুন স্কুল পর্যালোচনা করুন এবং রেকর্ড মুছে না ফেলে অ্যাক্সেস নিয়ন্ত্রণ করুন।',
'Refresh list':'তালিকা রিফ্রেশ','Pending schools':'অনুমোদনের অপেক্ষায়','Active schools':'সক্রিয় স্কুল','Currently approved':'বর্তমানে অনুমোদিত',
'Suspended schools':'স্থগিত স্কুল','Records are retained':'রেকর্ড সংরক্ষিত থাকে','Trial subscriptions':'ট্রায়াল সাবস্ক্রিপশন',
'Expiring in 7 days':'৭ দিনের মধ্যে মেয়াদ শেষ','Pending payments':'পেমেন্ট অনুমোদনের অপেক্ষায়','Open support tickets':'খোলা সাপোর্ট টিকিট',
'Security alerts':'নিরাপত্তা সতর্কতা','Verification pending':'যাচাইয়ের অপেক্ষায়','School registrations & access':'স্কুল নিবন্ধন ও অ্যাক্সেস',
'Approve pending schools, or suspend active access without deleting records.':'অপেক্ষমাণ স্কুল অনুমোদন করুন, অথবা রেকর্ড না মুছে অ্যাক্সেস স্থগিত করুন।',
'Search school or email':'স্কুল বা ইমেইল খুঁজুন','All statuses':'সব অবস্থা','Pending':'অপেক্ষমাণ','Active':'সক্রিয়','Suspended':'স্থগিত',
'Search':'খুঁজুন','No pending registrations found.':'কোনো অপেক্ষমাণ নিবন্ধন পাওয়া যায়নি।','Subscription plans':'সাবস্ক্রিপশন প্ল্যান',
'Create plans, edit module limits and set country-specific prices.':'প্ল্যান তৈরি করুন, মডিউলের সীমা পরিবর্তন করুন এবং দেশভিত্তিক মূল্য নির্ধারণ করুন।',
'Plan name':'প্ল্যানের নাম','Plan code':'প্ল্যান কোড','Base monthly price':'মূল মাসিক মূল্য','Base currency':'মূল মুদ্রা',
'Student limit (blank = unlimited)':'শিক্ষার্থী সীমা (ফাঁকা রাখলে সীমাহীন)','Create plan':'প্ল্যান তৈরি করুন',
'Approve':'অনুমোদন','Rejected registrations':'প্রত্যাখ্যাত নিবন্ধন','Rejected records are retained':'প্রত্যাখ্যাত রেকর্ড সংরক্ষিত থাকবে','Rejected':'প্রত্যাখ্যাত','Reject':'প্রত্যাখ্যান','Reject / suspend':'প্রত্যাখ্যান / স্থগিত','Manage subscription':'সাবস্ক্রিপশন পরিচালনা','Suspend':'স্থগিত করুন',
'No phone provided':'ফোন নম্বর দেওয়া হয়নি','No plan':'কোনো প্ল্যান নেই','School':'স্কুল','Owner / Email':'মালিক / ইমেইল',
'Plan':'প্ল্যান','Requested':'নিবন্ধনের তারিখ','Actions':'কাজ','Loading schools…':'স্কুলের তথ্য লোড হচ্ছে…',
'Loading…':'লোড হচ্ছে…','Request failed':'অনুরোধ ব্যর্থ হয়েছে','Invoice:':'ইনভয়েস:','Coupon:':'কুপন:',
'Discount:':'ছাড়:','VAT:':'ভ্যাট:','Approve payment':'পেমেন্ট অনুমোদন','Reject payment':'পেমেন্ট প্রত্যাখ্যান',
'Payment requests':'পেমেন্ট অনুরোধ','Subscription payments':'সাবস্ক্রিপশন পেমেন্ট','Support tickets':'সাপোর্ট টিকিট',
'Branding and platform settings':'ব্র্যান্ডিং ও প্ল্যাটফর্ম সেটিংস','Save settings':'সেটিংস সংরক্ষণ','Settings saved.':'সেটিংস সংরক্ষণ করা হয়েছে।',
'No records found.':'কোনো রেকর্ড পাওয়া যায়নি।','General':'সাধারণ','Billing':'বিলিং','Technical':'প্রযুক্তিগত',
'Account':'অ্যাকাউন্ট','Feature request':'নতুন ফিচারের অনুরোধ','Normal':'স্বাভাবিক','Low':'কম','High':'উচ্চ','Urgent':'জরুরি',
'Features (comma separated)':'ফিচার (কমা দিয়ে আলাদা করুন)',
'Country price overrides (JSON, optional)':'দেশভিত্তিক মূল্য (ঐচ্ছিক JSON)',
'Base price':'মূল্য','Student limit':'শিক্ষার্থী সীমা','Features / country prices':'ফিচার / দেশভিত্তিক মূল্য','Availability':'প্রাপ্যতা',
'Subscription payment requests':'সাবস্ক্রিপশন পেমেন্ট অনুরোধ',
'Verify the transaction reference outside this dashboard before approving.':'অনুমোদনের আগে ড্যাশবোর্ডের বাইরে লেনদেনের রেফারেন্স যাচাই করুন।',
'Payment':'পেমেন্ট','Reference':'রেফারেন্স','Submitted':'জমা হয়েছে','Review':'পর্যালোচনা',
'No pending payment requests.':'কোনো অপেক্ষমাণ পেমেন্ট অনুরোধ নেই।',
'Subscription renewal invoices':'সাবস্ক্রিপশন নবায়নের ইনভয়েস',
'Invoices are generated with school renewal payment requests and marked paid only after admin approval.':'স্কুলের নবায়ন পেমেন্ট অনুরোধের সঙ্গে ইনভয়েস তৈরি হয় এবং অ্যাডমিন অনুমোদনের পরই পরিশোধিত হিসেবে চিহ্নিত হয়।',
'Refresh invoices':'ইনভয়েস রিফ্রেশ','Invoice':'ইনভয়েস','School / plan':'স্কুল / প্ল্যান','Amount':'পরিমাণ','Due date':'পরিশোধের শেষ তারিখ',
'Platform settings & branding':'প্ল্যাটফর্ম সেটিংস ও ব্র্যান্ডিং',
'Manage product identity, support contact, localization defaults and payment options.':'প্রোডাক্ট পরিচিতি, সাপোর্ট যোগাযোগ, ভাষা/মুদ্রার ডিফল্ট এবং পেমেন্টের বিকল্প পরিচালনা করুন।',
'Reload settings':'সেটিংস আবার লোড করুন','Product name':'প্রোডাক্টের নাম','Company / brand name':'কোম্পানি / ব্র্যান্ডের নাম',
'Support email':'সাপোর্ট ইমেইল','WhatsApp support':'হোয়াটসঅ্যাপ সাপোর্ট','Default language':'ডিফল্ট ভাষা',
'Default currency':'ডিফল্ট মুদ্রা','VAT rate (%)':'ভ্যাটের হার (%)','Country VAT overrides (ISO country code to rate %, JSON)':'দেশভিত্তিক ভ্যাট (ISO দেশ কোড ও হার, JSON)',
'Overrides the default VAT rate for matching school countries. Confirm applicable tax rules before configuring rates.':'মিলে যাওয়া দেশের স্কুলের জন্য ডিফল্ট ভ্যাটের হার বদলাবে। হার সেট করার আগে প্রযোজ্য করনীতি যাচাই করুন।',
'bKash payment / merchant number':'বিকাশ পেমেন্ট / মার্চেন্ট নম্বর','Primary brand color':'প্রধান ব্র্যান্ড রং','Tagline':'ট্যাগলাইন',
'Footer text':'ফুটারের লেখা','Bank transfer instructions':'ব্যাংক ট্রান্সফারের নির্দেশনা','Maintenance mode':'মেইনটেন্যান্স মোড',
'bKash transfer':'বিকাশ ট্রান্সফার','Bank transfer':'ব্যাংক ট্রান্সফার','Nagad (manual)':'নগদ (ম্যানুয়াল)',
'Save platform settings':'প্ল্যাটফর্ম সেটিংস সংরক্ষণ','Website assets':'ওয়েবসাইটের অ্যাসেট',
'Logo, favicon and banner are separate files. Images are stored in the public storage disk; enable the Laravel storage link in deployment setup.':'লোগো, ফ্যাভিকন ও ব্যানার আলাদা ফাইল। ছবি পাবলিক স্টোরেজে রাখা হয়; ডেপ্লয় করার সময় Laravel storage link চালু করুন।',
'Platform logo (PNG/JPG/WebP, max 2 MB)':'প্ল্যাটফর্ম লোগো (PNG/JPG/WebP, সর্বোচ্চ ২ MB)',
'Favicon (max 256 KB)':'ফ্যাভিকন (সর্বোচ্চ ২৫৬ KB)','Homepage banner (max 5 MB)':'হোমপেজ ব্যানার (সর্বোচ্চ ৫ MB)',
'Upload selected assets':'নির্বাচিত অ্যাসেট আপলোড করুন','Coupons & discounts':'কুপন ও ছাড়',
'Create fixed or percentage discounts for subscription renewals.':'সাবস্ক্রিপশন নবায়নের জন্য নির্দিষ্ট অঙ্ক বা শতাংশভিত্তিক ছাড় তৈরি করুন।',
'Coupon code':'কুপন কোড','Description':'বিবরণ','Discount type':'ছাড়ের ধরন','Percentage':'শতাংশ',
'Fixed amount':'নির্দিষ্ট অঙ্ক','Discount value':'ছাড়ের পরিমাণ','Currency':'মুদ্রা',
'Maximum redemptions (blank = unlimited)':'সর্বোচ্চ ব্যবহার (ফাঁকা রাখলে সীমাহীন)','Starts at (optional)':'শুরুর সময় (ঐচ্ছিক)',
'Ends at (optional)':'শেষের সময় (ঐচ্ছিক)','Code':'কোড','Discount':'ছাড়','Usage':'ব্যবহার',
'Validity':'কার্যকারিতা','Status':'অবস্থা','School support tickets':'স্কুলের সাপোর্ট টিকিট',
'Reply to school owners, assign tickets and update their status.':'স্কুল মালিকদের উত্তর দিন, টিকিট বরাদ্দ করুন এবং অবস্থা হালনাগাদ করুন।',
'Filter status':'অবস্থা ফিল্টার','All':'সব','In progress':'চলমান','Waiting for school':'স্কুলের উত্তরের অপেক্ষায়',
'Resolved':'সমাধান হয়েছে','Closed':'বন্ধ','Ticket / School':'টিকিট / স্কুল','Request':'অনুরোধ',
'Priority / status':'অগ্রাধিকার / অবস্থা','Reply / action':'উত্তর / কাজ','Investigate and close security or account-risk alerts.':'নিরাপত্তা বা অ্যাকাউন্ট ঝুঁকির সতর্কতা যাচাই করে বন্ধ করুন।',
'Severity':'গুরুত্ব','Alert':'সতর্কতা','School identity verification':'স্কুল পরিচয় যাচাই',
'Review school registration references manually; do not treat submitted references as independently verified documents.':'স্কুল নিবন্ধনের রেফারেন্স ম্যানুয়ালি যাচাই করুন; জমা দেওয়া রেফারেন্সকে স্বাধীনভাবে যাচাইকৃত নথি হিসেবে ধরবেন না।',
'Verification type':'যাচাইয়ের ধরন','Platform reports':'প্ল্যাটফর্ম রিপোর্ট',
'School growth, subscription health, renewals and manually verified revenue.':'স্কুলের বৃদ্ধি, সাবস্ক্রিপশনের অবস্থা, নবায়ন এবং ম্যানুয়ালি যাচাইকৃত আয়।',
'Refresh reports':'রিপোর্ট রিফ্রেশ','Total schools':'মোট স্কুল','Active subscriptions':'সক্রিয় সাবস্ক্রিপশন',
'Approved payments (selected range)':'অনুমোদিত পেমেন্ট (নির্বাচিত সময়সীমা)','Recent registrations':'সাম্প্রতিক নিবন্ধন',
'Email':'ইমেইল','Country':'দেশ','Registered':'নিবন্ধনের তারিখ','Subscriptions expiring within 7 days':'৭ দিনের মধ্যে মেয়াদ শেষ হবে এমন সাবস্ক্রিপশন',
'Current status':'বর্তমান অবস্থা','Pending payment requests':'পেমেন্ট অনুমোদনের অপেক্ষায়','Platform audit log':'প্ল্যাটফর্ম অডিট লগ',
'Review administrative changes with actor, target and timestamp.':'অ্যাডমিনের পরিবর্তন, সংশ্লিষ্ট লক্ষ্য ও সময় পর্যালোচনা করুন।',
'Refresh log':'লগ রিফ্রেশ','Time':'সময়','Actor':'কর্তা','Action':'কাজ','Target':'লক্ষ্য','Metadata':'অতিরিক্ত তথ্য',
'Rejected':'প্রত্যাখ্যাত','Paid':'পরিশোধিত','Unpaid':'অপরিশোধিত','Expired':'মেয়াদ শেষ','Trial':'ট্রায়াল',
'No schools found.':'কোনো স্কুল পাওয়া যায়নি।','Settings saved.':'সেটিংস সংরক্ষণ করা হয়েছে।',
'School approved.':'স্কুল অনুমোদিত হয়েছে।','School suspended.':'স্কুল স্থগিত করা হয়েছে।','Payment approved.':'পেমেন্ট অনুমোদিত হয়েছে।',
'Payment rejected.':'পেমেন্ট প্রত্যাখ্যান করা হয়েছে।','Coupon created.':'কুপন তৈরি হয়েছে।','Plan created.':'প্ল্যান তৈরি হয়েছে।',
'Country price overrides must be valid JSON.':'দেশভিত্তিক মূল্য নির্ধারণের JSON সঠিক হতে হবে।',
'Country VAT overrides must be valid JSON.':'দেশভিত্তিক ভ্যাটের JSON সঠিক হতে হবে।',
'Expected a JSON object.':'একটি JSON অবজেক্ট দিতে হবে।',
'Choose at least one image.':'কমপক্ষে একটি ছবি নির্বাচন করুন।',
'This account is not a super-admin account.':'এই অ্যাকাউন্টটি সুপার অ্যাডমিনের নয়।',
'You have been logged out.':'আপনি লগআউট করেছেন।',
'Plan updated.':'প্ল্যান হালনাগাদ হয়েছে।',
'Subscription updated.':'সাবস্ক্রিপশন হালনাগাদ হয়েছে।',
'Updated successfully.':'সফলভাবে হালনাগাদ হয়েছে।',
'Any time':'যেকোনো সময়',
'No expiry':'মেয়াদ নেই',
'Not provided':'দেওয়া হয়নি',
'Delete this unused coupon?':'এই অব্যবহৃত কুপনটি মুছে ফেলবেন?',
'Write a note before marking it internal.':'অভ্যন্তরীণ নোট করার আগে একটি নোট লিখুন।',
'Ticket updated.':'টিকিট হালনাগাদ হয়েছে।',
'Security alert updated.':'নিরাপত্তা সতর্কতা হালনাগাদ হয়েছে।',
'Verification decision saved.':'যাচাইয়ের সিদ্ধান্ত সংরক্ষণ করা হয়েছে।',
'Invoice updated.':'ইনভয়েস হালনাগাদ হয়েছে।',
'Review note (optional):':'পর্যালোচনার নোট (ঐচ্ছিক):',
'Signing in…':'লগইন হচ্ছে…',
'Country price overrides':'দেশভিত্তিক মূল্য নির্ধারণ',
'Country VAT overrides':'দেশভিত্তিক ভ্যাট নির্ধারণ'
};
const originalTextNodes=new WeakMap(),originalAttributes=new WeakMap();
function translateAdminText(raw){
 const value=String(raw??'');
 if(adminLang!=='bn')return raw;
 const trimmed=value.trim();
 if(adminTranslations[trimmed]!==undefined)return String(raw).replace(trimmed,adminTranslations[trimmed]);
 let translated=String(raw);
 for(const [english,bangla] of Object.entries(adminTranslations).filter(([phrase])=>phrase.length>=8&&phrase.includes(' ')).sort((a,b)=>b[0].length-a[0].length))translated=translated.replaceAll(english,bangla);
 return translated;
}
function applyAdminLanguage(root=document.body){
 const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
 while((node=walker.nextNode())){
  if(!originalTextNodes.has(node))originalTextNodes.set(node,node.nodeValue);
  const raw=originalTextNodes.get(node),trimmed=String(raw??'').trim();
  const translated=translateAdminText(raw);
  if(node.nodeValue!==translated)node.nodeValue=translated;
 }
 root.querySelectorAll?.('[placeholder],[title],[aria-label]').forEach(el=>{
  let saved=originalAttributes.get(el);if(!saved){saved={};originalAttributes.set(el,saved)}
  for(const attr of ['placeholder','title','aria-label']){
   if(!el.hasAttribute(attr))continue;
   if(!(attr in saved))saved[attr]=el.getAttribute(attr);
   const raw=saved[attr],trimmed=String(raw??'').trim();
   const translated=adminLang==='bn'&&adminTranslations[trimmed]!==undefined?String(raw).replace(trimmed,adminTranslations[trimmed]):raw;
   if(el.getAttribute(attr)!==translated)el.setAttribute(attr,translated);
  }
 });
}
document.getElementById('admin-language').addEventListener('change',event=>{adminLang=event.target.value;document.documentElement.lang=adminLang;applyAdminLanguage()});
new MutationObserver(records=>{for(const record of records){if(record.target?.nodeType===1)applyAdminLanguage(record.target);else if(record.target?.parentElement)applyAdminLanguage(record.target.parentElement)}}).observe(document.body,{subtree:true,childList:true,characterData:true});

const msg=(id,text,error=false)=>{const el=document.getElementById(id);el.textContent=text||'';el.classList.toggle('error',!!error)};
function showApp(on){loginCard.classList.toggle('hidden',on);dashboard.classList.toggle('hidden',!on);logout.classList.toggle('hidden',!on)}
async function api(path,opts={}){const res=await fetch('/api'+path,{...opts,headers:{'Accept':'application/json',...(opts.body instanceof FormData?{}:{'Content-Type':'application/json'}),...(token?{'Authorization':'Bearer '+token}:{}),...(opts.headers||{})}});let data={};try{data=await res.json()}catch{}if(!res.ok){if(res.status===401){token='';sessionStorage.removeItem(tokenKey);showApp(false)}throw new Error(data.message||'Request failed ('+res.status+')')}return data}
function escapeHtml(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
async function loadSchools(){
msg('message','Loading schools…');document.getElementById('school-rows').innerHTML='';document.getElementById('empty').classList.add('hidden');
try{
const params=new URLSearchParams();const search=document.getElementById('school-search')?.value?.trim();const status=document.getElementById('school-status-filter')?.value;if(search)params.set('search',search);if(status)params.set('status',status);const query=params.toString();const [overview,data]=await Promise.all([api('/super-admin/overview'),api('/super-admin/schools'+(query?'?'+query:''))]);
const schools=data.data?.data||[];
document.getElementById('pending-count').textContent=overview.schools?.pending??0;
document.getElementById('active-count').textContent=overview.schools?.active??0;
document.getElementById('suspended-count').textContent=overview.schools?.suspended??0;document.getElementById('rejected-count').textContent=overview.schools?.rejected??0;document.getElementById('trial-count').textContent=overview.subscriptions?.trial??0;document.getElementById('expiring-count').textContent=overview.subscriptions?.expiring_7_days??0;document.getElementById('pending-payment-count').textContent=overview.subscriptions?.pending_payments??0;document.getElementById('open-ticket-count').textContent=overview.subscriptions?.open_support_tickets??0;document.getElementById('open-alert-count').textContent=overview.subscriptions?.open_security_alerts??0;document.getElementById('pending-verification-count').textContent=overview.subscriptions?.pending_identity_verifications??0;
document.getElementById('school-rows').innerHTML=schools.map(s=>{
const sub=s.subscription||{};
const actions=s.status==='pending'?'<button class="primary" data-action="approve" data-id="'+s.id+'">Approve</button><button class="danger" data-action="reject" data-id="'+s.id+'">Reject</button>':'<button class="secondary" data-action="manage-subscription" data-id="'+s.id+'" data-plan-id="'+(sub.plan?.id||'')+'" data-sub-status="'+(sub.status||s.status)+'">Manage subscription</button>'+(s.status==='active'?'<button class="danger" data-action="suspend" data-id="'+s.id+'">Suspend</button>':'');
return '<tr><td><strong>'+escapeHtml(s.name)+'</strong><small>'+escapeHtml(s.slug)+' · '+escapeHtml(s.country_code||'')+'</small><small>'+escapeHtml(s.status||'pending')+'</small></td><td>'+escapeHtml(s.email)+'<small>'+escapeHtml(s.phone||'No phone provided')+'</small></td><td><span class="pill">'+escapeHtml(sub.plan?.name||'No plan')+'</span><small>'+escapeHtml(sub.status||'pending')+'</small></td><td>'+escapeHtml(new Date(s.created_at).toLocaleDateString())+'</td><td><div class="actions">'+actions+'</div></td></tr>'
}).join('');
document.getElementById('empty').classList.toggle('hidden',schools.length>0);msg('message','');await loadPlans();await loadPaymentRequests();
}catch(e){msg('message',e.message,true)}
}
async function loadPaymentRequests(){try{const data=await api('/super-admin/subscription-payments?status=pending');const rows=data.data||[];document.getElementById('payment-rows').innerHTML=rows.map(p=>'<tr><td><strong>'+escapeHtml(p.school?.name||'')+'</strong><small>'+escapeHtml(p.school?.email||'')+'</small><small>Invoice: '+escapeHtml(p.invoice?.invoice_number||'—')+'</small></td><td>'+escapeHtml(p.plan?.name||'')+'</td><td>'+escapeHtml(p.amount)+' '+escapeHtml(p.currency)+'<small>'+escapeHtml(p.method)+'</small><small>Coupon: '+escapeHtml(p.coupon_code||'—')+' · Discount: '+escapeHtml(p.discount_amount||0)+' · VAT: '+escapeHtml(p.vat_amount||0)+'</small></td><td>'+escapeHtml(p.transaction_reference)+'<small>'+escapeHtml(p.note||'')+'</small></td><td>'+escapeHtml(new Date(p.created_at).toLocaleDateString())+'</td><td><div class="actions"><button class="primary" data-payment-review="approve" data-id="'+p.id+'">Approve</button><button class="danger" data-payment-review="reject" data-id="'+p.id+'">Reject</button></div></td></tr>').join('');document.getElementById('payment-empty').classList.toggle('hidden',rows.length>0);document.getElementById('payment-rows').querySelectorAll('button[data-payment-review]').forEach(b=>b.onclick=async()=>{const decision=b.dataset.paymentReview;if(!confirm('Confirm '+decision+'? Only approve after verifying the transaction reference.'))return;const review_note=prompt('Review note (optional):')||'';b.disabled=true;try{const d=await api('/super-admin/subscription-payments/'+b.dataset.id+'/review',{method:'POST',body:JSON.stringify({decision,review_note})});msg('message',d.message);await loadPaymentRequests();await loadSchools()}catch(e){msg('message',e.message,true)}finally{b.disabled=false}})}catch(e){msg('message',e.message,true)}}
async function loadPlans(){try{const data=await api('/super-admin/plans');const plans=data.data||[];platformPlans=plans;document.getElementById('plan-rows').innerHTML=plans.map(p=>'<tr><td><strong>'+escapeHtml(p.name)+'</strong><small>'+escapeHtml(p.code)+'</small></td><td>'+escapeHtml(p.monthly_price)+' '+escapeHtml(p.currency)+'</td><td>'+escapeHtml(p.student_limit??'Unlimited')+'</td><td>'+escapeHtml((p.features||[]).join(', '))+'<small>Country prices: '+escapeHtml(JSON.stringify(p.country_prices||{}))+'</small></td><td>'+escapeHtml(p.is_active?'Active':'Disabled')+'</td><td><div class="actions"><button class="secondary" data-plan-edit="'+p.id+'">Edit plan</button><button class="danger" data-plan-toggle="'+p.id+'" data-active="'+(p.is_active?'1':'0')+'">'+(p.is_active?'Disable':'Enable')+'</button></div></td></tr>').join('');document.getElementById('plan-rows').querySelectorAll('[data-plan-edit]').forEach(b=>b.onclick=async()=>{const p=platformPlans.find(x=>String(x.id)===b.dataset.planEdit);if(!p)return;const name=prompt('Plan name',p.name);if(name===null)return;const price=prompt('Base monthly price',p.monthly_price);if(price===null||price.trim()===''||!Number.isFinite(Number(price))||Number(price)<0)return;const currency=prompt('Base currency (3 letters)',p.currency);if(currency===null)return;const limit=prompt('Student limit (blank = unlimited)',p.student_limit??'');if(limit===null)return;const features=prompt('Comma-separated features', (p.features||[]).join(','));if(features===null)return;const countryText=prompt('Country price overrides as JSON (blank clears overrides)',JSON.stringify(p.country_prices||{},null,2));if(countryText===null)return;let country_prices=null;try{if(countryText.trim())country_prices=JSON.parse(countryText)}catch{msg('plan-message','Country price overrides must be valid JSON.',true);return}try{await api('/super-admin/plans/'+p.id,{method:'PATCH',body:JSON.stringify({name:name.trim(),monthly_price:Number(price),currency:currency.trim().toUpperCase(),student_limit:limit.trim()?Number(limit):null,features:features.split(',').map(x=>x.trim()).filter(Boolean),country_prices})});msg('plan-message','Plan updated.');await loadPlans()}catch(e){msg('plan-message',e.message,true)}});document.getElementById('plan-rows').querySelectorAll('[data-plan-toggle]').forEach(b=>b.onclick=async()=>{try{await api('/super-admin/plans/'+b.dataset.planToggle,{method:'PATCH',body:JSON.stringify({is_active:b.dataset.active!=='1'})});await loadPlans()}catch(e){msg('plan-message',e.message,true)}})}catch(e){msg('plan-message',e.message,true)}}
document.getElementById('plan-create-form').addEventListener('submit',async e=>{e.preventDefault();const value=id=>document.getElementById(id).value;let country_prices=null;try{if(value('new-plan-country-prices').trim())country_prices=JSON.parse(value('new-plan-country-prices'))}catch{msg('plan-message','Country price overrides must be valid JSON.',true);return}const payload={name:value('new-plan-name').trim(),code:value('new-plan-code').trim().toLowerCase(),monthly_price:Number(value('new-plan-price')),currency:value('new-plan-currency').trim().toUpperCase(),student_limit:value('new-plan-limit').trim()?Number(value('new-plan-limit')):null,features:value('new-plan-features').split(',').map(x=>x.trim()).filter(Boolean),country_prices};try{const d=await api('/super-admin/plans',{method:'POST',body:JSON.stringify(payload)});msg('plan-message','Plan '+d.data.name+' created.');e.target.reset();document.getElementById('new-plan-currency').value='BDT';await loadPlans()}catch(err){msg('plan-message',err.message,true)}});
document.getElementById('login-form').addEventListener('submit',async e=>{e.preventDefault();msg('login-message','Signing in…');try{const d=await api('/login',{method:'POST',body:JSON.stringify({email:document.getElementById('email').value,password:document.getElementById('password').value})});if(d.user?.role!=='super_admin'){token='';throw new Error('This account is not a super-admin account.')}token=d.token;sessionStorage.setItem(tokenKey,token);showApp(true);await loadSchools();await loadPlatformModules()}catch(err){msg('login-message',err.message,true)}});
document.getElementById('refresh').addEventListener('click',loadSchools);
document.getElementById('search-schools').addEventListener('click',loadSchools);
document.getElementById('school-search').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();loadSchools()}});
document.getElementById('school-status-filter').addEventListener('change',loadSchools);
document.getElementById('logout').addEventListener('click',async()=>{try{await api('/logout',{method:'POST'})}catch{}token='';sessionStorage.removeItem(tokenKey);showApp(false);msg('login-message','You have been logged out.')});
document.getElementById('school-rows').addEventListener('click',async e=>{const b=e.target.closest('button[data-action]');if(!b)return;const action=b.dataset.action,id=b.dataset.id;b.disabled=true;try{if(action==='manage-subscription'){const choices=platformPlans.map(p=>p.id+': '+p.name+' ('+p.monthly_price+' '+p.currency+')').join('\n');const planId=prompt('Enter plan ID:\n'+choices,b.dataset.planId||'');if(planId===null)return;const status=prompt('Subscription status: trial, active, suspended, expired',b.dataset.subStatus==='pending_approval'?'trial':(b.dataset.subStatus||'active'));if(status===null)return;const days=prompt('Days to grant (1-365)', '30');if(days===null)return;const note=prompt('Admin note (optional)','')||'';const d=await api('/super-admin/schools/'+id+'/subscription',{method:'PATCH',body:JSON.stringify({plan_id:Number(planId),status:status.trim(),days:Number(days),note})});msg('message',d.message||'Subscription updated.')}else{const verb=action==='approve'?'approve':(action==='reject'?'reject':'suspend');if(!confirm('Are you sure you want to '+verb+' this school?'))return;const d=await api('/super-admin/schools/'+id+'/'+action,{method:'POST',body:'{}'});msg('message',d.message||'Updated successfully.')}await loadSchools();await loadPlatformModules()}catch(err){msg('message',err.message,true)}finally{b.disabled=false}});

async function loadPlatformSettings(){try{const d=await api('/super-admin/settings');const s=d.data||{};document.getElementById('platform-brand-name').textContent=s.product_name||'School SaaS';document.getElementById('platform-mark').textContent=(s.product_name||'S').trim().charAt(0).toUpperCase();if(s.logo_path)document.getElementById('platform-mark').innerHTML='<img src="/storage/'+escapeHtml(s.logo_path)+'" alt="" style="width:100%;height:100%;object-fit:contain;border-radius:8px">';document.getElementById('page-title').textContent=(s.product_name||'School SaaS')+' · Super Admin';if(/^#[0-9a-fA-F]{6}$/.test(s.primary_color||''))document.documentElement.style.setProperty('--brand',s.primary_color);if(s.favicon_path){let link=document.querySelector('link[rel="icon"]');if(!link){link=document.createElement('link');link.rel='icon';document.head.appendChild(link)}link.href='/storage/'+s.favicon_path}document.getElementById('setting-product-name').value=s.product_name||'School SaaS';document.getElementById('setting-company-name').value=s.company_name||'SF-Core';document.getElementById('setting-support-email').value=s.support_email||'';document.getElementById('setting-whatsapp').value=s.whatsapp_support_phone||'';document.getElementById('setting-locale').value=s.default_locale||'en';document.getElementById('setting-currency').value=s.default_currency||'BDT';document.getElementById('setting-vat').value=s.vat_rate??0;document.getElementById('setting-country-vat-rates').value=JSON.stringify(s.country_vat_rates||{},null,2);document.getElementById('setting-bkash-number').value=s.bkash_merchant_number||'';document.getElementById('setting-bank-instructions').value=s.bank_payment_instructions||'';document.getElementById('setting-maintenance').checked=!!s.maintenance_mode;document.getElementById('setting-bkash').checked=s.payment_methods?.bkash!==false;document.getElementById('setting-bank').checked=s.payment_methods?.bank_transfer!==false;document.getElementById('setting-nagad').checked=!!s.payment_methods?.nagad;document.getElementById('setting-color').value=s.primary_color||'#3659d9';document.getElementById('setting-tagline').value=s.tagline||'';document.getElementById('setting-footer').value=s.footer_text||'';document.getElementById('branding-preview').innerHTML=[['logo_path','Platform logo'],['favicon_path','Favicon'],['banner_path','Homepage banner']].filter(([k])=>s[k]).map(([k,label])=>'<div><small>'+escapeHtml(label)+'</small><img style="display:block;max-height:70px;max-width:180px;object-fit:contain;margin-top:5px" src="/storage/'+escapeHtml(s[k])+'" alt="'+escapeHtml(label)+'"></div>').join('');msg('settings-message','')}catch(e){msg('settings-message',e.message,true)}}
async function loadCoupons(){try{const d=await api('/super-admin/coupons');const rows=d.data?.data||[];document.getElementById('coupon-rows').innerHTML=rows.map(x=>'<tr><td><strong>'+escapeHtml(x.code)+'</strong><small>'+escapeHtml(x.description||'')+'</small></td><td>'+escapeHtml(x.discount_value)+(x.discount_type==='percent'?'%':' '+escapeHtml(x.currency))+'</td><td>'+escapeHtml(x.redemption_count)+' / '+escapeHtml(x.max_redemptions??'∞')+'</td><td><small>From: '+escapeHtml(x.starts_at?new Date(x.starts_at).toLocaleDateString():'Any time')+'</small><small>Until: '+escapeHtml(x.ends_at?new Date(x.ends_at).toLocaleDateString():'No expiry')+'</small></td><td>'+escapeHtml(x.is_active?'Active':'Disabled')+'</td><td><div class="actions"><button class="secondary" data-coupon-toggle="'+x.id+'" data-active="'+(x.is_active?'1':'0')+'">'+(x.is_active?'Disable':'Enable')+'</button>'+(Number(x.redemption_count)===0?'<button class="danger" data-coupon-delete="'+x.id+'">Delete</button>':'')+'</div></td></tr>').join('')||'<tr><td colspan="6" class="muted">No coupons created yet.</td></tr>'}catch(e){msg('coupon-message',e.message,true)}}
async function loadTickets(){try{const status=document.getElementById('ticket-status-filter').value;const d=await api('/super-admin/support-tickets'+(status?'?status='+encodeURIComponent(status):''));const rows=d.data?.data||[];document.getElementById('ticket-rows').innerHTML=rows.map(t=>'<tr><td><strong>#'+escapeHtml(t.ticket_number)+' · '+escapeHtml(t.school?.name||'')+'</strong><small>'+escapeHtml(t.school?.email||'')+'</small><small>'+escapeHtml(t.created_at?new Date(t.created_at).toLocaleString():'')+'</small></td><td><strong>'+escapeHtml(t.subject)+'</strong><small>'+escapeHtml(t.category)+' · '+escapeHtml(t.description)+'</small><small>'+((t.messages||[]).slice(-2).map(m=>escapeHtml(m.author_role)+': '+escapeHtml(m.message)).join(' | '))+'</small></td><td><select data-ticket-status="'+t.id+'">'+['open','in_progress','waiting_customer','resolved','closed'].map(s=>'<option value="'+s+'" '+(t.status===s?'selected':'')+'>'+s.replace('_',' ')+'</option>').join('')+'</select><select data-ticket-priority="'+t.id+'">'+['low','normal','high','urgent'].map(s=>'<option value="'+s+'" '+(t.priority===s?'selected':'')+'>'+s+'</option>').join('')+'</select><input data-ticket-assignee="'+t.id+'" value="'+escapeHtml(t.assigned_to||'')+'" placeholder="Assigned to"></td><td><textarea data-ticket-reply="'+t.id+'" rows="2" placeholder="Reply to school owner"></textarea><div class="actions"><button class="primary" data-ticket-save="'+t.id+'">Save / reply</button><label><input type="checkbox" data-ticket-internal="'+t.id+'"> Internal note</label></div></td></tr>').join('')||'<tr><td colspan="4" class="muted">No support tickets found.</td></tr>'}catch(e){msg('ticket-message',e.message,true)}}
async function loadAlerts(){try{const d=await api('/super-admin/security-alerts');const rows=d.data?.data||[];document.getElementById('alert-rows').innerHTML=rows.map(a=>'<tr><td><span class="pill">'+escapeHtml(a.severity)+'</span></td><td>'+escapeHtml(a.school?.name||'Platform-wide')+'</td><td><strong>'+escapeHtml(a.summary)+'</strong><small>'+escapeHtml(a.alert_type)+'</small><small>'+escapeHtml(JSON.stringify(a.details||{}))+'</small></td><td>'+escapeHtml(a.status)+'</td><td><select data-alert-status="'+a.id+'">'+['open','investigating','resolved','dismissed'].filter(s=>s!=='open'||a.status==='open').map(s=>'<option value="'+s+'" '+(a.status===s?'selected':'')+'>'+s+'</option>').join('')+'</select><button class="secondary" data-alert-save="'+a.id+'">Update</button></td></tr>').join('')||'<tr><td colspan="5" class="muted">No security alerts recorded.</td></tr>'}catch(e){msg('alert-message',e.message,true)}}
async function loadVerification(){try{const d=await api('/super-admin/identity-verification');const rows=d.data?.data||[];document.getElementById('verification-rows').innerHTML=rows.map(v=>'<tr><td><strong>'+escapeHtml(v.school?.name||'')+'</strong><small>'+escapeHtml(v.school?.email||'')+'</small></td><td>'+escapeHtml(v.identity_type)+'</td><td>'+escapeHtml(v.reference_code||'Not provided')+'</td><td>'+escapeHtml(v.status)+'</td><td>'+(v.status==='pending'?'<div class="actions"><button class="primary" data-verify="verified" data-id="'+v.id+'">Verify</button><button class="danger" data-verify="rejected" data-id="'+v.id+'">Reject</button></div>':escapeHtml(v.review_note||'Reviewed'))+'</td></tr>').join('')||'<tr><td colspan="5" class="muted">No verification requests submitted.</td></tr>'}catch(e){msg('verification-message',e.message,true)}}
async function loadReports(){try{const d=await api('/super-admin/reports');document.getElementById('report-total-schools').textContent=d.schools?.total??0;document.getElementById('report-trials').textContent=d.subscriptions?.trial??0;document.getElementById('report-active-subs').textContent=d.subscriptions?.active??0;document.getElementById('report-expiring').textContent=d.subscriptions?.expiring_7_days??0;const currencyTotals=(d.payments?.by_currency||[]).map(x=>x.currency+' '+Number(x.total).toFixed(2)).join(', ');document.getElementById('report-payments').textContent=(d.payments?.count??0)+' payments'+(currencyTotals?' · '+currencyTotals:'');document.getElementById('report-registration-rows').innerHTML=(d.recent_registrations||[]).map(s=>'<tr><td>'+escapeHtml(s.name)+'</td><td>'+escapeHtml(s.email)+'</td><td>'+escapeHtml(s.country_code||'')+'</td><td>'+escapeHtml(s.status)+'</td><td>'+escapeHtml(new Date(s.created_at).toLocaleDateString())+'</td></tr>').join('')||'<tr><td colspan="5">No registrations.</td></tr>';document.getElementById('report-expiring-rows').innerHTML=(d.expiring_schools||[]).map(s=>'<tr><td>'+escapeHtml(s.school?.name||'')+'<small>'+escapeHtml(s.school?.email||'')+'</small></td><td>'+escapeHtml(s.plan?.name||'')+'</td><td>'+escapeHtml(s.status)+'</td><td>'+escapeHtml(new Date(s.ends_at||s.trial_ends_at).toLocaleDateString())+'</td></tr>').join('')||'<tr><td colspan="4">No subscriptions expiring soon.</td></tr>';document.getElementById('report-pending-payment-rows').innerHTML=(d.pending_payments||[]).map(p=>'<tr><td>'+escapeHtml(p.school?.name||'')+'<small>'+escapeHtml(p.invoice?.invoice_number||'No invoice')+'</small></td><td>'+escapeHtml(p.plan?.name||'')+'</td><td>'+escapeHtml(p.amount)+' '+escapeHtml(p.currency)+'<small>Discount: '+escapeHtml(p.discount_amount||0)+' · Coupon: '+escapeHtml(p.coupon_code||'—')+'</small></td><td>'+escapeHtml(p.transaction_reference)+'</td></tr>').join('')||'<tr><td colspan="4">No pending payments.</td></tr>'}catch(e){msg('audit-message',e.message,true)}}
async function loadInvoices(){try{const d=await api('/super-admin/renewal-invoices');const rows=d.data?.data||[];document.getElementById('invoice-rows').innerHTML=rows.map(i=>'<tr><td><strong>'+escapeHtml(i.invoice_number)+'</strong><small>'+escapeHtml(i.created_at?new Date(i.created_at).toLocaleDateString():'')+'</small></td><td>'+escapeHtml(i.school?.name||'')+'<small>'+escapeHtml(i.plan?.name||'')+'</small></td><td>'+escapeHtml(i.amount)+' '+escapeHtml(i.currency)+'<small>Discount: '+escapeHtml(i.discount_amount||0)+' · VAT: '+escapeHtml(i.vat_amount||0)+'</small></td><td>'+escapeHtml(i.status)+'</td><td>'+escapeHtml(i.due_at?new Date(i.due_at).toLocaleDateString():'—')+'</td><td>'+(i.status==='issued'?'<button class="danger" data-invoice-action="void" data-invoice-id="'+i.id+'">Void</button>':i.status==='void'?'<button class="secondary" data-invoice-action="issued" data-invoice-id="'+i.id+'">Reissue</button>':'—')+'</td></tr>').join('')||'<tr><td colspan="6" class="muted">No renewal invoices yet. An invoice is created when a school submits a renewal payment request.</td></tr>'}catch(e){msg('invoice-message',e.message,true)}}
async function loadAudit(){try{const d=await api('/super-admin/audit-logs');const rows=d.data?.data||[];document.getElementById('audit-rows').innerHTML=rows.map(a=>'<tr><td>'+escapeHtml(a.created_at?new Date(a.created_at).toLocaleString():'')+'</td><td>'+escapeHtml(a.actor?.name||'System')+'<small>'+escapeHtml(a.actor?.email||'')+'</small></td><td>'+escapeHtml(a.action)+'</td><td>'+escapeHtml(a.target_type||'')+'<small>'+escapeHtml(a.target_id||'')+'</small></td><td>'+escapeHtml(JSON.stringify(a.metadata||{}))+'<small>'+escapeHtml(a.ip_address||'')+'</small></td></tr>').join('')||'<tr><td colspan="5">No audit events recorded yet.</td></tr>'}catch(e){msg('audit-message',e.message,true)}}
async function loadPlatformModules(){await Promise.allSettled([loadPlatformSettings(),loadCoupons(),loadTickets(),loadAlerts(),loadVerification(),loadReports(),loadAudit(),loadInvoices()])}
document.getElementById('settings-form').addEventListener('submit',async e=>{e.preventDefault();let country_vat_rates={};try{const raw=document.getElementById('setting-country-vat-rates').value.trim();country_vat_rates=raw?JSON.parse(raw):{};if(!country_vat_rates||Array.isArray(country_vat_rates)||typeof country_vat_rates!=='object')throw new Error('Expected a JSON object.')}catch(err){msg('settings-message','Country VAT overrides must be valid JSON.',true);return}const payload={product_name:document.getElementById('setting-product-name').value.trim(),company_name:document.getElementById('setting-company-name').value.trim(),support_email:document.getElementById('setting-support-email').value.trim()||null,whatsapp_support_phone:document.getElementById('setting-whatsapp').value.trim()||null,default_locale:document.getElementById('setting-locale').value,default_currency:document.getElementById('setting-currency').value.trim().toUpperCase(),vat_rate:Number(document.getElementById('setting-vat').value),country_vat_rates,bkash_merchant_number:document.getElementById('setting-bkash-number').value.trim()||null,bank_payment_instructions:document.getElementById('setting-bank-instructions').value.trim()||null,maintenance_mode:document.getElementById('setting-maintenance').checked,payment_methods:{bkash:document.getElementById('setting-bkash').checked,bank_transfer:document.getElementById('setting-bank').checked,nagad:document.getElementById('setting-nagad').checked},primary_color:document.getElementById('setting-color').value,tagline:document.getElementById('setting-tagline').value.trim(),footer_text:document.getElementById('setting-footer').value.trim()||null};try{const d=await api('/super-admin/settings',{method:'PATCH',body:JSON.stringify(payload)});msg('settings-message',d.message||'Settings saved.')}catch(err){msg('settings-message',err.message,true)}});
document.getElementById('load-settings').addEventListener('click',loadPlatformSettings);
document.getElementById('branding-form').addEventListener('submit',async e=>{e.preventDefault();const form=new FormData();for(const id of ['brand-logo','brand-favicon','brand-banner']){const input=document.getElementById(id);if(input.files?.[0])form.append(input.name,input.files[0])}if(!form.has('logo')&&!form.has('favicon')&&!form.has('banner')){msg('branding-message','Choose at least one image.',true);return}try{const d=await api('/super-admin/settings/branding',{method:'POST',body:form});msg('branding-message',d.message);document.getElementById('branding-form').reset();await loadPlatformSettings()}catch(err){msg('branding-message',err.message,true)}});
document.getElementById('coupon-form').addEventListener('submit',async e=>{e.preventDefault();const val=id=>document.getElementById(id).value;const payload={code:val('coupon-code').trim().toUpperCase(),description:val('coupon-description').trim()||null,discount_type:val('coupon-type'),discount_value:Number(val('coupon-value')),currency:val('coupon-currency'),max_redemptions:val('coupon-limit')?Number(val('coupon-limit')):null,starts_at:val('coupon-start')?new Date(val('coupon-start')).toISOString():null,ends_at:val('coupon-end')?new Date(val('coupon-end')).toISOString():null};try{const d=await api('/super-admin/coupons',{method:'POST',body:JSON.stringify(payload)});msg('coupon-message','Coupon '+d.data.code+' created.');e.target.reset();document.getElementById('coupon-value').value='10';await loadCoupons()}catch(err){msg('coupon-message',err.message,true)}});
document.getElementById('coupon-rows').addEventListener('click',async e=>{const t=e.target.closest('[data-coupon-toggle]');const del=e.target.closest('[data-coupon-delete]');try{if(t){await api('/super-admin/coupons/'+t.dataset.couponToggle,{method:'PATCH',body:JSON.stringify({is_active:t.dataset.active!=='1'})});await loadCoupons()}else if(del&&confirm('Delete this unused coupon?')){await api('/super-admin/coupons/'+del.dataset.couponDelete,{method:'DELETE'});await loadCoupons()}}catch(err){msg('coupon-message',err.message,true)}});
document.getElementById('reload-coupons').addEventListener('click',loadCoupons);
document.getElementById('reload-tickets').addEventListener('click',loadTickets);
document.getElementById('ticket-status-filter').addEventListener('change',loadTickets);
document.getElementById('ticket-rows').addEventListener('click',async e=>{const b=e.target.closest('[data-ticket-save]');if(!b)return;const id=b.dataset.ticketSave;const reply=document.querySelector('[data-ticket-reply="'+id+'"]').value.trim();const payload={status:document.querySelector('[data-ticket-status="'+id+'"]').value,priority:document.querySelector('[data-ticket-priority="'+id+'"]').value,assigned_to:document.querySelector('[data-ticket-assignee="'+id+'"]').value.trim()||null};if(reply)payload.reply=reply;const internal=document.querySelector('[data-ticket-internal="'+id+'"]').checked;if(internal&&!reply){msg('ticket-message','Write a note before marking it internal.',true);return}if(internal)payload.internal_note=true;try{await api('/super-admin/support-tickets/'+id,{method:'PATCH',body:JSON.stringify(payload)});msg('ticket-message','Ticket updated.');await loadTickets()}catch(err){msg('ticket-message',err.message,true)}});
document.getElementById('reload-alerts').addEventListener('click',loadAlerts);
document.getElementById('alert-rows').addEventListener('click',async e=>{const b=e.target.closest('[data-alert-save]');if(!b)return;const id=b.dataset.alertSave;try{await api('/super-admin/security-alerts/'+id,{method:'PATCH',body:JSON.stringify({status:document.querySelector('[data-alert-status="'+id+'"]').value})});msg('alert-message','Security alert updated.');await loadAlerts()}catch(err){msg('alert-message',err.message,true)}});
document.getElementById('reload-verification').addEventListener('click',loadVerification);
document.getElementById('verification-rows').addEventListener('click',async e=>{const b=e.target.closest('[data-verify]');if(!b)return;const review_note=prompt('Review note (optional):')||'';try{await api('/super-admin/identity-verification/'+b.dataset.id,{method:'PATCH',body:JSON.stringify({status:b.dataset.verify,review_note})});msg('verification-message','Verification decision saved.');await loadVerification()}catch(err){msg('verification-message',err.message,true)}});
document.getElementById('reload-reports').addEventListener('click',loadReports);
document.getElementById('reload-audit').addEventListener('click',loadAudit);
document.getElementById('reload-invoices').addEventListener('click',loadInvoices);
document.getElementById('invoice-rows').addEventListener('click',async e=>{const b=e.target.closest('[data-invoice-action]');if(!b)return;try{const d=await api('/super-admin/renewal-invoices/'+b.dataset.invoiceId,{method:'PATCH',body:JSON.stringify({status:b.dataset.invoiceAction})});msg('invoice-message',d.message||'Invoice updated.');await loadInvoices()}catch(err){msg('invoice-message',err.message,true)}});

if(token){showApp(true);loadSchools().then(loadPlatformModules)}else showApp(false);
})();
</script>
</body>
</html>