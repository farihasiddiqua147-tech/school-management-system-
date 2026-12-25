<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Choose a new password · School SaaS</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f6fb;color:#19243b;font:15px/1.5 system-ui,sans-serif}.card{max-width:440px;margin:8vh auto;background:#fff;border:1px solid #e2e7f0;border-radius:16px;padding:24px}.top{display:flex;justify-content:space-between;gap:12px;align-items:center}h1{font-size:24px;margin:14px 0 6px}p{color:#69758a}label{display:block;font-weight:650;font-size:13px;margin:14px 0 5px}input,select,button{font:inherit;border-radius:9px;padding:11px;border:1px solid #d4dbe8}input{width:100%}button{cursor:pointer;background:#3157d5;color:#fff;border:0;width:100%;font-weight:700;margin-top:16px}.notice{display:none;padding:10px;border-radius:9px;background:#edf0ff;color:#2443b8;margin-top:12px}.notice.error{background:#fff0ef;color:#b42318}a{color:#3157d5}
</style>
</head>
<body><main class="card">
<div class="top"><strong>School SaaS</strong><select id="language" aria-label="Language" style="width:auto"><option value="en">English</option><option value="bn">বাংলা</option></select></div>
<h1 id="heading">Choose a new password</h1><p id="intro">Use at least 12 characters. Reset links expire for your security.</p>
<form id="form"><label id="email-label" for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" required><label id="password-label" for="password">New password</label><input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required><label id="confirm-label" for="confirm">Confirm new password</label><input id="confirm" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required><button id="submit" type="submit">Reset password</button></form>
<div id="message" class="notice" role="status" aria-live="polite"></div><p><a id="back" href="/school-portal">Back to sign in</a></p>
</main>
<script>
const resetToken=@json($token);const initialEmail=@json($email);
const copy={en:{heading:'Choose a new password',intro:'Use at least 12 characters. Reset links expire for your security.',email:'Email address',password:'New password',confirm:'Confirm new password',submit:'Reset password',back:'Back to sign in',mismatch:'The passwords do not match.',success:'Password reset successfully. You can now sign in with the new password.',invalid:'This password reset link is invalid or expired.',error:'Could not reset the password. Please try again.'},bn:{heading:'নতুন পাসওয়ার্ড দিন',intro:'কমপক্ষে ১২ অক্ষর ব্যবহার করুন। নিরাপত্তার জন্য রিসেট লিংকের মেয়াদ থাকে।',email:'ইমেইল ঠিকানা',password:'নতুন পাসওয়ার্ড',confirm:'নতুন পাসওয়ার্ড নিশ্চিত করুন',submit:'পাসওয়ার্ড রিসেট করুন',back:'লগইনে ফিরে যান',mismatch:'দুটি পাসওয়ার্ড মেলেনি।',success:'পাসওয়ার্ড রিসেট হয়েছে। নতুন পাসওয়ার্ড দিয়ে লগইন করুন।',invalid:'পাসওয়ার্ড রিসেট লিংকটি ভুল বা মেয়াদোত্তীর্ণ।',error:'পাসওয়ার্ড রিসেট করা যায়নি। আবার চেষ্টা করুন।'}};
const $=id=>document.getElementById(id);let lang='en';$('email').value=initialEmail;
function render(){document.documentElement.lang=lang;for(const [id,key] of [['heading','heading'],['intro','intro'],['email-label','email'],['password-label','password'],['confirm-label','confirm'],['submit','submit'],['back','back']])$(id).textContent=copy[lang][key]}
$('language').addEventListener('change',()=>{lang=$('language').value;render()});
$('form').addEventListener('submit',async e=>{e.preventDefault();$('message').style.display='none';if($('password').value!==$('confirm').value){$('message').textContent=copy[lang].mismatch;$('message').className='notice error';$('message').style.display='block';return}try{const r=await fetch('/api/reset-password',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({email:$('email').value,token:resetToken,password:$('password').value,password_confirmation:$('confirm').value})});const d=await r.json().catch(()=>({}));if(!r.ok)throw new Error(d.message||'reset failed');$('message').textContent=copy[lang].success;$('message').className='notice';$('message').style.display='block';$('form').reset()}catch(err){$('message').textContent=(err.message||'').includes('invalid or expired')?copy[lang].invalid:copy[lang].error;$('message').className='notice error';$('message').style.display='block'}});
render();
</script></body></html>