// Frontend connected to the Express API. For split hosting, define window.SCHOOL_API_BASE before this script.
const API_BASE = window.SCHOOL_API_BASE || '';
const token = sessionStorage.getItem('sms_token');
const storedUser = sessionStorage.getItem('sms_user');
if (!token || !storedUser) window.location.replace('login.html');
const user = (() => { try { return JSON.parse(storedUser || '{}'); } catch { return {}; } })();
const DEFAULT_SETTINGS = { schoolName: 'School Manager', logoUrl: '', schoolCoverUrl: '', country: 'BD', language: 'bn', address: '', phone: '', email: '', academicYear: new Date().getFullYear(), currency: 'BDT', timezone: 'Asia/Dhaka', siteName: 'School SaaS', siteTagline: '', siteLogoUrl: '', siteHeroImageUrl: '', siteContactEmail: '' };
let settings = {...DEFAULT_SETTINGS};
let students = [];
const $ = id => document.getElementById(id);
async function api(path, options = {}) {
  const response = await fetch(API_BASE + path, {
    ...options,
    headers: {'Authorization':'Bearer '+token, 'Content-Type':'application/json', ...(options.headers || {})}
  });
  const data = await response.json().catch(() => ({}));
  if (response.status === 401) { sessionStorage.clear(); window.location.replace('login.html'); throw new Error('সেশন শেষ হয়েছে, আবার লগইন করুন।'); }
  if (!response.ok) throw new Error(data.error || 'অনুরোধ সম্পন্ন হয়নি');
  return data;
}
function toast(message) {
  const target = $('toast');
  if (target) { target.textContent = message; target.classList.remove('hidden'); setTimeout(() => target.classList.add('hidden'), 2600); }
  else alert(message);
}
function setImagePreview(id, value, mode = 'logo') {
  const image = $(id);
  if (!image) return;
  if (value && /^(data:image\/(png|jpeg|webp|gif);base64,|https:\/\/)/i.test(value)) {
    image.src = value;
    image.classList.remove('hidden');
  } else {
    image.removeAttribute('src');
    image.classList.add('hidden');
  }
}
const COUNTRY_CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(' ');
function populateCountryOptions() {
  const select = $('schoolCountry');
  if (!select || select.options.length > 1) return;
  const saved = settings.country || 'BD';
  const display = new Intl.DisplayNames([settings.language || 'bn'], {type:'region'});
  COUNTRY_CODES.map(code => ({code,label:display.of(code) || code}))
    .sort((a,b)=>a.label.localeCompare(b.label,settings.language || 'bn'))
    .forEach(({code,label})=>select.add(new Option(label,code)));
  select.value = saved;
}
function renderSettings() {
  $('sidebarSchoolName').textContent = settings.schoolName || 'School Manager';
  $('welcomeName').textContent = settings.schoolName || 'School Manager';
  const mark = $('brandMark');
  mark.textContent = (settings.schoolName || 'S').trim().charAt(0).toUpperCase() || 'S';
  if (settings.logoUrl) {
    mark.style.backgroundImage = 'url("' + settings.logoUrl + '")';
    mark.classList.add('brand-mark-image');
    mark.textContent = '';
  } else {
    mark.style.backgroundImage = '';
    mark.classList.remove('brand-mark-image');
  }
  const welcome = document.querySelector('.welcome');
  if (welcome) welcome.style.backgroundImage = settings.schoolCoverUrl
    ? 'linear-gradient(100deg, rgba(10,47,54,.88), rgba(10,47,54,.45)), url("' + settings.schoolCoverUrl + '")'
    : '';
  $('yearCount').textContent = settings.academicYear || '—';
  $('profileStatus').textContent = settings.schoolName && settings.address && settings.phone ? 'প্রস্তুত' : 'অসম্পূর্ণ';
  populateCountryOptions();
  const form = $('settingsForm');
  Object.keys(settings).forEach(k => { if (form.elements[k] && form.elements[k].type !== 'file') form.elements[k].value = settings[k] ?? ''; });
  const siteForm = $('siteBrandingForm');
  if (siteForm) for (const key of ['siteName','siteTagline','siteLogoUrl','siteHeroImageUrl','siteContactEmail']) if (siteForm.elements[key]) siteForm.elements[key].value = settings[key] || '';
  ['logoUrl','schoolCoverUrl','address','phone','email','country','language','currency','timezone'].forEach(k => { if (form.elements[k]) form.elements[k].value = settings[k] || ''; });
  setImagePreview('schoolLogoPreview', settings.logoUrl);
  setImagePreview('schoolCoverPreview', settings.schoolCoverUrl, 'cover');
  setImagePreview('siteLogoPreview', settings.siteLogoUrl);
  setImagePreview('siteHeroPreview', settings.siteHeroImageUrl, 'cover');
}
function renderStudents() {
  $('studentCount').textContent = students.length.toLocaleString('en-BD');
  const search = ($('studentSearch')?.value || '').trim().toLocaleLowerCase();
  const statusFilter = $('studentStatusFilter')?.value || 'all';
  const filteredStudents = students.filter(student => {
    const searchable = [
      student.name,
      student.class_name || student.className,
      student.roll,
      student.guardian_phone || student.phone,
      student.email
    ].map(value => String(value ?? '')).join(' ').toLocaleLowerCase();
    const matchesSearch = !search || searchable.includes(search);
    const matchesStatus = statusFilter === 'all'
      || (statusFilter === 'inactive' ? student.status === 'inactive' : student.status !== 'inactive');
    return matchesSearch && matchesStatus;
  });

  $('studentRows').innerHTML = '';
  $('emptyStudents').classList.toggle('hidden', students.length > 0);
  const noMatches = $('noStudentMatches');
  if (noMatches) noMatches.classList.toggle('hidden', students.length === 0 || filteredStudents.length > 0);
  const resultCount = $('studentResultCount');
  if (resultCount) {
    resultCount.textContent = search || statusFilter !== 'all'
      ? `দেখানো হচ্ছে ${filteredStudents.length.toLocaleString('en-BD')} / ${students.length.toLocaleString('en-BD')} জন`
      : `মোট ${students.length.toLocaleString('en-BD')} জন শিক্ষার্থী`;
  }

  filteredStudents.forEach(s => {
    const tr = document.createElement('tr');
    [s.name, s.class_name || s.className, s.roll, s.guardian_phone || s.phone || '—', s.user_id ? 'অ্যাকাউন্ট আছে' : 'নেই'].forEach(v => {
      const td = document.createElement('td'); td.textContent = v ?? '—'; tr.appendChild(td);
    });
    const action = document.createElement('td');
    if (adminOnly && s.status === 'active') {
      const btn = document.createElement('button');
      btn.className = 'secondary';
      btn.textContent = 'নিষ্ক্রিয় করুন';
      btn.addEventListener('click', async () => {
        if (!confirm('এই শিক্ষার্থীর অ্যাকাউন্ট নিষ্ক্রিয় করবেন? পুরোনো রেকর্ড থাকবে।')) return;
        try {
          await api('/api/students/' + s.id + '/deactivate', {method:'POST'});
          await refreshStudents();
          toast('শিক্ষার্থী অ্যাকাউন্ট নিষ্ক্রিয় হয়েছে');
        } catch (error) { toast(error.message); }
      });
      action.appendChild(btn);
    } else action.textContent = s.status === 'inactive' ? 'নিষ্ক্রিয়' : '—';
    tr.appendChild(action);
    $('studentRows').appendChild(tr);
  });
}

function showView(view) {
  document.querySelectorAll('.view').forEach(el => el.classList.add('hidden'));
  $(view + 'View').classList.remove('hidden');
  document.querySelectorAll('.nav-item').forEach(el => el.classList.toggle('active', el.dataset.view === view));
  $('pageTitle').textContent = ({dashboard:'ড্যাশবোর্ড',students:'শিক্ষার্থী',studentPortal:'আমার প্যানেল',teacherPortal:'টিচার প্যানেল',fees:'বেতন ও ফি',results:'পরীক্ষা ও ফলাফল',library:'লাইব্রেরি',inventory:'ইনভেন্টরি',settings:'অ্যাডমিন সেটিংস'})[view];
}
document.querySelectorAll('[data-view]').forEach(btn => btn.addEventListener('click', () => { showView(btn.dataset.view); if (btn.dataset.view === 'fees') loadFees(); if (btn.dataset.view === 'results') loadResultsWorkspace(); if (btn.dataset.view === 'library') loadLibrary(); if (btn.dataset.view === 'inventory') loadInventory(); }));
document.querySelectorAll('[data-go]').forEach(btn => btn.addEventListener('click', () => showView(btn.dataset.go)));
$('studentSearch').addEventListener('input', renderStudents);
$('studentStatusFilter').addEventListener('change', renderStudents);
const logout = document.createElement('button');
logout.className = 'secondary'; logout.textContent = 'লগআউট'; logout.style.marginLeft = '12px';
logout.addEventListener('click', () => { sessionStorage.clear(); window.location.href = 'login.html'; });
document.querySelector('.topbar').appendChild(logout);
const adminOnly = user.role === 'admin';
const studentOnly = user.role === 'student';
const teacherOnly = user.role === 'teacher';
const canManageLibrary = ['admin','teacher'].includes(user.role);
const canSeeLibrary = ['admin','teacher','student','guardian'].includes(user.role);
const canSeeInventory = ['admin','accountant'].includes(user.role);
document.querySelectorAll('[data-view="studentPortal"]').forEach(el=>el.classList.toggle('hidden',!studentOnly));
document.querySelectorAll('[data-view="teacherPortal"]').forEach(el=>el.classList.toggle('hidden',!teacherOnly));
document.querySelectorAll('[data-view="students"]').forEach(el=>el.classList.toggle('hidden',studentOnly));
document.querySelectorAll('[data-view="dashboard"]').forEach(el=>el.classList.toggle('hidden',studentOnly||teacherOnly));
document.querySelectorAll('[data-view="settings"]').forEach(el => el.classList.toggle('hidden', !adminOnly));
document.querySelectorAll('[data-view="results"]').forEach(el => el.classList.toggle('hidden', !adminOnly));
if (!adminOnly) $('resultsView').classList.add('hidden');
const financeRole = ['admin','accountant'].includes(user.role);
document.querySelectorAll('[data-view="fees"]').forEach(el => el.classList.toggle('hidden', !financeRole));
if (!financeRole) $('feesView').classList.add('hidden');

const gatewayForm = $('gatewayForm');
let gatewayConfigs = {};
function showGatewayProvider() {
  const provider = $('gatewayProvider').value;
  $('bkashCredentialFields').classList.toggle('hidden', provider !== 'bkash');
  $('nagadCredentialFields').classList.toggle('hidden', provider !== 'nagad');
  const config = gatewayConfigs[provider] || {};
  $('gatewayMerchantId').value = config.merchantId || '';
  $('gatewayEnabled').value = config.enabled ? 'true' : 'false';
  gatewayForm.querySelectorAll('input[type="password"], textarea').forEach(field => { field.value = ''; });
  const status = config.configured ? 'আগে প্রয়োজনীয় তথ্য সংরক্ষিত আছে। পরিবর্তন করতে নতুন তথ্য লিখুন।' : 'এখনও সব প্রয়োজনীয় Merchant তথ্য সংরক্ষণ করা হয়নি।';
  $('gatewayStatus').textContent = status + ' নিরাপত্তার জন্য পুরোনো Secret আবার দেখানো হয় না।';
}
async function loadGatewaySettings() {
  if (!adminOnly) return;
  try {
    const result = await api('/api/payment-gateways');
    gatewayConfigs = result.gateways || {};
    showGatewayProvider();
  } catch (error) { $('gatewayStatus').textContent = error.message; }
}
$('gatewayProvider').addEventListener('change', showGatewayProvider);
gatewayForm.addEventListener('submit', async e => {
  e.preventDefault();
  const provider = $('gatewayProvider').value;
  const credentials = {};
  gatewayFieldsForProvider(provider).forEach(key => {
    const field = gatewayForm.elements[key];
    if (field && field.value.trim()) credentials[key] = field.value;
  });
  const payload = {merchantId:$('gatewayMerchantId').value.trim(), enabled:$('gatewayEnabled').value === 'true', credentials};
  try {
    const result = await api('/api/payment-gateways/' + provider, {method:'PUT', body:JSON.stringify(payload)});
    toast(result.message || 'গেটওয়ে সেটিংস সংরক্ষিত হয়েছে');
    await loadGatewaySettings();
  } catch (error) { toast(error.message); }
});
function gatewayFieldsForProvider(provider) {
  return provider === 'bkash' ? ['appKey','appSecret','username','password'] : ['merchantPrivateKey','pgPublicKey'];
}

$('teacherForm').addEventListener('submit',async e=>{
 e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());
 try{const result=await api('/api/staff',{method:'POST',body:JSON.stringify(data)});e.currentTarget.reset();toast('শিক্ষক অ্যাকাউন্ট তৈরি হয়েছে: '+result.staff.name);}
 catch(error){toast(error.message);}
});
async function imageFileToDataUrl(file) {
  if (!file) return null;
  if (!['image/png','image/jpeg','image/webp','image/gif'].includes(file.type)) throw new Error('PNG, JPG, WebP বা GIF ছবি নির্বাচন করুন');
  if (file.size > 1.5 * 1024 * 1024) throw new Error('প্রতিটি ছবির সাইজ সর্বোচ্চ ১.৫ MB হতে পারবে');
  return await new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result));
    reader.onerror = () => reject(new Error('ছবি পড়া যায়নি, আবার চেষ্টা করুন'));
    reader.readAsDataURL(file);
  });
}
function connectImageUpload(inputId, previewId) {
  const input = $(inputId);
  if (!input) return;
  input.addEventListener('change', async () => {
    const file = input.files && input.files[0];
    if (!file) return;
    try { setImagePreview(previewId, await imageFileToDataUrl(file)); }
    catch (error) { input.value = ''; toast(error.message); }
  });
}
connectImageUpload('schoolLogoUpload', 'schoolLogoPreview');
connectImageUpload('schoolCoverUpload', 'schoolCoverPreview');
connectImageUpload('siteLogoUpload', 'siteLogoPreview');
connectImageUpload('siteHeroUpload', 'siteHeroPreview');
function clearBrandImage(buttonId, inputId, hiddenName, previewId) {
  $(buttonId)?.addEventListener('click', () => {
    const input = $(inputId);
    if (input) input.value = '';
    const hidden = document.querySelector('#settingsForm [name="' + hiddenName + '"], #siteBrandingForm [name="' + hiddenName + '"]');
    if (hidden) hidden.value = '';
    setImagePreview(previewId, '');
    settings[hiddenName] = '';
    toast('ছবিটি সরানো হয়েছে; পরিবর্তন সংরক্ষণ করুন');
  });
}
clearBrandImage('clearSchoolLogo','schoolLogoUpload','logoUrl','schoolLogoPreview');
clearBrandImage('clearSchoolCover','schoolCoverUpload','schoolCoverUrl','schoolCoverPreview');
clearBrandImage('clearSiteLogo','siteLogoUpload','siteLogoUrl','siteLogoPreview');
clearBrandImage('clearSiteHero','siteHeroUpload','siteHeroImageUrl','siteHeroPreview');
$('settingsForm').addEventListener('submit', async e => {
  e.preventDefault();
  try {
    const data = Object.fromEntries(new FormData(e.currentTarget).entries());
    const logo = await imageFileToDataUrl($('schoolLogoUpload').files[0]);
    const cover = await imageFileToDataUrl($('schoolCoverUpload').files[0]);
    if (logo) data.logoUrl = logo;
    if (cover) data.schoolCoverUrl = cover;
    data.academicYear = Number(data.academicYear);
    const result = await api('/api/settings', {method:'PUT',body:JSON.stringify(data)});
    settings = {...settings,...result.settings,academicYear:Number(result.settings.academicYear || DEFAULT_SETTINGS.academicYear)};
    $('schoolLogoUpload').value = ''; $('schoolCoverUpload').value = '';
    renderSettings(); toast('স্কুলের সেটিংস সার্ভারে সংরক্ষণ হয়েছে');
  } catch (error) { toast(error.message); }
});
$('siteBrandingForm').addEventListener('submit', async e => {
  e.preventDefault();
  try {
    const data = Object.fromEntries(new FormData(e.currentTarget).entries());
    const logo = await imageFileToDataUrl($('siteLogoUpload').files[0]);
    const hero = await imageFileToDataUrl($('siteHeroUpload').files[0]);
    if (logo) data.siteLogoUrl = logo;
    if (hero) data.siteHeroImageUrl = hero;
    const result = await api('/api/platform-branding', {method:'PUT',body:JSON.stringify(data)});
    settings = {...settings,...result.settings};
    $('siteLogoUpload').value = ''; $('siteHeroUpload').value = '';
    renderSettings(); toast('মূল ওয়েবসাইটের ব্র্যান্ডিং সংরক্ষণ হয়েছে');
  } catch (error) { toast(error.message); }
});
$('showStudentForm').addEventListener('click', () => $('studentForm').classList.toggle('hidden'));
$('cancelStudent').addEventListener('click', () => { $('studentForm').reset(); $('studentForm').classList.add('hidden'); });
function money(value) { return '৳' + Number(value || 0).toLocaleString('en-BD',{maximumFractionDigits:2}); }
function fillFeeStudents() {
  const feeSelect=$('feeStudent');
  const ledgerSelect=$('ledgerStudent');
  if(feeSelect) feeSelect.innerHTML='<option value="">শিক্ষার্থী নির্বাচন করুন</option>';
  if(ledgerSelect) ledgerSelect.innerHTML='<option value="">সব শিক্ষার্থী</option>';
  students.forEach(st=>{
    const label=st.name+' — '+st.class_name+', রোল '+st.roll;
    [feeSelect,ledgerSelect].forEach(select=>{
      if(!select)return;
      const option=document.createElement('option');option.value=st.id;option.textContent=label;select.appendChild(option);
    });
  });
}
let currentFees = [];
function renderFees(fees) {
  currentFees = fees;
  const total=fees.reduce((n,f)=>n+Number(f.amount),0), collected=fees.reduce((n,f)=>n+Number(f.paid_amount),0);
  $('feeTotal').textContent=money(total); $('feeCollected').textContent=money(collected); $('feeDue').textContent=money(total-collected);
  const search = ($('feeSearch')?.value || '').trim().toLocaleLowerCase();
  const statusFilter = $('feeStatusFilter')?.value || 'all';
  const filteredFees = fees.filter(f => {
    const remaining = Number(f.amount) - Number(f.paid_amount);
    const status = remaining <= 0 ? 'paid' : Number(f.paid_amount) > 0 ? 'partial' : 'unpaid';
    const searchable = [f.student_name, f.description, f.fee_type, f.billing_period, f.class_name, f.roll]
      .map(value => String(value ?? '')).join(' ').toLocaleLowerCase();
    return (!search || searchable.includes(search)) && (statusFilter === 'all' || status === statusFilter);
  });
  const body=$('feeRows'); body.innerHTML='';
  $('emptyFees').classList.toggle('hidden',fees.length>0);
  $('noFeeMatches').classList.toggle('hidden',fees.length===0 || filteredFees.length>0);
  const feeResultCount=$('feeResultCount');
  if(feeResultCount) feeResultCount.textContent=(search || statusFilter!=='all')
    ? `দেখানো হচ্ছে ${filteredFees.length.toLocaleString('en-BD')} / ${fees.length.toLocaleString('en-BD')}টি ফি`
    : `মোট ${fees.length.toLocaleString('en-BD')}টি ফি`;
  filteredFees.forEach(f=>{
    const tr=document.createElement('tr');
    const values=[f.student_name,`${f.description} (${f.fee_type||'other'})`,money(f.amount),money(f.paid_amount),money(Number(f.amount)-Number(f.paid_amount)),f.status==='paid'?'পরিশোধিত':f.status==='partial'?'আংশিক':'বকেয়া'];
    values.forEach(v=>{const td=document.createElement('td');td.textContent=v??'—';tr.appendChild(td);});
    const action=document.createElement('td');
    if(Number(f.amount)>Number(f.paid_amount)){
      const btn=document.createElement('button');btn.className='primary';btn.textContent='পেমেন্ট নিন';
      btn.addEventListener('click',()=>recordFeePayment(f));action.appendChild(btn);
    } else { action.textContent='—'; }
    const receipt=document.createElement('button');receipt.className='secondary';receipt.style.marginLeft='6px';receipt.textContent='রসিদ';
    receipt.addEventListener('click',()=>showFeeHistory(f));action.appendChild(receipt);
    tr.appendChild(action);body.appendChild(tr);
  });
}
async function loadFees() {
  if(!financeRole)return;
  try { const feeResult=await api('/api/fees'); renderFees(feeResult.fees||[]); }
  catch(error){toast(error.message);}
  await loadFeeLedger();
}
async function loadFeeLedger() {
  if(!financeRole)return;
  try {
    const params=new URLSearchParams();
    const from=$('ledgerFrom').value,to=$('ledgerTo').value,studentId=$('ledgerStudent').value;
    if(from)params.set('from',from);
    if(to)params.set('to',to);
    if(studentId)params.set('student_id',studentId);
    const suffix=params.toString()?'?'+params.toString():'';
    const result=await api('/api/reports/fee-ledger'+suffix);
    $('ledgerPaymentCount').textContent=Number(result.total.payment_count||0).toLocaleString('en-BD');
    $('ledgerCollected').textContent=money(result.total.collected);
    const methodNames={cash:'নগদ',bank:'ব্যাংক',bkash:'বিকাশ',nagad:'নগদ'};
    $('ledgerMethods').textContent=(result.byMethod||[]).map(row=>methodNames[row.method]||row.method).join(' · ')||'—';
    const body=$('ledgerRows');body.innerHTML='';
    const payments=result.payments||[];
    $('emptyLedger').classList.toggle('hidden',payments.length>0);
    payments.forEach(payment=>{
      const tr=document.createElement('tr');
      [payment.created_at,payment.receipt_no,payment.student_name,payment.description,payment.method,money(payment.amount)].forEach(value=>{
        const td=document.createElement('td');td.textContent=value??'—';tr.appendChild(td);
      });
      const action=document.createElement('td'),button=document.createElement('button');
      button.className='secondary';button.textContent='দেখুন';
      button.addEventListener('click',async()=>{
        try {
          const data=await api('/api/fees/'+payment.fee_id+'/receipt/'+encodeURIComponent(payment.receipt_no));
          const r=data.receipt;
          alert(['রসিদ: '+r.receipt_no,'শিক্ষার্থী: '+r.student_name,'শ্রেণি: '+r.class_name+' · রোল '+r.roll,'ফি: '+r.description,'জমা: '+money(r.amount),'মাধ্যম: '+r.method,'তারিখ: '+r.created_at,'গ্রহণকারী: '+(r.received_by_name||'—')].join(String.fromCharCode(10)));
        } catch(error){toast(error.message);}
      });
      action.appendChild(button);tr.appendChild(action);body.appendChild(tr);
    });
  } catch(error){toast(error.message);}
}
$('ledgerFilter').addEventListener('submit',event=>{event.preventDefault();loadFeeLedger();});
$('refreshLedger').addEventListener('click',loadFeeLedger);
async function recordFeePayment(fee) {
  const remaining=Number(fee.amount)-Number(fee.paid_amount);
  const raw=prompt(`কত টাকা গ্রহণ করা হয়েছে? বাকি: ${money(remaining)}`,String(remaining));
  if(raw===null)return;
  const amount=Number(raw);if(!Number.isFinite(amount)||amount<=0){toast('সঠিক টাকার পরিমাণ লিখুন');return;}if(amount>remaining){toast('জমার পরিমাণ বকেয়া টাকার বেশি হতে পারবে না');return;}
  const methodRaw=prompt('পেমেন্ট মাধ্যম লিখুন: cash / bank / bkash / nagad','cash');
  if(methodRaw===null)return;
  const method=methodRaw.trim().toLowerCase();
  if(!['cash','bank','bkash','nagad'].includes(method)){toast('মাধ্যম লিখুন cash, bank, bkash অথবা nagad');return;}
  const reference=prompt('ট্রানজেকশন আইডি (না থাকলে ফাঁকা রাখুন)','')||'';
  try {
    const result=await api(`/api/fees/${fee.id}/payment`,{method:'POST',body:JSON.stringify({amount,method,reference})});
    toast(`পেমেন্ট সংরক্ষিত। রসিদ নম্বর: ${result.receipt.receipt_no}`); await loadFees();
  } catch(error){toast(error.message);}
}
async function showFeeHistory(fee) {
  try {
    const result=await api(`/api/fees/${fee.id}/payments`);
    const lines=(result.payments||[]).map(p=>`${p.receipt_no} — ${money(p.amount)} — ${p.method} — ${p.created_at}`);
    alert(lines.length?lines.join('\\n'):'এই ফি-এর কোনো পেমেন্ট রেকর্ড নেই।');
  } catch(error){toast(error.message);}
}
$('feeForm').addEventListener('submit',async e=>{
  e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());data.amount=Number(data.amount);
  try{await api('/api/fees',{method:'POST',body:JSON.stringify(data)});e.currentTarget.reset();toast('ফি যোগ হয়েছে');await loadFees();}
  catch(error){toast(error.message);}
});
$('refreshFees').addEventListener('click',loadFees);
$('feeSearch').addEventListener('input',()=>renderFees(currentFees));
$('feeStatusFilter').addEventListener('change',()=>renderFees(currentFees));
$('studentForm').addEventListener('submit', async e => {
  e.preventDefault();
  const data = new FormData(e.currentTarget);
  try {
    await api('/api/students', {method:'POST',body:JSON.stringify({name:data.get('name'),class_name:data.get('className'),roll:data.get('roll'),guardian_phone:data.get('phone'),email:data.get('email'),password:data.get('password')})});
    await refreshStudents(); e.currentTarget.reset(); e.currentTarget.classList.add('hidden'); toast('শিক্ষার্থীর তথ্য সার্ভারে সংরক্ষণ হয়েছে');
  } catch (error) { toast(error.message); }
});
async function refreshStudents() {
  const result = await api('/api/students?status=all');
  students = result.students || []; renderStudents(); fillFeeStudents();
}
async function loadStudentPortal() {
  const data=await api('/api/student/me'), st=data.student;
  $('studentProfile').textContent=`${st.name} · ${st.class_name} · রোল ${st.roll} · আইডি ${st.student_code||st.id}`;
  const attendanceRecords=data.attendance||[], present=attendanceRecords.filter(x=>['present','late'].includes(x.status)).length;
  $('studentAttendanceRate').textContent=attendanceRecords.length?Math.round(present/attendanceRecords.length*100)+'%':'—';
  const feeRecords=data.fees||[], due=feeRecords.reduce((n,f)=>n+Math.max(0,Number(f.amount)-Number(f.paid_amount)),0);
  $('studentDueTotal').textContent=money(due);
  const resultsForAverage=data.results||[], averageMax=resultsForAverage.reduce((n,r)=>n+Number(r.max_marks||0),0),averageMarks=resultsForAverage.reduce((n,r)=>n+Number(r.marks||0),0);
  $('studentAverage').textContent=averageMax?Math.round(averageMarks/averageMax*100)+'%':'—';
  const feeTable=$('studentFeeRows');feeTable.innerHTML='';
  (data.fees||[]).forEach(f=>{const tr=document.createElement('tr');[f.description,money(f.amount),money(f.paid_amount),money(Number(f.amount)-Number(f.paid_amount)),f.status==='paid'?'পরিশোধিত':f.status==='partial'?'আংশিক':'বকেয়া'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.appendChild(td);});feeTable.appendChild(tr);});
  const results=$('studentResultRows');results.innerHTML='';(data.results||[]).forEach(r=>{const tr=document.createElement('tr');[r.exam_name,r.subject,r.marks,r.max_marks].forEach(v=>{const td=document.createElement('td');td.textContent=v??'—';tr.appendChild(td);});results.appendChild(tr);});
  const attendanceTable=$('studentAttendanceRows');attendanceTable.innerHTML='';(data.attendance||[]).forEach(r=>{const tr=document.createElement('tr');[r.attendance_date,r.status,r.note||'—'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.appendChild(td);});attendanceTable.appendChild(tr);});
  $('studentHomework').textContent=(data.homework||[]).map(h=>h.title+' · '+h.subject+' · '+(h.due_date||'তারিখ নেই')).join(' | ')||'এখনো কোনো হোমওয়ার্ক নেই';
  const routine=$('studentRoutineRows');routine.innerHTML='';(data.timetable||[]).forEach(r=>{const tr=document.createElement('tr');[r.weekday,r.period,r.subject,[r.starts_at,r.ends_at].filter(Boolean).join('–')||'—',r.room||'—'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.appendChild(td);});routine.appendChild(tr);});
}
async function loadTeacherPortal() {
  const data=await api('/api/teacher/me');
  $('teacherProfile').textContent=data.teacher.name+' · '+data.teacher.designation;
  $('teacherClasses').textContent='দায়িত্বপ্রাপ্ত ক্লাস: '+((data.classes||[]).join(', ')||'এখনো ক্লাস বরাদ্দ হয়নি। অ্যাডমিনকে রুটিনে দায়িত্ব দিতে বলুন।');
  const select=$('teacherClass');select.innerHTML='<option value="">ক্লাস নির্বাচন করুন</option>';
  (data.classes||[]).forEach(c=>{const o=document.createElement('option');o.value=c;o.textContent=c;select.appendChild(o);});
  const date=$('teacherDate');date.value=new Date().toISOString().slice(0,10);
  const routine=await api('/api/teacher/timetable');const body=$('teacherRoutineRows');body.innerHTML='';
  (routine.timetable||[]).forEach(r=>{const tr=document.createElement('tr');[r.class_name,r.weekday,r.period,r.subject,[r.starts_at,r.ends_at].filter(Boolean).join('–')||'—',r.room||'—'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.appendChild(td);});body.appendChild(tr);});
  await loadTeacherExams();
}


// Teacher dashboard workflows
let teacherStudents=[];
async function loadTeacherAttendance(){
 const className=$('teacherClass').value,date=$('teacherDate').value;
 if(!className||!date){toast('ক্লাস ও তারিখ নির্বাচন করুন');return;}
 try{const data=await api('/api/teacher/attendance?class_name='+encodeURIComponent(className)+'&date='+encodeURIComponent(date));const body=$('teacherAttendanceRows');body.innerHTML='';$('teacherAttendanceEmpty').classList.toggle('hidden',data.students.length>0);
 data.students.forEach(st=>{const tr=document.createElement('tr');const roll=document.createElement('td');roll.textContent=st.roll;const name=document.createElement('td');name.textContent=st.name;const cell=document.createElement('td');const select=document.createElement('select');select.dataset.studentId=st.id;[['present','উপস্থিত'],['absent','অনুপস্থিত'],['late','বিলম্ব'],['leave','ছুটি']].forEach(([v,l])=>{const o=document.createElement('option');o.value=v;o.textContent=l;select.appendChild(o);});select.value=st.status||'present';cell.appendChild(select);tr.append(roll,name,cell);body.appendChild(tr);});
 teacherStudents=data.students;
 const studentSelect=$('teacherMarkStudent');studentSelect.innerHTML='<option value="">শিক্ষার্থী নির্বাচন</option>';data.students.forEach(st=>{const o=document.createElement('option');o.value=st.id;o.textContent=st.name+' — '+st.roll;studentSelect.appendChild(o);});
 }catch(e){toast(e.message);}
}
$('loadTeacherAttendance').addEventListener('click',loadTeacherAttendance);
$('saveTeacherAttendance').addEventListener('click',async()=>{const date=$('teacherDate').value;const records=[...$('teacherAttendanceRows').querySelectorAll('select[data-student-id]')].map(x=>({student_id:Number(x.dataset.studentId),status:x.value}));if(!records.length){toast('আগে শিক্ষার্থী লোড করুন');return;}try{await api('/api/attendance/bulk',{method:'POST',body:JSON.stringify({date,records})});toast('উপস্থিতি সংরক্ষণ হয়েছে');}catch(e){toast(e.message);}});
$('teacherHomeworkForm').addEventListener('submit',async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());data.class_name=$('teacherClass').value;if(!data.class_name){toast('ক্লাস নির্বাচন করুন');return;}try{await api('/api/homework',{method:'POST',body:JSON.stringify(data)});e.currentTarget.reset();toast('হোমওয়ার্ক প্রকাশ হয়েছে');}catch(err){toast(err.message);}});
$('teacherExamForm').addEventListener('submit',async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());data.class_name=$('teacherClass').value;if(!data.class_name){toast('ক্লাস নির্বাচন করুন');return;}try{const r=await api('/api/exams',{method:'POST',body:JSON.stringify(data)});e.currentTarget.reset();await loadTeacherExams();$('teacherExamSelect').value=r.exam.id;toast('পরীক্ষা তৈরি হয়েছে');}catch(err){toast(err.message);}});
async function loadTeacherExams(){try{const r=await api('/api/exams');const sel=$('teacherExamSelect');sel.innerHTML='<option value="">পরীক্ষা নির্বাচন</option>';(r.exams||[]).filter(x=>x.class_name===$('teacherClass').value).forEach(x=>{const o=document.createElement('option');o.value=x.id;o.textContent=x.name+' · '+(x.exam_date||'তারিখ নেই');sel.appendChild(o);});}catch(e){toast(e.message);}}
$('teacherMarksForm').addEventListener('submit',async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());data.marks=Number(data.marks);data.max_marks=Number(data.max_marks);try{await api('/api/results',{method:'POST',body:JSON.stringify(data)});toast('নম্বর সংরক্ষণ হয়েছে');e.currentTarget.reset();}catch(err){toast(err.message);}});
$('teacherClass').addEventListener('change',async()=>{await loadTeacherAttendance();await loadTeacherExams();});
$('routineAssignForm').addEventListener('submit',async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.currentTarget).entries());data.period=Number(data.period);try{await api('/api/timetable',{method:'POST',body:JSON.stringify(data)});toast('শিক্ষকের ক্লাস রুটিন বরাদ্দ হয়েছে');}catch(err){toast(err.message);}});
async function loadRoutineTeachers(){try{const r=await api('/api/staff');const sel=$('routineTeacher');sel.innerHTML='<option value="">শিক্ষক নির্বাচন</option>';(r.staff||[]).filter(x=>x.active&&x.user_id).forEach(x=>{const o=document.createElement('option');o.value=x.id;o.textContent=x.name+' — '+x.designation;sel.appendChild(o);});}catch(e){toast(e.message);}}


let currentResults = [];
let currentExams = [];
function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
}
async function loadResultsWorkspace() {
  if (!adminOnly) return;
  try {
    const [examData, resultData] = await Promise.all([api('/api/exams'), api('/api/results')]);
    currentExams = examData.exams || [];
    currentResults = resultData.results || [];
    [$('resultExamFilter'), $('marksheetExam'), $('adminMarksExam')].forEach((select, index) => {
      const selected = select.value;
      select.innerHTML = index === 0 ? '<option value="">সব পরীক্ষা</option>' : '<option value="">পরীক্ষা নির্বাচন করুন</option>';
      currentExams.forEach(exam => {
        const option = document.createElement('option');
        option.value = exam.id;
        option.textContent = exam.name + ' · ' + exam.class_name + (exam.exam_date ? ' · ' + exam.exam_date : '');
        select.appendChild(option);
      });
      if ([...select.options].some(option => option.value === selected)) select.value = selected;
    });
    [$('resultStudentFilter'), $('marksheetStudent')].forEach((select, index) => {
      const selected = select.value;
      select.innerHTML = index === 0 ? '<option value="">সব শিক্ষার্থী</option>' : '<option value="">শিক্ষার্থী নির্বাচন করুন</option>';
      students.forEach(student => {
        const option = document.createElement('option');
        option.value = student.id;
        option.textContent = student.name + ' — ' + student.class_name + ', রোল ' + student.roll;
        select.appendChild(option);
      });
      if ([...select.options].some(option => option.value === selected)) select.value = selected;
    });
    const classSelect = $('adminExamClass');
    const selectedClass = classSelect.value;
    classSelect.innerHTML = '<option value="">শ্রেণি নির্বাচন করুন</option>';
    [...new Set(students.map(student => student.class_name).filter(Boolean))].sort().forEach(className => {
      const option = document.createElement('option'); option.value = className; option.textContent = className; classSelect.appendChild(option);
    });
    if ([...classSelect.options].some(option => option.value === selectedClass)) classSelect.value = selectedClass;
    refreshAdminMarksStudents();
    renderResultsTable();
  } catch (error) { toast(error.message); }
}
function renderResultsTable() {
  const examId = $('resultExamFilter').value;
  const studentId = $('resultStudentFilter').value;
  const search = $('resultSearch').value.trim().toLocaleLowerCase();
  const filtered = currentResults.filter(result => {
    const haystack = [result.student_name, result.class_name, result.roll, result.exam_name, result.subject]
      .map(value => String(value ?? '')).join(' ').toLocaleLowerCase();
    return (!examId || String(result.exam_id) === examId)
      && (!studentId || String(result.student_id) === studentId)
      && (!search || haystack.includes(search));
  });
  const body = $('resultRows');
  body.innerHTML = '';
  $('emptyResults').classList.toggle('hidden', currentResults.length > 0);
  $('noResultMatches').classList.toggle('hidden', currentResults.length === 0 || filtered.length > 0);
  $('resultCount').textContent = 'দেখানো হচ্ছে ' + filtered.length.toLocaleString('en-BD') + ' / ' + currentResults.length.toLocaleString('en-BD') + 'টি বিষয়ভিত্তিক ফলাফল';
  filtered.forEach(result => {
    const tr = document.createElement('tr');
    const percent = Number(result.max_marks) > 0 ? Number(result.marks) / Number(result.max_marks) * 100 : 0;
    const values = [result.student_name, (result.class_name || '—') + ' / ' + (result.roll ?? '—'), result.exam_name, result.subject, result.marks + ' / ' + result.max_marks, percent.toFixed(2) + '%'];
    values.forEach(value => { const td = document.createElement('td'); td.textContent = value ?? '—'; tr.appendChild(td); });
    const action = document.createElement('td');
    const button = document.createElement('button');
    button.className = 'secondary';
    button.textContent = 'মার্কশিট';
    button.addEventListener('click', () => {
      $('marksheetExam').value = String(result.exam_id);
      $('marksheetStudent').value = String(result.student_id);
      $('marksheetForm').requestSubmit();
    });
    action.appendChild(button); tr.appendChild(action); body.appendChild(tr);
  });
}
async function loadAndRenderMarksheet(examId, studentId) {
  const output = $('marksheetOutput');
  output.classList.remove('hidden');
  output.textContent = 'মার্কশিট লোড হচ্ছে…';
  const data = await api('/api/reports/marksheet?exam_id=' + encodeURIComponent(examId) + '&student_id=' + encodeURIComponent(studentId));
  const student = data.student, exam = data.exam, subjects = data.subjects || [];
  const totalMarks = data.totalMarks || 0, totalMaxMarks = data.totalMaxMarks || 0;
  const percentage = data.percentage || 0, gpa = data.gpa || 0, grade = data.grade || 'N/A';
  const rows = subjects.map(subject => '<tr><td>' + escapeHtml(subject.subject) + '</td><td>' + escapeHtml(subject.marks) + '</td><td>' + escapeHtml(subject.max_marks) + '</td><td>' + Number(subject.percentage || 0).toFixed(2) + '%</td><td>' + escapeHtml(subject.letter || '—') + '</td><td>' + Number(subject.point || 0).toFixed(2) + '</td></tr>').join('');
  output.innerHTML = '<div class="marksheet-heading"><div><p class="eyebrow">ACADEMIC REPORT</p><h3>' + escapeHtml(settings.schoolName || 'School Management System') + '</h3><p>' + escapeHtml(exam.name) + ' · ' + escapeHtml(exam.exam_date || 'তারিখ নির্ধারিত নয়') + '</p></div><span class="pill">মার্কশিট</span></div>' +
    '<div class="marksheet-student"><p><b>শিক্ষার্থী:</b> ' + escapeHtml(student.name) + '</p><p><b>শ্রেণি:</b> ' + escapeHtml(student.class_name) + '</p><p><b>রোল:</b> ' + escapeHtml(student.roll) + '</p><p><b>শিক্ষাবর্ষ:</b> ' + escapeHtml(exam.academic_year || settings.academicYear) + '</p></div>' +
    '<div class="table-wrap"><table><thead><tr><th>বিষয়</th><th>প্রাপ্ত নম্বর</th><th>পূর্ণমান</th><th>শতকরা</th><th>গ্রেড</th><th>গ্রেড পয়েন্ট</th></tr></thead><tbody>' + (rows || '<tr><td colspan="6">এই পরীক্ষার জন্য কোনো নম্বর পাওয়া যায়নি।</td></tr>') + '</tbody></table></div>' +
    '<div class="marksheet-summary"><div><span>মোট নম্বর</span><strong>' + escapeHtml(totalMarks) + ' / ' + escapeHtml(totalMaxMarks) + '</strong></div><div><span>শতকরা</span><strong>' + Number(percentage).toFixed(2) + '%</strong></div><div><span>GPA</span><strong>' + Number(gpa).toFixed(2) + '</strong></div><div><span>সামগ্রিক গ্রেড</span><strong>' + escapeHtml(grade) + '</strong></div></div>' +
    '<div class="form-actions marksheet-actions"><button class="primary" type="button" id="printMarksheet">মার্কশিট প্রিন্ট করুন</button></div>';
  $('printMarksheet').addEventListener('click', () => {
    const printWindow = window.open('', '_blank');
    if (!printWindow) { toast('প্রিন্ট উইন্ডো খোলার অনুমতি দিন'); return; }
    const printable = output.innerHTML.replace(/<div class="form-actions marksheet-actions">[\s\S]*?<\/div>/, '');
    printWindow.document.write('<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>মার্কশিট - ' + escapeHtml(student.name) + '</title><style>body{font-family:Arial,sans-serif;color:#17323d;padding:24px;max-width:900px;margin:auto}h3{margin:0 0 8px}p{margin:6px 0}.marksheet-heading{display:flex;justify-content:space-between;border-bottom:2px solid #0f766e;padding-bottom:14px}.marksheet-student{display:grid;grid-template-columns:1fr 1fr;gap:4px 18px;margin:18px 0}table{width:100%;border-collapse:collapse;margin:14px 0}th,td{border:1px solid #cbd8dc;padding:9px;text-align:left}.marksheet-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:18px}.marksheet-summary div{border:1px solid #d5e1e4;padding:12px;border-radius:8px}.marksheet-summary span,.marksheet-summary strong{display:block}.marksheet-summary span{font-size:12px;color:#60747c}.marksheet-summary strong{margin-top:7px;font-size:18px}@media print{body{padding:0}}</style></head><body>' + printable + '<script>window.onload=()=>window.print()<\/script></body></html>');
    printWindow.document.close();
  });
}
function refreshAdminMarksStudents() {
  const select = $('adminMarksStudent');
  const exam = currentExams.find(item => String(item.id) === $('adminMarksExam').value);
  const previous = select.value;
  select.innerHTML = '<option value="">শিক্ষার্থী নির্বাচন করুন</option>';
  students.filter(student => !exam || student.class_name === exam.class_name).forEach(student => {
    const option = document.createElement('option');
    option.value = student.id;
    option.textContent = student.name + ' — ' + student.class_name + ', রোল ' + student.roll;
    select.appendChild(option);
  });
  if ([...select.options].some(option => option.value === previous)) select.value = previous;
}
$('adminMarksExam').addEventListener('change', refreshAdminMarksStudents);
$('adminExamForm').addEventListener('submit', async event => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(event.currentTarget).entries());
  if (data.academic_year) data.academic_year = Number(data.academic_year);
  try {
    const result = await api('/api/exams', {method:'POST', body:JSON.stringify(data)});
    event.currentTarget.reset();
    await loadResultsWorkspace();
    $('adminMarksExam').value = String(result.exam.id);
    refreshAdminMarksStudents();
    toast('পরীক্ষা তৈরি হয়েছে');
  } catch (error) { toast(error.message); }
});
$('adminMarksForm').addEventListener('submit', async event => {
  event.preventDefault();
  const data = Object.fromEntries(new FormData(event.currentTarget).entries());
  data.exam_id = Number(data.exam_id);
  data.student_id = Number(data.student_id);
  data.marks = Number(data.marks);
  data.max_marks = Number(data.max_marks);
  if (data.marks < 0 || data.max_marks <= 0 || data.marks > data.max_marks) { toast('প্রাপ্ত নম্বর পূর্ণমানের বেশি হতে পারবে না'); return; }
  const exam = currentExams.find(item => Number(item.id) === data.exam_id);
  const student = students.find(item => Number(item.id) === data.student_id);
  if (!exam || !student || exam.class_name !== student.class_name) { toast('পরীক্ষা ও শিক্ষার্থীর শ্রেণি মিলছে না'); return; }
  try {
    await api('/api/results', {method:'POST', body:JSON.stringify(data)});
    event.currentTarget.reset();
    refreshAdminMarksStudents();
    await loadResultsWorkspace();
    toast('নম্বর সংরক্ষণ হয়েছে');
  } catch (error) { toast(error.message); }
});
$('resultExamFilter').addEventListener('change', renderResultsTable);
$('resultStudentFilter').addEventListener('change', renderResultsTable);
$('resultSearch').addEventListener('input', renderResultsTable);
$('refreshResults').addEventListener('click', async () => { await refreshStudents(); await loadResultsWorkspace(); });
$('marksheetForm').addEventListener('submit', async event => {
  event.preventDefault();
  const data = new FormData(event.currentTarget);
  try { await loadAndRenderMarksheet(data.get('exam_id'), data.get('student_id')); }
  catch (error) { $('marksheetOutput').textContent = error.message; toast(error.message); }
});


let libraryBooks = [], libraryLoans = [], inventoryItems = [];
function setOptions(select, rows, labelFn, placeholder) {
  if (!select) return;
  const previous = select.value;
  select.replaceChildren(new Option(placeholder, ''));
  rows.forEach(row => select.add(new Option(labelFn(row), String(row.id))));
  if ([...select.options].some(option => option.value === previous)) select.value = previous;
}
function renderLibraryBooks() {
  const q = ($('librarySearch')?.value || '').trim().toLocaleLowerCase();
  const rows = libraryBooks.filter(b => [b.title,b.author,b.isbn,b.category].some(v => String(v || '').toLocaleLowerCase().includes(q)));
  $('libraryBookRows').replaceChildren();
  $('emptyLibraryBooks').classList.toggle('hidden', rows.length > 0);
  $('libraryBookResultCount').textContent = `দেখানো হচ্ছে ${rows.length} / ${libraryBooks.length}টি বই`;
  $('libraryBookCount').textContent = `মোট ${libraryBooks.length}টি বই`;
  rows.forEach(book => {
    const tr = document.createElement('tr');
    [book.title,book.author || '—',book.category || '—',book.isbn || '—',book.copies_total,book.copies_available].forEach(value => { const td=document.createElement('td');td.textContent=value ?? '—';tr.appendChild(td); });
    $('libraryBookRows').appendChild(tr);
  });
  setOptions($('libraryLoanBook'), libraryBooks.filter(b => Number(b.copies_available) > 0), b => `${b.title} (উপলব্ধ ${b.copies_available})`, 'বই নির্বাচন');
}
function renderLibraryLoans() {
  const body = $('libraryLoanRows'); body.replaceChildren();
  $('emptyLibraryLoans').classList.toggle('hidden', libraryLoans.length > 0);
  libraryLoans.forEach(loan => {
    const tr=document.createElement('tr');
    [loan.book_title,loan.student_name,loan.class_name,loan.issued_on,loan.due_on].forEach(value=>{const td=document.createElement('td');td.textContent=value || '—';tr.appendChild(td);});
    const status=document.createElement('td');status.textContent=loan.returned_on ? 'ফেরত হয়েছে' : 'ইস্যু করা আছে';tr.appendChild(status);
    const action=document.createElement('td');
    if (canManageLibrary && !loan.returned_on) { const btn=document.createElement('button');btn.className='secondary';btn.textContent='ফেরত নিন';btn.addEventListener('click',async()=>{if(!confirm('বইটি ফেরত নেওয়া হয়েছে নিশ্চিত?'))return;try{await api('/api/library/loans/'+loan.id+'/return',{method:'POST'});await loadLibrary();toast('বই ফেরত নেওয়া হয়েছে');}catch(e){toast(e.message);}});action.appendChild(btn); } else action.textContent=loan.returned_on || '—';
    tr.appendChild(action);body.appendChild(tr);
  });
}
async function loadLibrary() {
  if (!canSeeLibrary) return;
  setTodayDefaults();
  try {
    const [books, loans] = await Promise.all([api('/api/library/books'),api('/api/library/loans')]);
    libraryBooks=books.books || []; libraryLoans=loans.loans || [];
    renderLibraryBooks(); renderLibraryLoans();
    setOptions($('libraryLoanStudent'), students.filter(s => s.status !== 'inactive'), s => `${s.name} — ${s.class_name}, রোল ${s.roll}`, 'শিক্ষার্থী নির্বাচন');
  } catch(e) { toast(e.message); }
}
function renderInventory() {
  const q=($('inventorySearch')?.value || '').trim().toLocaleLowerCase();
  const rows=inventoryItems.filter(item=>[item.item_name,item.category,item.notes].some(v=>String(v||'').toLocaleLowerCase().includes(q)));
  $('inventoryRows').replaceChildren();
  $('emptyInventory').classList.toggle('hidden',rows.length>0);
  $('inventoryCount').textContent=`মোট ${inventoryItems.length}টি আইটেম`;
  $('inventoryResultCount').textContent=`দেখানো হচ্ছে ${rows.length} / ${inventoryItems.length}টি`;
  rows.forEach(item=>{
    const tr=document.createElement('tr');
    [item.item_name,item.category||'—',item.quantity,item.unit||'piece',item.notes||'—',item.updated_at||'—'].forEach(value=>{const td=document.createElement('td');td.textContent=value ?? '—';tr.appendChild(td);});
    const action=document.createElement('td');
    if (['admin','accountant'].includes(user.role)) {
      const btn=document.createElement('button');btn.className='secondary';btn.textContent='স্টক আপডেট';
      btn.addEventListener('click',async()=>{
        const quantity=prompt(`${item.item_name} — নতুন পরিমাণ লিখুন:`,String(item.quantity));
        if(quantity===null)return;
        if(quantity.trim()===''||!Number.isFinite(Number(quantity))||Number(quantity)<0){toast('শূন্য বা তার বেশি সঠিক পরিমাণ দিন');return;}
        try{await api('/api/inventory/'+item.id,{method:'PATCH',body:JSON.stringify({quantity:Number(quantity)})});await loadInventory();toast('স্টক আপডেট হয়েছে');}catch(e){toast(e.message);}
      });action.appendChild(btn);
    } else action.textContent='—';
    tr.appendChild(action);$('inventoryRows').appendChild(tr);
  });
}
async function loadInventory() {
  if (!canSeeInventory) return;
  try { const result=await api('/api/inventory');inventoryItems=result.items||[];renderInventory(); }
  catch(e){toast(e.message);}
}
$('librarySearch').addEventListener('input',renderLibraryBooks);
$('refreshLibrary').addEventListener('click',loadLibrary);
$('libraryBookForm').addEventListener('submit',async event=>{
  event.preventDefault();const data=Object.fromEntries(new FormData(event.currentTarget).entries());data.copies_total=Number(data.copies_total);
  try{await api('/api/library/books',{method:'POST',body:JSON.stringify(data)});event.currentTarget.reset();event.currentTarget.elements.copies_total.value='1';await loadLibrary();toast('বই যোগ হয়েছে');}
  catch(e){toast(e.message);}
});
$('libraryLoanForm').addEventListener('submit',async event=>{
  event.preventDefault();const data=Object.fromEntries(new FormData(event.currentTarget).entries());data.book_id=Number(data.book_id);data.student_id=Number(data.student_id);
  if(data.due_on<data.issued_on){toast('ফেরতের তারিখ ইস্যুর তারিখের আগে হতে পারবে না');return;}
  try{await api('/api/library/loans',{method:'POST',body:JSON.stringify(data)});event.currentTarget.reset();setTodayDefaults();await loadLibrary();toast('বই ইস্যু হয়েছে');}
  catch(e){toast(e.message);}
});
$('inventorySearch').addEventListener('input',renderInventory);
$('refreshInventory').addEventListener('click',loadInventory);
$('inventoryForm').addEventListener('submit',async event=>{
  event.preventDefault();const data=Object.fromEntries(new FormData(event.currentTarget).entries());data.quantity=Number(data.quantity);
  try{await api('/api/inventory',{method:'POST',body:JSON.stringify(data)});event.currentTarget.reset();event.currentTarget.elements.unit.value='piece';event.currentTarget.elements.quantity.value='0';await loadInventory();toast('ইনভেন্টরি আইটেম যোগ হয়েছে');}
  catch(e){toast(e.message);}
});
function setTodayDefaults() {
  const today=new Date();const localDate=new Date(today.getTime()-today.getTimezoneOffset()*60000).toISOString().slice(0,10);
  if ($('libraryIssuedOn') && !$('libraryIssuedOn').value) $('libraryIssuedOn').value=localDate;
  if ($('libraryDueOn') && !$('libraryDueOn').value) {const due=new Date(today);due.setDate(due.getDate()+14);$('libraryDueOn').value=new Date(due.getTime()-due.getTimezoneOffset()*60000).toISOString().slice(0,10);}
}


let saasPlans = [];
function selectSaasPlan() {
  const plan=saasPlans.find(item=>item.code===$('saasPlanCode').value);
  if(!plan)return;
  $('saasPlanMonthly').value=plan.price_monthly;
  $('saasPlanYearly').value=plan.price_yearly;
  $('saasPlanTrial').value=plan.trial_days;
  $('saasPlanStudents').value=plan.max_students ?? '';
  $('saasPlanActive').value=String(!!plan.active);
}
async function loadSaasAdmin() {
  const panel=$('saasOverviewPanel');
  if(!panel||!adminOnly)return;
  try {
    const data=await api('/api/super-admin/overview');
    panel.classList.remove('hidden');
    saasPlans=data.plans||[];
    $('saasOverviewStatus').textContent=data.registrationEnabled
      ? 'স্কুল রেজিস্ট্রেশন চালু আছে।'
      : 'স্কুল রেজিস্ট্রেশন নিরাপত্তা যাচাই শেষ না হওয়া পর্যন্ত বন্ধ আছে।';
    $('saasCounts').innerHTML='';
    [['মোট স্কুল',data.counts?.schools],['অনুমোদনের অপেক্ষায়',data.counts?.pending],['সক্রিয় স্কুল',data.counts?.active],['স্থগিত স্কুল',data.counts?.suspended],['সাবস্ক্রিপশন',data.counts?.subscriptions]].forEach(([label,value])=>{
      const card=document.createElement('div');card.className='stat-card';
      const title=document.createElement('span');title.textContent=label;
      const count=document.createElement('strong');count.textContent=Number(value||0).toLocaleString();
      card.append(title,count);$('saasCounts').appendChild(card);
    });
    $('saasSchools').innerHTML='';
    (data.schools||[]).forEach(school=>{
      const tr=document.createElement('tr');
      [school.name,school.country,school.status,school.created_at].forEach(value=>{const td=document.createElement('td');td.textContent=value||'—';tr.appendChild(td);});
      $('saasSchools').appendChild(tr);
    });
    if(!(data.schools||[]).length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=4;td.textContent='এখনো কোনো স্কুল নেই';tr.appendChild(td);$('saasSchools').appendChild(tr);}
    selectSaasPlan();
  } catch(error) {
    panel.classList.add('hidden');
  }
}
$('saasPlanCode')?.addEventListener('change',selectSaasPlan);
$('saasPlanForm')?.addEventListener('submit',async event=>{
  event.preventDefault();
  const code=$('saasPlanCode').value;
  const maxValue=$('saasPlanStudents').value.trim();
  const body={
    priceMonthly:Number($('saasPlanMonthly').value),
    priceYearly:Number($('saasPlanYearly').value),
    trialDays:Number($('saasPlanTrial').value),
    maxStudents:maxValue===''?null:Number(maxValue),
    active:$('saasPlanActive').value==='true'
  };
  try{
    await api('/api/super-admin/plans/'+encodeURIComponent(code),{method:'PATCH',body:JSON.stringify(body)});
    toast('সাবস্ক্রিপশন প্ল্যান সংরক্ষণ হয়েছে');
    await loadSaasAdmin();
  }catch(error){toast(error.message);}
});

async function init() {
  try {
    const [me, settingsResult, dashboard, publicBrandingResult] = await Promise.all([
      api('/api/auth/me'), api('/api/settings'), api('/api/dashboard'), api('/api/public/branding')
    ]);
    sessionStorage.setItem('sms_user', JSON.stringify(me.user));
    settings = {...DEFAULT_SETTINGS,...settingsResult.settings,...(publicBrandingResult.branding || {}),academicYear:Number(settingsResult.settings.academicYear || DEFAULT_SETTINGS.academicYear)};
    const roleLabel = {admin:'Administrator',teacher:'Teacher',student:'Student',guardian:'Guardian',accountant:'Accountant'};
    document.querySelector('.admin-chip b').textContent = me.user.name;
    document.querySelector('.admin-chip small').textContent = roleLabel[me.user.role] || me.user.role;
    $('studentCount').textContent = dashboard.students;
    $('yearCount').textContent = settings.academicYear;
    renderSettings();
    if (studentOnly) { document.querySelectorAll('.view').forEach(el=>el.classList.add('hidden')); $('studentPortalView').classList.remove('hidden'); $('pageTitle').textContent='আমার প্যানেল'; await loadStudentPortal(); return; }
    if (teacherOnly) { document.querySelectorAll('.view').forEach(el=>el.classList.add('hidden')); $('teacherPortalView').classList.remove('hidden'); $('pageTitle').textContent='টিচার প্যানেল'; await loadTeacherPortal(); await refreshStudents(); return; }
    await refreshStudents();
    if (!adminOnly) { $('settingsView').classList.add('hidden'); $('libraryBookCreatePanel').classList.add('hidden'); }
    if (!canManageLibrary) $('libraryLoanPanel').classList.add('hidden');
    if (canSeeLibrary) { setTodayDefaults(); await loadLibrary(); }
    if (canSeeInventory) { if (user.role !== 'admin') $('inventoryCreatePanel').classList.add('hidden'); await loadInventory(); }
    if (financeRole) await loadFees();
    if (adminOnly) { await loadGatewaySettings(); await loadRoutineTeachers(); await loadSaasAdmin(); }
  } catch (error) { toast(error.message); }
}
init();
