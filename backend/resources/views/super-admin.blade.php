<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>School SaaS · Super Admin</title>
<style>
:root{color-scheme:light;--ink:#172033;--muted:#667085;--line:#e5e9f0;--bg:#f5f7fb;--brand:#3659d9;--green:#087443;--red:#b42318}
*{box-sizing:border-box}body{margin:0;background:var(--bg);font:15px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,Segoe UI,sans-serif;color:var(--ink)}button,input{font:inherit}button{cursor:pointer;border:0;border-radius:10px;padding:10px 14px;font-weight:650}.primary{background:var(--brand);color:#fff}.secondary{background:#eef2ff;color:#2947b8}.danger{background:#fff0ef;color:var(--red)}.muted{color:var(--muted)}.shell{max-width:1160px;margin:auto;padding:24px}.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px}.brand{display:flex;gap:12px;align-items:center}.mark{width:42px;height:42px;border-radius:13px;background:#e5eaff;color:var(--brand);display:grid;place-items:center;font-weight:900;font-size:19px}.card{background:white;border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:0 4px 20px #16213b06}.login{max-width:430px;margin:8vh auto}.field{display:grid;gap:6px;margin:14px 0}.field label{font-weight:650;font-size:13px}.field input{width:100%;border:1px solid #d5dbe6;border-radius:10px;padding:12px;outline-color:var(--brand)}h1,h2,p{margin-top:0}h1{font-size:25px;margin-bottom:3px}h2{font-size:18px}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:18px 0}.stat .number{font-size:28px;font-weight:800;margin-top:6px}.section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:700px}th,td{text-align:left;padding:13px 12px;border-bottom:1px solid var(--line);vertical-align:middle}th{color:var(--muted);font-size:12px;text-transform:uppercase;letter-spacing:.04em}td small{display:block;color:var(--muted);margin-top:3px}.pill{display:inline-block;padding:4px 9px;border-radius:99px;background:#fff3d6;color:#875600;font-size:12px;font-weight:700}.actions{display:flex;gap:8px;flex-wrap:wrap}.notice{padding:11px 13px;border-radius:10px;margin:12px 0;background:#eef2ff;color:#2947b8}.notice.error{background:#fff0ef;color:var(--red)}.notice:empty{display:none}.hidden{display:none!important}.empty{text-align:center;padding:38px;color:var(--muted)}@media(max-width:650px){.shell{padding:14px}.top{align-items:flex-start}.stats{grid-template-columns:1fr}.card{padding:16px}.section-head{align-items:flex-start;flex-direction:column}h1{font-size:22px}}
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
<section class="card"><div class="section-head"><div><h2 style="margin-bottom:3px">School registrations & access</h2><div class="muted">Approve pending schools, or suspend active access without deleting records.</div></div></div><div id="message" class="notice" role="status"></div><div class="table-wrap"><table><thead><tr><th>School</th><th>Owner / Email</th><th>Plan</th><th>Requested</th><th>Actions</th></tr></thead><tbody id="school-rows"></tbody></table></div><div id="empty" class="empty hidden">No pending registrations found.</div></section>
<section class="card" style="margin-top:16px"><div class="section-head"><div><h2 style="margin-bottom:3px">Subscription plans</h2><div class="muted">Review plan prices, student limits and availability.</div></div></div><div class="table-wrap"><table><thead><tr><th>Plan</th><th>Monthly price</th><th>Student limit</th><th>Features</th><th>Availability</th><th>Actions</th></tr></thead><tbody id="plan-rows"></tbody></table></div></section>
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
const [overview,data]=await Promise.all([api('/super-admin/overview'),api('/super-admin/schools')]);
const schools=data.data?.data||[];
document.getElementById('pending-count').textContent=overview.schools?.pending??0;
document.getElementById('active-count').textContent=overview.schools?.active??0;
document.getElementById('suspended-count').textContent=overview.schools?.suspended??0;
document.getElementById('school-rows').innerHTML=schools.map(s=>{
const sub=s.subscription||{};
const actions=s.status==='pending'?'<button class="primary" data-action="approve" data-id="'+s.id+'">Approve</button><button class="danger" data-action="suspend" data-id="'+s.id+'">Reject / suspend</button>':s.status==='active'?'<button class="danger" data-action="suspend" data-id="'+s.id+'">Suspend</button>':'<span class="muted">Suspended</span>';
return '<tr><td><strong>'+escapeHtml(s.name)+'</strong><small>'+escapeHtml(s.slug)+' · '+escapeHtml(s.country_code||'')+'</small><small>'+escapeHtml(s.status||'pending')+'</small></td><td>'+escapeHtml(s.email)+'<small>'+escapeHtml(s.phone||'No phone provided')+'</small></td><td><span class="pill">'+escapeHtml(sub.plan?.name||'No plan')+'</span><small>'+escapeHtml(sub.status||'pending')+'</small></td><td>'+escapeHtml(new Date(s.created_at).toLocaleDateString())+'</td><td><div class="actions">'+actions+'</div></td></tr>'
}).join('');
document.getElementById('empty').classList.toggle('hidden',schools.length>0);msg('message','');await loadPlans();
}catch(e){msg('message',e.message,true)}
}
async function loadPlans(){try{const data=await api('/super-admin/plans');const plans=data.data||[];document.getElementById('plan-rows').innerHTML=plans.map(p=>'<tr><td><strong>'+escapeHtml(p.name)+'</strong><small>'+escapeHtml(p.code)+'</small></td><td>'+escapeHtml(p.monthly_price)+' '+escapeHtml(p.currency)+'</td><td>'+escapeHtml(p.student_limit??'Unlimited')+'</td><td>'+escapeHtml((p.features||[]).join(', '))+'</td><td>'+escapeHtml(p.is_active?'Active':'Disabled')+'</td><td><div class="actions"><button class="secondary" data-plan-edit="'+p.id+'" data-price="'+p.monthly_price+'">Edit price</button><button class="danger" data-plan-toggle="'+p.id+'" data-active="'+(p.is_active?'1':'0')+'">'+(p.is_active?'Disable':'Enable')+'</button></div></td></tr>').join('');document.getElementById('plan-rows').querySelectorAll('[data-plan-edit]').forEach(b=>b.onclick=async()=>{const price=prompt('Monthly price ('+b.dataset.price+')');if(price===null||price.trim()===''||!Number.isFinite(Number(price))||Number(price)<0)return;try{await api('/super-admin/plans/'+b.dataset.planEdit,{method:'PATCH',body:JSON.stringify({monthly_price:Number(price)})});await loadPlans()}catch(e){msg('message',e.message,true)}});document.getElementById('plan-rows').querySelectorAll('[data-plan-toggle]').forEach(b=>b.onclick=async()=>{try{await api('/super-admin/plans/'+b.dataset.planToggle,{method:'PATCH',body:JSON.stringify({is_active:b.dataset.active!=='1'})});await loadPlans()}catch(e){msg('message',e.message,true)}})}catch(e){msg('message',e.message,true)}}
document.getElementById('login-form').addEventListener('submit',async e=>{e.preventDefault();msg('login-message','Signing in…');try{const d=await api('/login',{method:'POST',body:JSON.stringify({email:document.getElementById('email').value,password:document.getElementById('password').value})});if(d.user?.role!=='super_admin'){token='';throw new Error('This account is not a super-admin account.')}token=d.token;sessionStorage.setItem(tokenKey,token);showApp(true);await loadSchools()}catch(err){msg('login-message',err.message,true)}});
document.getElementById('refresh').addEventListener('click',loadSchools);
document.getElementById('logout').addEventListener('click',async()=>{try{await api('/logout',{method:'POST'})}catch{}token='';sessionStorage.removeItem(tokenKey);showApp(false);msg('login-message','You have been logged out.')});
document.getElementById('school-rows').addEventListener('click',async e=>{const b=e.target.closest('button[data-action]');if(!b)return;const action=b.dataset.action,id=b.dataset.id;const verb=action==='approve'?'approve':'suspend';if(!confirm('Are you sure you want to '+verb+' this school?'))return;b.disabled=true;try{const d=await api('/super-admin/schools/'+id+'/'+action,{method:'POST',body:'{}'});msg('message',d.message||'Updated successfully.');await loadSchools()}catch(err){msg('message',err.message,true)}finally{b.disabled=false}});
if(token){showApp(true);loadSchools()}else showApp(false);
})();
</script>
</body>
</html>