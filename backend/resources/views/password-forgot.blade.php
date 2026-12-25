<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset password · School SaaS</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6fb;color:#19243b;font:15px/1.5 system-ui,sans-serif}.card{max-width:440px;margin:8vh auto;background:#fff;border:1px solid #e2e7f0;border-radius:16px;padding:24px}.top{display:flex;justify-content:space-between;gap:12px;align-items:center}h1{font-size:24px;margin:14px 0 6px}p{color:#69758a}label{display:block;font-weight:650;font-size:13px;margin:14px 0 5px}input,select,button{font:inherit;border-radius:9px;padding:11px;border:1px solid #d4dbe8}input{width:100%}button{cursor:pointer;background:var(--brand,#3157d5);color:#fff;border:0;width:100%;font-weight:700;margin-top:16px}.notice{display:none;padding:10px;border-radius:9px;background:#edf0ff;color:#2443b8;margin-top:12px}.notice.error{background:#fff0ef;color:#b42318}a{color:var(--brand,#3157d5)}
</style>
</head>
<body><main class="card">
<div class="top"><strong id="brand-name">School SaaS</strong><select id="language" aria-label="Language" style="width:auto"><option value="en">English</option><option value="bn">বাংলা</option></select></div>
<h1 id="heading">Forgot your password?</h1><p id="intro">Enter your account email. If an active account exists, we will send a reset link.</p>
<form id="form"><label id="email-label" for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" required><button id="submit" type="submit">Send reset link</button></form>
<div id="message" class="notice" role="status" aria-live="polite"></div><p><a id="back" href="/school-portal">Back to sign in</a></p>
</main>
<script>
const copy={en:{heading:'Forgot your password?',intro:'Enter your account email. If an active account exists, we will send a reset link.',email:'Email address',submit:'Send reset link',back:'Back to sign in',success:'If an active account exists for that email, a password reset link will be sent.',error:'Could not submit the request. Please try again.'},bn:{heading:'পাসওয়ার্ড ভুলে গেছেন?',intro:'আপনার অ্যাকাউন্টের ইমেইল দিন। সক্রিয় অ্যাকাউন্ট থাকলে রিসেট লিংক পাঠানো হবে।',email:'ইমেইল ঠিকানা',submit:'রিসেট লিংক পাঠান',back:'লগইনে ফিরে যান',success:'সক্রিয় অ্যাকাউন্ট থাকলে এই ইমেইলে পাসওয়ার্ড রিসেট লিংক পাঠানো হবে।',error:'অনুরোধ পাঠানো যায়নি। আবার চেষ্টা করুন.'}};
const $=id=>document.getElementById(id);let lang='en';
function render(){document.documentElement.lang=lang;for(const [id,key] of [['heading','heading'],['intro','intro'],['email-label','email'],['submit','submit'],['back','back']])$(id).textContent=copy[lang][key]}
$('language').addEventListener('change',()=>{lang=$('language').value;render()});
$('form').addEventListener('submit',async e=>{e.preventDefault();$('message').style.display='none';try{const r=await fetch('/api/forgot-password',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({email:$('email').value})});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.message||'request failed');$('message').textContent=copy[lang].success;$('message').className='notice';$('message').style.display='block'}catch{$('message').textContent=copy[lang].error;$('message').className='notice error';$('message').style.display='block'}});
render();
fetch('/api/platform-info',{headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(p=>{if(!p)return;if(p.product_name){$('brand-name').textContent=p.product_name;document.title=p.product_name+' · Password recovery'}if(/^#[0-9a-fA-F]{6}$/.test(p.primary_color||''))document.documentElement.style.setProperty('--brand',p.primary_color)}).catch(()=>{});
</script></body></html>