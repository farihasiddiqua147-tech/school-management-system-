<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>School SaaS · Super Admin</title>
<style>
:root{color-scheme:light;--ink:#172033;--muted:#667085;--line:#e5e9f0;--bg:#f5f7fb;--brand:#3659d9;--green:#087443;--red:#b42318}
*{box-sizing:border-box}body{margin:0;background:var(--bg);font:15px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink)}button,input{font:inherit}button{cursor:pointer;border:0;border-radius:10px;padding:10px 14px;font-weight:650}.primary{background:var(--brand);color:#fff}.secondary{background:#eef2ff;color:#2947b8}.danger{background:#fff0ef;color:var(--red)}.muted{color:var(--muted)}.shell{max-width:1160px;margin:auto;padding:24px}.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px}.brand{display:flex;gap:12px;align-items:center}.mark{width:42px;height:42px;border-radius:13px;background:#e5eaff;color:var(--brand);display:grid;place-items:center;font-weight:900;font-size:19px}.card{background:white;border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:0 4px 20px #16213b06}.login{max-width:430px;margin:8vh auto}.field{display:grid;gap:6px;margin:14px 0}.field label{font-weight:650;font-size:13px}.field input{width:100%;border:1px solid #d5dbe6;border-radius:10px;padding:12px;outline-color:var(--brand)}#school-search,#school-status-filter{border:1px solid #d5dbe6;border-radius:9px;padding:10px;min-width:140px;background:#fff}h1,h2,p{margin-top:0}h1{font-size:25px;margin-bottom:3px}h2{font-size:18px}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0}.stat .number{font-size:28px;font-weight:800;margin-top:6px}.section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:700px}th,td{text-align:left;padding:13px 12px;border-bottom:1px solid var(--line);vertical-align:middle}th{color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.04em}td small{display:block;color:var(--muted);margin-top:3px}.pill{display:inline-block;padding:4px 9px;border-radius:99px;background:#fff3d6;color:#875600;font-size:12px;font-weight:700}.actions{display:flex;gap:8px;flex-wrap:wrap}.notice{padding:11px 13px;border-radius:10px;margin:12px 0;background:#eef2ff;color:#2947b8}.notice.error{background:#fff0ef;color:var(--red)}.notice:empty{display:none}.hidden{display:none!important}.empty{text-align:center;padding:38px;color:var(--muted)}@media(max-width:650px){.shell{padding:14px}.top{align-items:flex-start}.stats{grid-template-columns:1fr}.card{padding:16px}.section-head{align-items:flex-start;flex-direction:column}h1{font-size:22px}}
</style>
</head>
<body>
<div class="shell">
<header class="top"><div class="brand"><div class="mark">S</div><div><strong>School SaaS</strong><div class="muted" style="font-size:12px">Platform administration</div></div></div><button id="logout" class="secondary hidden">Log out</button></header>
<section id="login-card" class="card login">
<h1>Super Admin</h1><p class="muted">Sign in to review school registrations and subscriptions.</p>
<form id="login-form"><div class="field"><label for="email">Admin email</label><input id="email" type="email" autocomplete="username" required></div><div class="field"><label for="password">Password</label><input id="password" type="password" autocomplete="current-password" required></div><button class="primary" type="submit" style="width:100%">Sign in</button></form>
<div id="login-message" class="notice" role="status"></div>
<p class="muted" style="font-size:12px;margin:16px 0 0">Admin credentials must be configured securely on the server. Do not use a public or shared password.</p>
</section>
<main id="dashboard" class="hidden">
<div class="section-head"><div><h1>Platform overview</h1><p class="muted">Review new schools and control access without deleting school records.</p></div><button id="refresh" class="secondary">Refresh list</button></div>
<div class="stats">
<div class="card stat"><div class="muted">Pending schools</div><div id="pending-count" class="number">—</div></div>
<div class="card stat"><div class="muted">Active schools</div><div id="active-count" class="number">—</div><small class="muted">Currently approved</small></div>
<div class="card stat"><div class="muted">Suspended schools</div><div id="suspended-count" class="number">—</div><small class="muted">Records are retained</small></div>
</div>
<section class="card"><div class="section-head"><div><h2 style="margin-bottom:3px">School registrations & access</h2><div class="muted">Approve pending schools, or suspend active access without deleting records.</div></div><div class="actions"><input id="school-search" placeholder="Search school or email"><select id="school-status-filter"><option value="">All statuses</option><option value="pending">Pending</option><option value="active">Active</option><option value="suspended">Suspended</option></select><button id="search-schools" class="secondary">Search</button></div></div><div id="message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Owner / Email</th><th>Plan</th><th>Requested</th><th>Actions</th></tr></thead><tbody id="school-rows"></tbody></table></div><div id="empty" class="empty hidden">No pending registrations found.</div></section>
<section class="card" style="margin-top:16px"><div class="section-head"><div><h2 style="margin-bottom:3px">Subscription plans</h2><div class="muted">Review plan prices, student limits and availability.</div></div></div><div class="table-wrap"><table><thead><tr><th>Plan</th><th>Monthly price</th><th>Student limit</th><th>Features</th><th>Availability</th><th>Actions</th></tr></thead><tbody id="plan-rows"></tbody></table></div></section>
<section class="card" style="margin-top:16px"><div class="section-head"><div><h2 style="margin-bottom:3px">Subscription payment requests</h2><div class="muted">Verify the transaction reference outside this dashboard before approving.</div></div></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Plan</th><th>Payment</th><th>Reference</th><th>Submitted</th><th>Review</th></tr></thead><tbody id="payment-rows"></tbody></table></div><div id="payment-empty" class="empty hidden">No pending payment requests.</div></section>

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
<div class="field"><label for="setting-color">Primary brand color</label><input id="setting-color" type="color" value="#3659d9"></div>
<div class="field"><label for="setting-tagline">Tagline</label><input id="setting-tagline" maxlength="160"></div>
</div>
<div class="field"><label for="setting-footer">Footer text</label><textarea id="setting-footer" rows="2" maxlength="300"></textarea></div>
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
const tokenKey='schoolSaasSuperAdminToken';let token=sessionStorage.getItem(tokenKey)||'';
const msg=(id,text,error=false)=>{const el=document.getElementById(id);el.textContent=text||'';el.classList.toggle('error',!!error)};
function showApp(on){loginCard.classList.toggle('hidden',on);dashboard.classList.toggle('hidden',!on);logout.classList.toggle('hidden',!on)}
async function api(path,opts={}){const res=await fetch('/api'+path,{...opts,headers:{'Accept':'application/json','Content-Type':'application/json',...(token?{'Authorization':'Bearer '+token}:{}),...(opts.headers||{})}});let data={};try{data=await res.json()}catch{}if(!res.ok){if(res.status===401){token='';sessionStorage.removeItem(tokenKey);showApp(false)}throw new Error(data.message||'Request failed ('+res.status+')')}return data}
function escapeHtml(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
async function loadSchools(){
msg('message','Loading schools…');document.getElementById('school-rows').innerHTML='';document.getElementById('empty').classList.add('hidden');
try{
const params=new URLSearchParams();const search=document.getElementById('school-search')?.value?.trim();const status=document.getElementById('school-status-filter')?.value;if(search)params.set('search',search);if(status)params.set('status',status);const query=params.toString();const [overview,data]=await Promise.all([api('/super-admin/overview'),api('/super-admin/schools'+(query?'?'+query:''))]);
const schools=data.data?.data||[];
document.getElementById('pending-count').textContent=overview.schools?.pending??0;
document.getElementById('active-count').textContent=overview.schools?.active??0;
document.getElementById('suspended-count').textContent=overview.schools?.suspended??0;
document.getElementById('school-rows').innerHTML=schools.map(s=>{
const sub=s.subscription||{};
const actions=s.status==='pending'?'<button class="primary" data-action="approve" data-id="'+s.id+'">Approve</button><button class="danger" data-action="suspend" data-id="'+s.id+'">Reject / suspend</button>':s.status==='active'?'<button class="danger" data-action="suspend" data-id="'+s.id+'">Suspend</button>':'<span class="muted">Suspended</span>';
return '<tr><td><strong>'+escapeHtml(s.name)+'</strong><small>'+escapeHtml(s.slug)+' · '+escapeHtml(s.country_code||'')+'</small><small>'+escapeHtml(s.status||'pending')+'</small></td><td>'+escapeHtml(s.email)+'<small>'+escapeHtml(s.phone||'No phone provided')+'</small></td><td><span class="pill">'+escapeHtml(sub.plan?.name||'No plan')+'</span><small>'+escapeHtml(sub.status||'pending')+'</small></td><td>'+escapeHtml(new Date(s.created_at).toLocaleDateString())+'</td><td><div class="actions">'+actions+'</div></td></tr>'
}).join('');
document.getElementById('empty').classList.toggle('hidden',schools.length>0);msg('message','');await loadPlans();await loadPaymentRequests();
}catch(e){msg('message',e.message,true)}
}
async function loadPaymentRequests(){try{const data=await api('/super-admin/subscription-payments?status=pending');const rows=data.data||[];document.getElementById('payment-rows').innerHTML=rows.map(p=>'<tr><td><strong>'+escapeHtml(p.school?.name||'')+'</strong><small>'+escapeHtml(p.school?.email||'')+'</small></td><td>'+escapeHtml(p.plan?.name||'')+'</td><td>'+escapeHtml(p.amount)+' '+escapeHtml(p.currency)+'<small>'+escapeHtml(p.method)+'</small></td><td>'+escapeHtml(p.transaction_reference)+'<small>'+escapeHtml(p.note||'')+'</small></td><td>'+escapeHtml(new Date(p.created_at).toLocaleDateString())+'</td><td><div class="actions"><button class="primary" data-payment-review="approve" data-id="'+p.id+'">Approve</button><button class="danger" data-payment-review="reject" data-id="'+p.id+'">Reject</button></div></td></tr>').join('');document.getElementById('payment-empty').classList.toggle('hidden',rows.length>0);document.getElementById('payment-rows').querySelectorAll('button[data-payment-review]').forEach(b=>b.onclick=async()=>{const decision=b.dataset.paymentReview;if(!confirm('Confirm '+decision+'? Only approve after verifying the transaction reference.'))return;const review_note=prompt('Review note (optional):')||'';b.disabled=true;try{const d=await api('/super-admin/subscription-payments/'+b.dataset.id+'/review',{method:'POST',body:JSON.stringify({decision,review_note})});msg('message',d.message);await loadPaymentRequests();await loadSchools()}catch(e){msg('message',e.message,true)}finally{b.disabled=false}})}catch(e){msg('message',e.message,true)}}
async function loadPlans(){try{const data=await api('/super-admin/plans');const plans=data.data||[];document.getElementById('plan-rows').innerHTML=plans.map(p=>'<tr><td><strong>'+escapeHtml(p.name)+'</strong><small>'+escapeHtml(p.code)+'</small></td><td>'+escapeHtml(p.monthly_price)+' '+escapeHtml(p.currency)+'</td><td>'+escapeHtml(p.student_limit??'Unlimited')+'</td><td>'+escapeHtml((p.features||[]).join(', '))+'</td><td>'+escapeHtml(p.is_active?'Active':'Disabled')+'</td><td><div class="actions"><button class="secondary" data-plan-edit="'+p.id+'" data-price="'+p.monthly_price+'">Edit price</button><button class="danger" data-plan-toggle="'+p.id+'" data-active="'+(p.is_active?'1':'0')+'">'+(p.is_active?'Disable':'Enable')+'</button></div></td></tr>').join('');document.getElementById('plan-rows').querySelectorAll('[data-plan-edit]').forEach(b=>b.onclick=async()=>{const price=prompt('Monthly price ('+b.dataset.price+')');if(price===null||price.trim()===''||!Number.isFinite(Number(price))||Number(price)<0)return;try{await api('/super-admin/plans/'+b.dataset.planEdit,{method:'PATCH',body:JSON.stringify({monthly_price:Number(price)})});await loadPlans()}catch(e){msg('message',e.message,true)}});document.getElementById('plan-rows').querySelectorAll('[data-plan-toggle]').forEach(b=>b.onclick=async()=>{try{await api('/super-admin/plans/'+b.dataset.planToggle,{method:'PATCH',body:JSON.stringify({is_active:b.dataset.active!=='1'})});await loadPlans()}catch(e){msg('message',e.message,true)}})}catch(e){msg('message',e.message,true)}}
document.getElementById('login-form').addEventListener('submit',async e=>{e.preventDefault();msg('login-message','Signing in…');try{const d=await api('/login',{method:'POST',body:JSON.stringify({email:document.getElementById('email').value,password:document.getElementById('password').value})});if(d.user?.role!=='super_admin'){token='';throw new Error('This account is not a super-admin account.')}token=d.token;sessionStorage.setItem(tokenKey,token);showApp(true);await loadSchools()}catch(err){msg('login-message',err.message,true)}});
document.getElementById('refresh').addEventListener('click',loadSchools);
document.getElementById('search-schools').addEventListener('click',loadSchools);
document.getElementById('school-search').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();loadSchools()}});
document.getElementById('school-status-filter').addEventListener('change',loadSchools);
document.getElementById('logout').addEventListener('click',async()=>{try{await api('/logout',{method:'POST'})}catch{}token='';sessionStorage.removeItem(tokenKey);showApp(false);msg('login-message','You have been logged out.')});
document.getElementById('school-rows').addEventListener('click',async e=>{const b=e.target.closest('button[data-action]');if(!b)return;const action=b.dataset.action,id=b.dataset.id;const verb=action==='approve'?'approve':'suspend';if(!confirm('Are you sure you want to '+verb+' this school?'))return;b.disabled=true;try{const d=await api('/super-admin/schools/'+id+'/'+action,{method:'POST',body:'{}'});msg('message',d.message||'Updated successfully.');await loadSchools()}catch(err){msg('message',err.message,true)}finally{b.disabled=false}});
if(token){showApp(true);loadSchools()}else showApp(false);
})();
</script>
</body>
</html>