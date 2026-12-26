// Set API_BASE to the deployed API URL when frontend and API use different domains.
const API_BASE = window.SCHOOL_API_BASE || '';
fetch(API_BASE + '/api/public/branding').then(r => r.ok ? r.json() : null).then(payload => {
  const b = payload && payload.branding || {};
  if (b.siteName) {
    document.title = 'লগইন | ' + b.siteName;
    const brandText = document.querySelector('.login-brand > span:last-child');
    if (brandText) brandText.firstChild.textContent = b.siteName;
  }
  if (b.siteTagline) {
    const subtitle = document.querySelector('.login-visual-copy p');
    if (subtitle) subtitle.textContent = b.siteTagline;
  }
  const mark = document.querySelector('.login-brand-mark');
  if (mark && b.siteLogoUrl) {
    mark.textContent = '';
    mark.style.backgroundImage = 'url("' + b.siteLogoUrl + '")';
    mark.style.backgroundSize = 'contain';
    mark.style.backgroundPosition = 'center';
    mark.style.backgroundRepeat = 'no-repeat';
  }
  const visual = document.querySelector('.login-visual');
  if (visual && b.siteHeroImageUrl) visual.style.backgroundImage = 'linear-gradient(180deg,#0b3d42a8,#0b343be8),url("' + b.siteHeroImageUrl + '")';
}).catch(() => {});
const form = document.getElementById('loginForm');
const message = document.getElementById('message');
form.addEventListener('submit', async (event) => {
  event.preventDefault();
  message.textContent = 'যাচাই করা হচ্ছে…';
  const data = new FormData(form);
  try {
    const response = await fetch(API_BASE + '/api/auth/login', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({email:data.get('email'), password:data.get('password')})
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'লগইন ব্যর্থ হয়েছে');
    sessionStorage.setItem('sms_token', result.token);
    sessionStorage.setItem('sms_user', JSON.stringify(result.user));
    if (result.user.isPlatformOwner === true) window.location.replace('/platform-control');
    else window.location.href = result.user.role === 'school_admin' ? '/school-admin.html' : 'index.html';
  } catch (error) {
    message.textContent = error.message || 'API-তে সংযোগ করা যায়নি।';
  }
});