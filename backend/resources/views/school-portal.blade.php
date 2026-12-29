<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>School Portal</title>
<style>
:root{--bg:#f4f6fb;--card:#fff;--ink:#19243b;--muted:#69758a;--line:#e2e7f0;--brand:#3157d5;--bad:#b42318}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}button,input,select,textarea{font:inherit}button{cursor:pointer;border:0;border-radius:9px;padding:10px 13px;font-weight:650}.primary{background:var(--brand);color:#fff}.soft{background:#e9edff;color:#2443b8}.danger{background:#fff0ef;color:var(--bad)}input,select,textarea{width:100%;padding:10px 11px;border:1px solid #d4dbe8;border-radius:9px;background:#fff;color:var(--ink)}textarea{min-height:85px;resize:vertical}label{display:block;font-size:13px;font-weight:650;margin-bottom:5px}.field{margin:11px 0}.muted{color:var(--muted)}.shell{max-width:1280px;margin:auto;padding:18px}.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}.brand{display:flex;align-items:center;gap:10px}.logo{width:42px;height:42px;border-radius:12px;background:#e5eaff;color:var(--brand);display:grid;place-items:center;font-weight:900}.card{background:var(--card);border:1px solid var(--line);border-radius:15px;padding:18px}.login{max-width:440px;margin:7vh auto}.layout{display:grid;grid-template-columns:215px minmax(0,1fr);gap:16px}.sidebar{align-self:start;position:sticky;top:12px}.nav{display:grid;gap:5px;margin-top:14px}.nav button{text-align:left;background:transparent;color:var(--ink)}.nav button.active,.nav button:hover{background:#edf0ff;color:#2443b8}.content{min-width:0}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:12px 0}.stat strong{font-size:25px;display:block}.row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.toolbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:620px}td,th{padding:11px;border-bottom:1px solid var(--line);text-align:left;vertical-align:top}th{font-size:12px;text-transform:uppercase;color:var(--muted)}.notice{padding:10px 12px;border-radius:9px;background:#edf0ff;color:#2443b8;margin:10px 0}.notice.error{background:#fff0ef;color:var(--bad)}.hidden{display:none!important}.empty{padding:26px;text-align:center;color:var(--muted)}.pill{display:inline-block;border-radius:50px;background:#eef2f7;padding:3px 8px;font-size:12px}.actions{display:flex;gap:6px;flex-wrap:wrap}.cover{width:100%;max-height:130px;object-fit:cover;border-radius:10px;margin-bottom:10px}@media(max-width:800px){.layout{grid-template-columns:1fr}.sidebar{position:static}.nav{display:flex;overflow:auto}.nav button{white-space:nowrap}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media print{body{background:#fff}.top,.sidebar,.toolbar button,.nav,#message{display:none!important}.shell{max-width:none;padding:0}.layout{display:block}.card{box-shadow:none;break-inside:avoid}}
@media(max-width:500px){.shell{padding:10px}.card{padding:13px}.row{grid-template-columns:1fr}.top{align-items:flex-start}.stats{gap:8px}.stat strong{font-size:21px}}
</style></head><body><div class="shell">
<header class="top"><div class="brand"><div class="logo" id="logo-mark">S</div><div><strong id="school-name">School Portal</strong><div class="muted" id="user-line">School Management SaaS</div></div></div><div class="actions"><select id="language" style="width:auto"><option value="en">English</option><option value="bn">বাংলা</option></select><button id="logout" class="soft hidden">Log out</button></div></header>
<section id="login" class="card login"><h1 id="login-title">School Portal</h1><p class="muted" id="login-subtitle">Sign in with your school account.</p><form id="login-form"><div class="field"><label id="email-label" for="email">Email</label><input id="email" type="email" autocomplete="username" required></div><div class="field"><label id="password-label" for="password">Password</label><input id="password" type="password" autocomplete="current-password" required></div><button class="primary" style="width:100%" id="login-button">Sign in</button></form><div id="login-message" class="notice" role="status"></div><p class="muted" style="font-size:12px"><a id="forgot-link" href="/password/forgot">Forgot password?</a> · New school? <a href="/register-school">Register your school</a></p></section>
<main id="app" class="layout hidden"><aside class="card sidebar"><div id="school-branding"></div><div class="muted" id="role-label">School account</div><nav class="nav" id="nav"></nav></aside><section class="content"><div id="message" class="notice" role="status"></div><div id="view"></div></section></main>
</div>
<script>
(function(){
const $=id=>document.getElementById(id);let token=sessionStorage.getItem('schoolPortalToken')||'';let user=null,school=null,view='dashboard',lang='en',languageSelected=false;
const modules=['students','classes','routines','attendance','homework','exams','results','fees','payments','notices','guardians','library','inventory','reports','users','settings','support','verification'];
const names={en:{dashboard:'Overview',students:'Students',classes:'Classes',routines:'Class routines',attendance:'Attendance',homework:'Homework',exams:'Exams',results:'Results',fees:'Fees',payments:'Payments',notices:'Notices',guardians:'Guardians',library:'Library',inventory:'Inventory',users:'Accounts',staff:'Staff',settings:'School settings',support:'Support tickets',verification:'School verification',login:'Sign in',logout:'Log out',email:'Email',password:'Password',add:'Add new',save:'Save',search:'Search',title:'Title',date:'Date',status:'Status',amount:'Amount',total:'Total',paid:'Paid',due:'Due',partiallyPaid:'Partially paid',name:'Name',class:'Class',section:'Section',roll:'Roll number',admission:'Admission number',guardian:'Guardian name',phone:'Phone',empty:'No records found.',loading:'Loading…',refresh:'Refresh',language:'Language',audienceEveryone:'Everyone',audienceStudents:'Students',audienceGuardians:'Guardians',audienceTeachers:'Teachers',audienceAccountants:'Accountants',audienceStaff:'Staff',audienceParents:'Parents'},bn:{dashboard:'সারসংক্ষেপ',students:'শিক্ষার্থী',classes:'শ্রেণি',routines:'ক্লাস রুটিন',attendance:'উপস্থিতি',homework:'বাড়ির কাজ',exams:'পরীক্ষা',results:'ফলাফল',fees:'ফি',payments:'পেমেন্ট',notices:'নোটিশ',guardians:'অভিভাবক',library:'লাইব্রেরি',inventory:'ইনভেন্টরি',users:'অ্যাকাউন্ট',staff:'কর্মী',settings:'স্কুল সেটিংস',support:'সাপোর্ট টিকিট',verification:'স্কুল যাচাই',login:'লগইন',logout:'লগআউট',email:'ইমেইল',password:'পাসওয়ার্ড',add:'নতুন যোগ করুন',save:'সংরক্ষণ',search:'খুঁজুন',title:'শিরোনাম',date:'তারিখ',status:'অবস্থা',amount:'পরিমাণ',total:'মোট',paid:'পরিশোধিত',due:'বকেয়া',partiallyPaid:'আংশিক পরিশোধিত',name:'নাম',class:'শ্রেণি',section:'শাখা',roll:'রোল নম্বর',admission:'ভর্তির নম্বর',guardian:'অভিভাবকের নাম',phone:'ফোন',empty:'কোনো তথ্য পাওয়া যায়নি।',loading:'লোড হচ্ছে…',refresh:'রিফ্রেশ',language:'ভাষা',audienceEveryone:'সবার জন্য',audienceStudents:'শিক্ষার্থী',audienceGuardians:'অভিভাবক',audienceTeachers:'শিক্ষক',audienceAccountants:'হিসাবরক্ষক',audienceStaff:'কর্মী',audienceParents:'অভিভাবকবৃন্দ'}};
const t=k=>(names[lang]&&names[lang][k])||names.en[k]||k;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const viewPhrases={
'Available copies':'উপলভ্য কপি','Reorder level':'পুনরায় অর্ডারের সীমা','Supplier':'সরবরাহকারী',
'School-specific accounts and roles':'স্কুলভিত্তিক অ্যাকাউন্ট ও ভূমিকা',
'Only school administrators can manage accounts.':'শুধু স্কুল অ্যাডমিন অ্যাকাউন্ট পরিচালনা করতে পারবেন।',
'Linked student (required for student role)':'সংযুক্ত শিক্ষার্থী (শিক্ষার্থী অ্যাকাউন্টের জন্য আবশ্যক)',
'Linked students (select one or more)':'সংযুক্ত শিক্ষার্থী (এক বা একাধিক নির্বাচন করুন)',
'Password (at least 12 characters)':'পাসওয়ার্ড (কমপক্ষে ১২ অক্ষর)',
'Confirm password':'পাসওয়ার্ড নিশ্চিত করুন',
'Student record is required for student accounts.':'শিক্ষার্থী অ্যাকাউন্টের জন্য শিক্ষার্থী রেকর্ড আবশ্যক।',
'Account created.':'অ্যাকাউন্ট তৈরি হয়েছে।',
'Disable':'নিষ্ক্রিয় করুন','Enable':'সক্রিয় করুন','Disabled':'নিষ্ক্রিয়','Active':'সক্রিয়',
'Student reports':'শিক্ষার্থী প্রতিবেদন','Student report / marksheet':'শিক্ষার্থী প্রতিবেদন / মার্কশিট',
'Attendance, academic results and fee summary.':'উপস্থিতি, শিক্ষাগত ফলাফল ও ফি-এর সারসংক্ষেপ।',
'No linked student records are available for this account.':'এই অ্যাকাউন্টের সঙ্গে কোনো শিক্ষার্থী রেকর্ড যুক্ত নেই।',
'Generate report':'প্রতিবেদন তৈরি করুন','Print report':'প্রতিবেদন প্রিন্ট করুন',
'Attendance records':'উপস্থিতির রেকর্ড','Present / Absent / Late':'উপস্থিত / অনুপস্থিত / দেরি',
'Marks percentage':'নম্বরের শতাংশ','Average GPA':'গড় GPA','Unpaid fees':'বকেয়া ফি','Paid amount':'পরিশোধিত পরিমাণ',
'Results':'ফলাফল','Attendance':'উপস্থিতি','Homework':'বাড়ির কাজ','Exams':'পরীক্ষা','Fees':'ফি','Payments':'পেমেন্ট',
'Date':'তারিখ','Subject':'বিষয়','Marks':'নম্বর','Grade':'গ্রেড','GPA':'GPA','Status':'অবস্থা','Details':'বিস্তারিত',
'Due date':'জমা দেওয়ার তারিখ','Description':'বিবরণ','Exam':'পরীক্ষা','Total marks':'মোট নম্বর','Amount':'পরিমাণ',
'School name':'স্কুলের নাম','Contact email':'যোগাযোগের ইমেইল','Country code (ISO)':'দেশের কোড (ISO)',
'Currency (ISO)':'মুদ্রা (ISO)','Language':'ভাষা','Timezone':'সময় অঞ্চল',
'Grading scheme JSON (percentage bands)':'গ্রেডিং স্কিম JSON (শতাংশের সীমা)',
'Each band needs min, max, grade and GPA. Results calculate percentage, grade and GPA from marks when grade/GPA are left blank.':'প্রতিটি স্তরে min, max, grade ও GPA দিতে হবে। গ্রেড/GPA ফাঁকা থাকলে নম্বর থেকে হিসাব হবে।',
'School branding':'স্কুলের ব্র্যান্ডিং','Logo (JPG/PNG/WebP, max 2 MB)':'লোগো (JPG/PNG/WebP, সর্বোচ্চ ২ MB)',
'Cover image (max 5 MB)':'কভার ছবি (সর্বোচ্চ ৫ MB)','School settings':'স্কুল সেটিংস',
'School account':'স্কুল অ্যাকাউন্ট','Sign in with your school account.':'আপনার স্কুল অ্যাকাউন্ট দিয়ে লগইন করুন।',
'New school?':'নতুন স্কুল?','Register your school':'আপনার স্কুল নিবন্ধন করুন',
'Request failed':'অনুরোধ ব্যর্থ হয়েছে','Plan:':'প্ল্যান:','Locale:':'ভাষা:','Currency:':'মুদ্রা:',
'School-scoped records':'শুধু এই স্কুলের রেকর্ড','Student records for this school':'এই স্কুলের শিক্ষার্থী রেকর্ড',
'Student':'শিক্ষার্থী','Select student…':'শিক্ষার্থী নির্বাচন করুন…','Select unpaid fee…':'বকেয়া ফি নির্বাচন করুন…',
'Description':'বিবরণ','Due date':'জমা দেওয়ার তারিখ','Exam date':'পরীক্ষার তারিখ','Total marks':'মোট নম্বর',
'Marks obtained':'প্রাপ্ত নম্বর','Grade (optional)':'গ্রেড (ঐচ্ছিক)','GPA (optional)':'GPA (ঐচ্ছিক)',
'Fee type':'ফি-এর ধরন','Academic year':'শিক্ষাবর্ষ','Fee to pay':'পরিশোধের ফি','Payment method':'পেমেন্ট পদ্ধতি',
'Transaction reference':'লেনদেনের রেফারেন্স','Notice details':'নোটিশের বিবরণ','Audience':'কার জন্য',
'Class name':'শ্রেণির নাম',
'Class (optional)':'শ্রেণি (ঐচ্ছিক)','Class teacher':'শ্রেণিশিক্ষক','Start time':'শুরুর সময়','End time':'শেষের সময়',
'Room':'কক্ষ','Relation':'সম্পর্ক','School-scoped records':'স্কুলভিত্তিক রেকর্ড',
'School settings saved.':'স্কুল সেটিংস সংরক্ষণ করা হয়েছে।','Student saved.':'শিক্ষার্থী সংরক্ষণ করা হয়েছে।',
'Student updated.':'শিক্ষার্থীর তথ্য হালনাগাদ হয়েছে.','Mark this student inactive? The record will be retained.':'এই শিক্ষার্থীকে নিষ্ক্রিয় করবেন? রেকর্ড সংরক্ষিত থাকবে।',
'Cancel':'বাতিল','Update':'হালনাগাদ','Actions':'কাজ','Role':'ভূমিকা','Linked student':'সংযুক্ত শিক্ষার্থী',
'Date of birth':'জন্মতারিখ','School logo':'স্কুলের লোগো','School cover':'স্কুলের কভার ছবি',
'Contact the platform team about billing, technical issues or feature requests.':'বিলিং, প্রযুক্তিগত সমস্যা বা নতুন ফিচারের জন্য প্ল্যাটফর্ম টিমের সঙ্গে যোগাযোগ করুন।',
'Subject':'বিষয়','Category':'বিভাগ','Priority':'অগ্রাধিকার','Normal':'সাধারণ','Low':'কম','High':'উচ্চ','Urgent':'জরুরি',
'Open support ticket':'সাপোর্ট টিকিট খুলুন','Ticket history':'টিকিটের ইতিহাস','Ticket':'টিকিট','Conversation':'কথোপকথন',
'Reply':'উত্তর','Write a reply':'উত্তর লিখুন','Send reply':'উত্তর পাঠান','No support tickets yet.':'এখনো কোনো সাপোর্ট টিকিট নেই।',
'Write a reply first.':'আগে একটি উত্তর লিখুন।','Verification type':'যাচাইয়ের ধরন',
'School registration reference':'স্কুল নিবন্ধনের রেফারেন্স','School address reference':'স্কুল ঠিকানার রেফারেন্স',
'Owner contact verification':'মালিকের যোগাযোগ যাচাই','Reference code (optional)':'রেফারেন্স কোড (ঐচ্ছিক)',
'Registration or reference code':'নিবন্ধন বা রেফারেন্স কোড','Submit for review':'পর্যালোচনার জন্য জমা দিন',
'Verification history':'যাচাইয়ের ইতিহাস','Type':'ধরন','Reference':'রেফারেন্স','Review note':'পর্যালোচনার নোট',
'Submitted':'জমা দেওয়া হয়েছে','No verification requests yet.':'এখনো কোনো যাচাইয়ের অনুরোধ নেই.',
'Submit a school reference for manual platform review. Do not upload private identity documents here.':'প্ল্যাটফর্মে ম্যানুয়াল যাচাইয়ের জন্য স্কুলের রেফারেন্স দিন। এখানে ব্যক্তিগত পরিচয়পত্র আপলোড করবেন না।',
'School account':'স্কুল অ্যাকাউন্ট','Sign in with your school account.':'আপনার স্কুল অ্যাকাউন্ট দিয়ে লগইন করুন।',
'Use the Super Admin dashboard for this account.':'এই অ্যাকাউন্টের জন্য Super Admin ড্যাশবোর্ড ব্যবহার করুন।',
'Sign in…':'লগইন হচ্ছে…',
'Select fee with balance…':'বকেয়া আছে এমন ফি নির্বাচন করুন…',
'Leave blank to pay full balance':'সম্পূর্ণ বকেয়া পরিশোধ করতে ফাঁকা রাখুন',
'Enter an installment amount, or leave blank to pay the full outstanding balance.':'কিস্তির পরিমাণ লিখুন, অথবা সম্পূর্ণ বকেয়া পরিশোধ করতে ফাঁকা রাখুন।',
'Payment amount exceeds the outstanding fee balance.':'পেমেন্টের পরিমাণ বকেয়া টাকার চেয়ে বেশি।',
'Payment amount must be greater than zero.':'পেমেন্টের পরিমাণ শূন্যের বেশি হতে হবে।',
'This fee has already been paid.':'এই ফি ইতোমধ্যে পরিশোধ করা হয়েছে।',
'Allow pop-ups to print a fee receipt.':'ফি রসিদ প্রিন্ট করতে পপ-আপ অনুমতি দিন।',
'Record saved.':'রেকর্ড সংরক্ষণ করা হয়েছে।',
'Record deleted.':'রেকর্ড মুছে ফেলা হয়েছে।',
'Delete this record?':'এই রেকর্ডটি মুছে ফেলবেন?',
'You have been logged out.':'আপনি লগআউট করেছেন।',
'School access is pending or suspended.':'স্কুলের অ্যাক্সেস অনুমোদনের অপেক্ষায় আছে অথবা স্থগিত করা হয়েছে।',
'Only school administrators can update settings.':'শুধু স্কুল অ্যাডমিন সেটিংস পরিবর্তন করতে পারবেন।',
'Only school administrators can manage accounts.':'শুধু স্কুল অ্যাডমিন অ্যাকাউন্ট পরিচালনা করতে পারবেন।',
'Registration received. School access starts after super-admin approval. A 30-day trial begins on approval.':'নিবন্ধন গ্রহণ করা হয়েছে। সুপার অ্যাডমিন অনুমোদনের পর স্কুলের অ্যাক্সেস চালু হবে এবং ৩০ দিনের ট্রায়াল শুরু হবে।',
'The supplied credentials are incorrect.':'প্রদত্ত ইমেইল অথবা পাসওয়ার্ড সঠিক নয়।',
'An account with this email already exists.':'এই ইমেইল দিয়ে ইতিমধ্যে একটি অ্যাকাউন্ট রয়েছে।',
'The selected plan is unavailable.':'নির্বাচিত প্ল্যানটি বর্তমানে পাওয়া যাচ্ছে না।',
'Grading scheme must be valid JSON.':'গ্রেডিং স্কিমের JSON সঠিক হতে হবে।',
'Account created.':'অ্যাকাউন্ট তৈরি হয়েছে।',
'School settings saved.':'স্কুলের সেটিংস সংরক্ষণ করা হয়েছে।',
'Student saved.':'শিক্ষার্থীর তথ্য সংরক্ষণ করা হয়েছে।',
'Student updated.':'শিক্ষার্থীর তথ্য হালনাগাদ হয়েছে।',
'Payment recorded.':'পেমেন্ট রেকর্ড করা হয়েছে।',
'No records found.':'কোনো রেকর্ড পাওয়া যায়নি।',
'Select linked student…':'সংযুক্ত শিক্ষার্থী নির্বাচন করুন…',
'School-specific accounts and roles':'স্কুলভিত্তিক অ্যাকাউন্ট ও ভূমিকা',
'Your records are scoped to this school. Choose a module from the menu to manage information.':'আপনার রেকর্ড শুধু এই স্কুলের জন্য প্রযোজ্য। তথ্য পরিচালনা করতে মেনু থেকে একটি মডিউল নির্বাচন করুন।',
'School account':'স্কুল অ্যাকাউন্ট',
'Use the Super Admin dashboard for this account.':'এই অ্যাকাউন্টের জন্য Super Admin ড্যাশবোর্ড ব্যবহার করুন।',
'Dashboard':'ড্যাশবোর্ড','Students':'শিক্ষার্থীরা','Classes':'শ্রেণি','Class':'শ্রেণি','Routines':'রুটিন',
'Reports':'প্রতিবেদন','Notices':'নোটিশ','Guardians':'অভিভাবক','Users':'ব্যবহারকারী','Staff':'কর্মী',
'Overview':'সারসংক্ষেপ','Create':'তৈরি করুন','Save':'সংরক্ষণ করুন','Delete':'মুছে ফেলুন',
'Edit':'সম্পাদনা','Add':'যোগ করুন','Search':'খুঁজুন','Filter':'ফিল্টার','Loading…':'লোড হচ্ছে…',
'No records found.':'কোনো রেকর্ড পাওয়া যায়নি।','No students found.':'কোনো শিক্ষার্থী পাওয়া যায়নি।',
'Add record':'রেকর্ড যোগ করুন','Add student':'শিক্ষার্থী যোগ করুন','Edit record':'রেকর্ড সম্পাদনা করুন',
'New record':'নতুন রেকর্ড','Record saved.':'রেকর্ড সংরক্ষণ করা হয়েছে।','Record updated.':'রেকর্ড হালনাগাদ হয়েছে।',
'Record deleted.':'রেকর্ড মুছে ফেলা হয়েছে।','Are you sure you want to delete this record?':'আপনি কি এই রেকর্ডটি মুছে ফেলতে চান?',
'Name':'নাম','Email':'ইমেইল','Phone':'ফোন','Address':'ঠিকানা','Section':'শাখা','Roll number':'রোল নম্বর',
'Admission number':'ভর্তি নম্বর','Guardian name':'অভিভাবকের নাম','Guardian phone':'অভিভাবকের ফোন',
'Present':'উপস্থিত','Absent':'অনুপস্থিত','Late':'দেরি','Excused':'অনুমোদিত ছুটি',
'Paid':'পরিশোধিত','Unpaid':'বকেয়া','Pending':'অপেক্ষমাণ','Approved':'অনুমোদিত','Rejected':'প্রত্যাখ্যাত',
'Inactive':'নিষ্ক্রিয়','Trial':'ট্রায়াল','Expired':'মেয়াদ শেষ',
'Title':'শিরোনাম','Time':'সময়','Teacher':'শিক্ষক','Section name':'শাখার নাম',
'Save changes':'পরিবর্তন সংরক্ষণ করুন','Back':'ফিরে যান','Close':'বন্ধ করুন','Confirm':'নিশ্চিত করুন',
'Print':'প্রিন্ট','Download':'ডাউনলোড','Refresh':'রিফ্রেশ','Try again':'আবার চেষ্টা করুন',
'You do not have permission to perform this action.':'এই কাজটি করার অনুমতি আপনার নেই।',
'Something went wrong. Please try again.':'সমস্যা হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।',
'Only school administrators can manage accounts.':'শুধু স্কুল অ্যাডমিন অ্যাকাউন্ট পরিচালনা করতে পারবেন।',
'Your role cannot access this module.':'আপনার ভূমিকা থেকে এই মডিউল ব্যবহার করা যাবে না।',
'This module is not included in the current subscription plan.':'বর্তমান সাবস্ক্রিপশন প্ল্যানে এই মডিউল অন্তর্ভুক্ত নেই।',
'School access is inactive.':'স্কুলের অ্যাক্সেস নিষ্ক্রিয়।',
'School is not active.':'স্কুলটি সক্রিয় নয়।',
'School access is pending or suspended.':'স্কুলের অ্যাক্সেস অনুমোদনের অপেক্ষায় বা স্থগিত আছে।',
'School registration is still awaiting approval.':'স্কুলের নিবন্ধন এখনো অনুমোদনের অপেক্ষায় আছে।',
'The school subscription is inactive or expired.':'স্কুলের সাবস্ক্রিপশন নিষ্ক্রিয় বা মেয়াদোত্তীর্ণ।',
'This account is disabled. Contact your school administrator.':'এই অ্যাকাউন্ট নিষ্ক্রিয়। স্কুল অ্যাডমিনের সঙ্গে যোগাযোগ করুন।',
'An account with this email address already exists.':'এই ইমেইল ঠিকানায় একটি অ্যাকাউন্ট আগে থেকেই আছে।',
'Use a different email address.':'অন্য একটি ইমেইল ঠিকানা ব্যবহার করুন।',
'Your current plan student limit has been reached. Upgrade the plan to add more students.':'বর্তমান প্ল্যানের শিক্ষার্থী সীমা পূর্ণ হয়েছে। আরও শিক্ষার্থী যোগ করতে প্ল্যান আপগ্রেড করুন।',
'Marks obtained must not exceed total marks.':'প্রাপ্ত নম্বর মোট নম্বরের বেশি হতে পারবে না।',
'Payment amount exceeds the outstanding fee balance.':'পেমেন্টের পরিমাণ বকেয়া ফি-এর চেয়ে বেশি হতে পারবে না।',
'This fee has already been paid.':'এই ফি ইতিমধ্যে পরিশোধ করা হয়েছে।',
'A fee with a payment record cannot be deleted.':'পেমেন্ট রেকর্ড থাকা ফি মুছে ফেলা যাবে না।',
'Only school administrators and accountants can print fee receipts.':'শুধু স্কুল অ্যাডমিন ও হিসাবরক্ষক ফি রসিদ প্রিন্ট করতে পারবেন।',
'Paid payment record not found.':'পরিশোধিত পেমেন্ট রেকর্ড পাওয়া যায়নি।',
'Please complete all required fields.':'অনুগ্রহ করে সব আবশ্যক ঘর পূরণ করুন।',
'Invalid grading scheme JSON.':'গ্রেডিং স্কিমের JSON সঠিক নয়।',
'Logo file is too large.':'লোগো ফাইলের আকার বেশি।',
'Cover image file is too large.':'কভার ছবির ফাইলের আকার বেশি।',
'The given data was invalid.':'দেওয়া তথ্য সঠিক নয়।',
'The name field is required.':'নামের ঘরটি পূরণ করতে হবে।',
'The email field is required.':'ইমেইলের ঘরটি পূরণ করতে হবে।',
'The email field must be a valid email address.':'সঠিক ইমেইল ঠিকানা দিতে হবে।',
'The password field is required.':'পাসওয়ার্ডের ঘরটি পূরণ করতে হবে।',
'The password field must be at least 12 characters.':'পাসওয়ার্ড কমপক্ষে ১২ অক্ষরের হতে হবে।',
'The password field confirmation does not match.':'পাসওয়ার্ড নিশ্চিতকরণ মেলেনি।',
'The selected student id is invalid.':'নির্বাচিত শিক্ষার্থী আইডি সঠিক নয়।',
'The amount field is required.':'পরিমাণের ঘরটি পূরণ করতে হবে।',
'The title field is required.':'শিরোনামের ঘরটি পূরণ করতে হবে।',
'Book catalogue, loans and returns.':'বইয়ের তালিকা, ধার দেওয়া ও ফেরত নেওয়া।',
'Add book':'নতুন বই যোগ করুন','Title':'শিরোনাম','Author':'লেখক','ISBN':'ISBN','Category':'বিভাগ',
'Total copies':'মোট কপি','Issue book':'বই ধার দিন','Book':'বই','Student':'শিক্ষার্থী',
'Issue date':'ধার দেওয়ার তারিখ','Due date':'ফেরতের শেষ তারিখ','Books':'বইয়ের তালিকা','Loans':'ধারের তালিকা',
'Issued':'ধার দেওয়া হয়েছে','Due':'ফেরতের তারিখ','Returned':'ফেরত নেওয়া হয়েছে','Mark returned':'ফেরত হিসেবে চিহ্নিত করুন',
'Book added.':'বই যোগ করা হয়েছে।','Book issued.':'বই ধার দেওয়া হয়েছে।','Book return recorded.':'বই ফেরত নেওয়া হয়েছে।',
'Track school supplies and available stock.':'স্কুলের সরঞ্জাম ও মজুতের হিসাব রাখুন।',
'Add inventory item':'নতুন ইনভেন্টরি আইটেম যোগ করুন','Item name':'আইটেমের নাম','Quantity':'পরিমাণ','Unit':'একক','Notes':'নোট',
'Save quantity':'পরিমাণ সংরক্ষণ করুন','Delete this inventory item?':'এই ইনভেন্টরি আইটেমটি মুছে ফেলবেন?',
'Inventory item added.':'ইনভেন্টরি আইটেম যোগ করা হয়েছে।','Stock quantity updated.':'মজুতের পরিমাণ হালনাগাদ হয়েছে।',
'Inventory item deleted.':'ইনভেন্টরি আইটেম মুছে ফেলা হয়েছে।',
'The library module is not included in the current subscription plan.':'বর্তমান সাবস্ক্রিপশন প্ল্যানে লাইব্রেরি মডিউল নেই।',
'The inventory module is not included in the current subscription plan.':'বর্তমান সাবস্ক্রিপশন প্ল্যানে ইনভেন্টরি মডিউল নেই।',
'Payment amount':'পেমেন্টের পরিমাণ','Leave blank to pay full balance':'সম্পূর্ণ বকেয়া পরিশোধ করতে ফাঁকা রাখুন',
'Enter an installment amount, or leave blank to pay the full outstanding balance.':'কিস্তির পরিমাণ লিখুন, অথবা সম্পূর্ণ বকেয়া পরিশোধ করতে ফাঁকা রাখুন।',
'Select fee with balance…':'বকেয়া থাকা ফি নির্বাচন করুন…','Total fee':'মোট ফি','Total paid to date':'এ পর্যন্ত মোট পরিশোধ',
'Balance due':'বকেয়া পরিমাণ','Fee status':'ফি-এর অবস্থা','PAYMENT RECEIVED':'পেমেন্ট গ্রহণ করা হয়েছে',
'Fee status is calculated from its payment ledger. Delete payment records before changing it.':'ফি-এর অবস্থা পেমেন্টের হিসাব থেকে নির্ধারিত হয়। পরিবর্তনের আগে পেমেন্ট রেকর্ড মুছুন।',
'Payment amount exceeds the outstanding fee balance.':'পেমেন্টের পরিমাণ বকেয়া ফি-এর চেয়ে বেশি।',
'Payment amount must be greater than zero.':'পেমেন্টের পরিমাণ শূন্যের বেশি হতে হবে.'
,
'School Portal':'স্কুল পোর্টাল',
'School SaaS':'স্কুল ম্যানেজমেন্ট SaaS',
'Sign in':'লগইন',
'Log out':'লগআউট',
'Class routines':'ক্লাস রুটিন',
'Support tickets':'সাপোর্ট টিকিট',
'School verification':'স্কুল যাচাই',
'Add new':'নতুন যোগ করুন',
'Partially paid':'আংশিক পরিশোধিত',
'Status / priority':'অবস্থা / অগ্রাধিকার',
'Student marked inactive.':'শিক্ষার্থীকে নিষ্ক্রিয় করা হয়েছে।',
'Fee payment receipt':'ফি পরিশোধের রসিদ',
'Payment date':'পেমেন্টের তারিখ',
'This payment:':'এই পেমেন্ট:',
'Generated':'তৈরি করা হয়েছে',
'Payment amount and currency must match the selected plan after any valid coupon discount.':'বৈধ কুপন ছাড়ের পর পেমেন্টের পরিমাণ ও মুদ্রা নির্বাচিত প্ল্যানের সঙ্গে মিলতে হবে।'
};
function translateString(raw){
 const value=String(raw??'');
 if(lang!=='bn')return raw;
 const trimmed=value.trim();
 if(viewPhrases[trimmed])return value.replace(trimmed,viewPhrases[trimmed]);
 return value
  .replace(/Balance due:/g,'বকেয়া:')
  .replace(/Balance:/g,'ব্যালেন্স:')
  .replace(/ · Class:/g,' · শ্রেণি:')
  .replace(/ · Roll:/g,' · রোল:')
  .replace(/Signing in…/g,'লগইন হচ্ছে…')
  .replace(/Request failed \((\d+)\)/g,'অনুরোধ ব্যর্থ হয়েছে ($1)');
}
function translateVisibleView(){
 const roots=[$('view')].filter(Boolean);
 const translateText=translateString;
 for(const root of roots){
  const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
  const nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);
  for(const node of nodes)node.nodeValue=translateText(node.nodeValue);
  // Translate form attributes and options as well as visible text.
  root.querySelectorAll('[placeholder],[title],[aria-label]').forEach(el=>{
   for(const attr of ['placeholder','title','aria-label'])if(el.hasAttribute(attr))el.setAttribute(attr,translateText(el.getAttribute(attr)));
  });
  root.querySelectorAll('option').forEach(option=>{option.textContent=translateText(option.textContent)});
 }
}
function localizedMessage(raw){const value=String(raw||'');if(lang!=='bn')return value;return names.bn[value]||translateString(value)}
function msg(text,error=false,id='message'){$(id).textContent=localizedMessage(text);$(id).classList.toggle('error',!!error)}
async function api(path,opts={}){const headers={'Accept':'application/json',...(token?{'Authorization':'Bearer '+token}:{})};if(!(opts.body instanceof FormData))headers['Content-Type']='application/json';const r=await fetch('/api'+path,{...opts,headers:{...headers,...(opts.headers||{})}});let d={};try{d=await r.json()}catch{}if(!r.ok){const validationMessages=Object.values(d.errors||{}).flat().filter(Boolean).map(localizedMessage);const message=validationMessages.length?validationMessages.join(' '):localizedMessage(d.message||'Request failed ('+r.status+')');throw new Error(message)}return d}
function show(on){$('login').classList.toggle('hidden',on);$('app').classList.toggle('hidden',!on);$('logout').classList.toggle('hidden',!on)}
function renderNav(){
 let allowed=user?.role==='school_admin'?modules:user?.role==='teacher'?['dashboard','students','classes','routines','attendance','homework','exams','results','library','reports','notices']:user?.role==='accountant'?['dashboard','fees','payments','inventory','reports','notices']:['student','guardian'].includes(user?.role)?['dashboard','classes','routines','attendance','homework','results','library','reports','notices']:['dashboard','classes','routines','reports','notices'];
 const featureForView={students:'students',classes:'classes',routines:'classes',attendance:'attendance',homework:'homework',exams:'exams',results:'results',fees:'fees',payments:'fees',notices:'notices',guardians:'guardians',library:'library',inventory:'inventory',reports:'reports',users:'accounts'};
 const features=school?.subscription?.plan?.features||[];
 if(user&&school&&!features.includes('all_modules'))allowed=allowed.filter(k=>!featureForView[k]||features.includes(featureForView[k]));
 $('nav').innerHTML=allowed.map(k=>'<button data-view="'+k+'" class="'+(view===k?'active':'')+'">'+esc(t(k))+'</button>').join('');
 $('nav').querySelectorAll('button').forEach(b=>b.addEventListener('click',()=>openView(b.dataset.view)));
}
function branding(){ $('school-name').textContent=school?.name||'School Portal';$('user-line').textContent=(user?.name||'')+' · '+(user?.role||'');$('role-label').textContent=lang==='bn'?'স্কুল অ্যাকাউন্ট':'School account';$('school-branding').innerHTML=school?.cover_path?'<img class="cover" src="/storage/'+esc(school.cover_path)+'" alt="School cover">':''+(school?.logo_path?'<img src="/storage/'+esc(school.logo_path)+'" alt="School logo" style="width:52px;height:52px;object-fit:contain">':'');}
async function start(){const d=await api('/me');user=d.user;school=user.school;if(!languageSelected&&(school?.locale==='bn'||school?.locale==='en')){lang=school.locale;$('language').value=lang}document.documentElement.lang=lang;if(!school||user.role==='super_admin')throw new Error('Use the Super Admin dashboard for this account.');if(school.status!=='active')throw new Error('School access is pending or suspended.');show(true);branding();renderNav();await openView('dashboard')}
function dashboardHTML(c){
 const metrics=[
  ['students','students',c.students],
  ['attendance','attendance',c.attendance_today],
  ['fees','fees',c.unpaid_fees],
  ['notices','notices',c.notices],
  ['staff','staff',c.staff]
 ].filter(([key,label,value])=>value!==undefined&&value!==null).map(([key,label,value])=>'<div class="card stat"><span class="muted">'+esc(t(label))+'</span><strong>'+esc(key==='fees'?Number(value).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})+' '+(school?.currency||'BDT'):value)+'</strong></div>').join('');
 return '<h1>'+esc(t('dashboard'))+'</h1><p class="muted">'+esc(school?.name||'')+'</p><div class="stats">'+metrics+'</div><div class="card"><h2>'+esc(t('dashboard'))+'</h2><p class="muted">Your records are scoped to this school. Choose a module from the menu to manage information.</p><p><b>Plan:</b> '+esc(school?.subscription?.plan?.name||'')+' · <b>Locale:</b> '+esc(school?.locale||'en')+' · <b>Currency:</b> '+esc(school?.currency||'BDT')+'</p></div>'
}
async function openView(next){view=next;renderNav();msg('');try{
if(next==='dashboard'){const d=await api('/dashboard');school=d.school;branding();$('view').innerHTML=dashboardHTML(d.counts||{});return}
if(next==='settings'){await settingsView();return}
if(next==='support'){await supportView();return}
if(next==='verification'){await verificationView();return}
if(next==='reports'){await reportsView();return}
if(next==='students'){await studentsView();return}
if(next==='library'){await libraryView();return}
if(next==='inventory'){await inventoryView();return}
if(next==='users'){await usersView();return}
await recordsView(next)
}catch(e){msg(e.message,true);$('view').innerHTML='<div class="card"><h2>'+esc(t(next))+'</h2><p class="muted">'+esc(e.message)+'</p></div>'}finally{translateVisibleView()}}
async function loadPlatformBranding(){try{const r=await fetch('/api/platform-info',{headers:{Accept:'application/json'}});if(!r.ok)return;const p=await r.json();document.title=(p.product_name||'School SaaS')+' · School Portal';$('user-line').textContent=p.product_name||'School SaaS';$('login-title').textContent=p.product_name||'School Portal';if(/^#[0-9a-fA-F]{6}$/.test(p.primary_color||''))document.documentElement.style.setProperty('--brand',p.primary_color);if(p.favicon_path){let link=document.querySelector('link[rel="icon"]');if(!link){link=document.createElement('link');link.rel='icon';document.head.appendChild(link)}link.href='/storage/'+p.favicon_path}}catch{}}
async function supportView(){
const d=await api('/support-tickets');const rows=d.data?.data||[];
$('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('support'))+'</h1><p class="muted">Contact the platform team about billing, technical issues or feature requests.</p></div></div><form id="support-form" class="card"><div class="row"><div class="field"><label>Subject</label><input name="subject" required minlength="4" maxlength="180"></div><div class="field"><label>Category</label><select name="category"><option value="general">General</option><option value="billing">Billing</option><option value="technical">Technical</option><option value="account">Account</option><option value="feature_request">Feature request</option></select></div><div class="field"><label>Priority</label><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select></div></div><div class="field"><label>Description</label><textarea name="description" required minlength="10" maxlength="5000"></textarea></div><button class="primary">Open support ticket</button></form><div class="card tablewrap" style="margin-top:12px"><h2>Ticket history</h2><table><thead><tr><th>Ticket</th><th>Status / priority</th><th>Conversation</th><th>Reply</th></tr></thead><tbody>'+rows.map(x=>'<tr><td><strong>#'+esc(x.ticket_number)+' · '+esc(x.subject)+'</strong><small>'+esc(x.category)+' · '+esc(new Date(x.created_at).toLocaleDateString())+'</small></td><td><span class="pill">'+esc(x.status)+'</span><small>'+esc(x.priority)+'</small></td><td>'+((x.messages||[]).map(m=>'<p><b>'+esc(m.author_role)+'</b>: '+esc(m.message)+'</p>').join(''))+'</td><td><textarea data-support-reply="'+x.id+'" rows="2" placeholder="Write a reply"></textarea><button class="soft" data-support-send="'+x.id+'">Send reply</button></td></tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">No support tickets yet.</div>')+'</div>';
$('support-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));try{const out=await api('/support-tickets',{method:'POST',body:JSON.stringify(data)});msg(out.message);await supportView()}catch(err){msg(err.message,true)}};
$('view').querySelectorAll('[data-support-send]').forEach(b=>b.onclick=async()=>{const id=b.dataset.supportSend;const reply=$('view').querySelector('[data-support-reply="'+id+'"]').value.trim();if(!reply){msg('Write a reply first.',true);return}try{const out=await api('/support-tickets/'+id,{method:'PATCH',body:JSON.stringify({reply})});msg(out.message);await supportView()}catch(err){msg(err.message,true)}});
}
async function verificationView(){
const d=await api('/identity-verification');const rows=d.data||[];
$('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('verification'))+'</h1><p class="muted">Submit a school reference for manual platform review. Do not upload private identity documents here.</p></div></div><form id="verification-form" class="card"><div class="row"><div class="field"><label>Verification type</label><select name="identity_type" required><option value="school_registration">School registration reference</option><option value="school_address">School address reference</option><option value="owner_contact">Owner contact verification</option></select></div><div class="field"><label>Reference code (optional)</label><input name="reference_code" maxlength="160" placeholder="Registration or reference code"></div></div><button class="primary">Submit for review</button></form><div class="card tablewrap" style="margin-top:12px"><h2>Verification history</h2><table><thead><tr><th>Type</th><th>Reference</th><th>Status</th><th>Review note</th><th>Submitted</th></tr></thead><tbody>'+rows.map(x=>'<tr><td>'+esc(x.identity_type)+'</td><td>'+esc(x.reference_code||'—')+'</td><td><span class="pill">'+esc(x.status)+'</span></td><td>'+esc(x.review_note||'—')+'</td><td>'+esc(new Date(x.created_at).toLocaleDateString())+'</td></tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">No verification requests yet.</div>')+'</div>';
$('verification-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));try{const out=await api('/identity-verification',{method:'POST',body:JSON.stringify(data)});msg(out.message);await verificationView()}catch(err){msg(err.message,true)}};
}
async function studentsView(){
const d=await api('/students?per_page=100');const rows=d.data||[];const canEdit=['school_admin','teacher'].includes(user.role);
$('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('students'))+'</h1><p class="muted">Student records for this school</p></div>'+(canEdit?'<button class="primary" id="toggle-student">'+esc(t('add'))+'</button>':'')+'</div>'+(canEdit?'<form id="student-form" class="card hidden"><input type="hidden" name="record_id"><div class="row"><div class="field"><label>'+esc(t('admission'))+'</label><input name="admission_number" required maxlength="60"></div><div class="field"><label>'+esc(t('name'))+'</label><input name="name" required maxlength="160"></div><div class="field"><label>'+esc(t('class'))+'</label><input name="class_name" required></div><div class="field"><label>'+esc(t('section'))+'</label><input name="section"></div><div class="field"><label>'+esc(t('roll'))+'</label><input name="roll_number"></div><div class="field"><label>'+esc(t('guardian'))+'</label><input name="guardian_name"></div><div class="field"><label>'+esc(t('phone'))+'</label><input name="guardian_phone"></div><div class="field"><label>Date of birth</label><input name="date_of_birth" type="date"></div></div><div class="actions"><button class="primary" id="student-save">'+esc(t('save'))+'</button><button type="button" class="soft" id="student-cancel">Cancel</button></div></form>':'')+'<div class="card tablewrap" style="margin-top:12px"><table><thead><tr><th>'+esc(t('admission'))+'</th><th>'+esc(t('name'))+'</th><th>'+esc(t('class'))+'</th><th>'+esc(t('guardian'))+'</th><th>'+esc(t('status'))+'</th>'+(canEdit||user.role==='school_admin'?'<th>Actions</th>':'')+'</tr></thead><tbody>'+rows.map(s=>'<tr><td>'+esc(s.admission_number)+'</td><td>'+esc(s.name)+'</td><td>'+esc(s.class_name)+' '+esc(s.section||'')+'<small>'+esc(s.roll_number||'')+'</small></td><td>'+esc(s.guardian_name||'')+'<small>'+esc(s.guardian_phone||'')+'</small></td><td><span class="pill">'+esc(s.status)+'</span></td>'+(canEdit||user.role==='school_admin'?'<td><div class="actions">'+(canEdit?'<button class="soft" data-edit-student="'+s.id+'">Edit</button>':'')+(user.role==='school_admin'&&s.status==='active'?'<button class="danger" data-deactivate-student="'+s.id+'">Deactivate</button>':'')+'</div></td>':'')+'</tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</div>';
if(canEdit){
const form=$('student-form');$('toggle-student').onclick=()=>{form.reset();form.elements.record_id.value='';$('student-save').textContent=t('save');form.classList.toggle('hidden')};$('student-cancel').onclick=()=>form.classList.add('hidden');
form.onsubmit=async e=>{e.preventDefault();const fd=new FormData(form),id=fd.get('record_id'),data={};['admission_number','name','class_name','section','roll_number','date_of_birth','guardian_name','guardian_phone'].forEach(k=>{const v=fd.get(k);if(v!==null&&v!=='')data[k]=v});try{await api(id?'/students/'+id:'/students',{method:id?'PATCH':'POST',body:JSON.stringify(data)});msg(id?'Student updated.':'Student saved.');await studentsView()}catch(err){msg(err.message,true)}};
form.querySelectorAll('input').forEach(inp=>{if(inp.name!=='record_id')inp.addEventListener('input',()=>{})});
$('view').querySelectorAll('button[data-edit-student]').forEach(b=>b.onclick=async()=>{try{const r=await api('/students/'+b.dataset.editStudent);const s=r.data;form.classList.remove('hidden');form.elements.record_id.value=s.id;['admission_number','name','class_name','section','roll_number','date_of_birth','guardian_name','guardian_phone'].forEach(k=>form.elements[k].value=s[k]||'');$('student-save').textContent='Update';form.scrollIntoView({behavior:'smooth',block:'start'})}catch(e){msg(e.message,true)}});
}
$('view').querySelectorAll('button[data-deactivate-student]').forEach(b=>b.onclick=async()=>{if(!confirm('Mark this student inactive? The record will be retained.'))return;try{await api('/students/'+b.dataset.deactivateStudent,{method:'DELETE'});msg('Student marked inactive.');await studentsView()}catch(e){msg(e.message,true)}});
}
async function recordsView(module){
const moduleFields={
 attendance:[['student_id','Student','student','',true]],
 homework:[['student_id','Student','student','',false],['class_name','Class (optional)','text','',false],['description','Description','textarea','',true],['due_date','Due date','date','',false]],
 exams:[['subject','Subject','text','',true],['total_marks','Total marks','number','',true],['exam_date','Exam date','date','',false]],
 results:[['student_id','Student','student','',true],['exam_record_id','Exam','exam','',true],['subject','Subject','text','',true],['marks_obtained','Marks obtained','number','',true],['total_marks','Total marks','number','',true],['grade','Grade (optional)','text','',false],['gpa','GPA (optional)','number','',false]],
 fees:[['student_id','Student','student','',true],['fee_type','Fee type','text','',true],['due_date','Due date','date','',false],['academic_year','Academic year','text','',false]],
 payments:[['student_id','Student','student','',true],['fee_record_id','Fee to pay','fee','',true],['payment_method','Payment method','text','',false],['transaction_reference','Transaction reference','text','',false]],
 notices:[['body','Notice details','textarea','',true],['audience','Audience','audience','all',false]],
 classes:[['class_name','Class name','text','',true],['section','Section','text','',false],['teacher_name','Class teacher','text','',false],['room','Room','text','',false]],
 routines:[['class_name','Class name','text','',true],['subject','Subject','text','',true],['start_time','Start time','time','',true],['end_time','End time','time','',true],['room','Room','text','',false]],
 guardians:[['student_id','Student','student','',true],['phone','Phone','tel','',false],['relation','Relation','text','',false]],
 library:[['author','Author','text','',true],['isbn','ISBN','text','',false],['copies_total','Total copies','number','',true],['copies_available','Available copies','number','',false]],
 inventory:[['category','Category','text','',true],['quantity','Quantity','number','',true],['unit','Unit','text','piece',true],['reorder_level','Reorder level','number','',false],['supplier','Supplier','text','',false]]
};
const d=await api('/records/'+module+'?per_page=100');const rows=d.data||[];const writableModules={school_admin:['classes','routines','attendance','homework','exams','results','fees','payments','notices','guardians','library','inventory'],teacher:['classes','routines','attendance','homework','exams','results','notices'],accountant:['fees','payments','notices','inventory']};const canWrite=(writableModules[user.role]||[]).includes(module);
let studentRows=[],feeRows=[],examRows=[];
if(canWrite&&(moduleFields[module]||[]).some(f=>f[2]==='student')){const sd=await api('/students?per_page=100&status=active');studentRows=sd.data||[]}
if(canWrite&&module==='payments'){const fd=await api('/records/fees?per_page=100');feeRows=(fd.data||[]).filter(f=>Number(f.balance_due??f.amount??0)>0)}
if(canWrite&&module==='results'){const ed=await api('/records/exams?per_page=100');examRows=ed.data||[]}
const studentSelect='<option value="">Select student…</option>'+studentRows.map(s=>'<option value="'+s.id+'">'+esc(s.name)+' — '+esc(s.admission_number)+'</option>').join('');
const feeSelect='<option value="">Select fee with balance…</option>'+feeRows.map(f=>'<option value="'+f.id+'" data-student="'+esc(f.payload?.student_id||'')+'" data-amount="'+esc(f.balance_due??f.amount??0)+'">'+esc(f.title)+' — '+(lang==='bn'?'বকেয়া: ':'Balance: ')+esc(f.balance_due??f.amount??0)+' / '+esc(f.amount||0)+' '+esc(school.currency||'BDT')+'</option>').join('');
const examSelect='<option value="">Select exam…</option>'+examRows.map(x=>'<option value="'+x.id+'" data-subject="'+esc(x.payload?.subject||'')+'" data-total="'+esc(x.payload?.total_marks||'')+'">'+esc(x.title)+' — '+esc(x.payload?.subject||'')+' ('+esc(x.payload?.total_marks||'')+')</option>').join('');
const extraFields=(moduleFields[module]||[]).map(f=>'<div class="field"><label>'+esc(f[1])+'</label>'+(f[2]==='student'?'<select name="payload_'+f[0]+'" '+(f[4]?'required':'')+'>'+studentSelect+'</select>':f[2]==='fee'?'<select name="payload_'+f[0]+'" '+(f[4]?'required':'')+'>'+feeSelect+'</select>':f[2]==='exam'?'<select name="payload_'+f[0]+'" '+(f[4]?'required':'')+'>'+examSelect+'</select>':f[2]==='audience'?'<select name="payload_'+f[0]+'"><option value="all">'+esc(t('audienceEveryone'))+'</option><option value="students">'+esc(t('audienceStudents'))+'</option><option value="guardians">'+esc(t('audienceGuardians'))+'</option><option value="teachers">'+esc(t('audienceTeachers'))+'</option><option value="accountants">'+esc(t('audienceAccountants'))+'</option><option value="staff">'+esc(t('audienceStaff'))+'</option><option value="parents">'+esc(t('audienceParents'))+'</option></select>':f[2]==='textarea'?'<textarea name="payload_'+f[0]+'" '+(f[4]?'required':'')+'></textarea>':'<input name="payload_'+f[0]+'" type="'+f[2]+'" placeholder="'+esc(f[3])+'" '+(f[4]?'required':'')+'>')+'</div>').join('');
$('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t(module))+'</h1><p class="muted">School-scoped records</p></div>'+(canWrite?'<button class="primary" id="toggle-record">'+esc(t('add'))+'</button>':'')+'</div>'+(canWrite?'<form id="record-form" class="card hidden"><input type="hidden" name="record_id" value=""><div class="row"><div class="field"><label>'+esc(t('title'))+'</label><input name="title" required maxlength="180"></div><div class="field"><label>'+esc(t('date'))+'</label><input name="record_date" type="date"></div>'+ '<div class="field"><label>'+esc(module==='payments'?'Payment amount':t('amount'))+' ('+esc(school.currency||'BDT')+')</label><input name="amount" type="number" min="0.01" step="0.01" placeholder="'+esc(module==='payments'?'Leave blank to pay full balance':'')+'">'+(module==='payments'?'<small class="muted">Enter an installment amount, or leave blank to pay the full outstanding balance.</small>':'')+'</div><div class="field"><label>'+esc(t('status'))+'</label><select name="status"><option value="active">Active</option><option value="draft">Draft</option><option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="unpaid">Unpaid</option><option value="paid">Paid</option><option value="cancelled">Cancelled</option></select></div>'+extraFields+'</div><button type="submit" class="primary">'+esc(t('save'))+'</button></form>':'')+'<div class="card tablewrap" style="margin-top:12px"><table><thead><tr><th>'+esc(t('title'))+'</th><th>'+esc(t('date'))+'</th><th>'+esc(t('amount'))+'</th><th>'+esc(t('status'))+'</th><th>Details</th>'+(canWrite?'<th>Actions</th>':'')+'</tr></thead><tbody>'+rows.map(r=>'<tr><td>'+esc(r.title)+'</td><td>'+esc(r.record_date||'')+'</td><td>'+(module==='fees'?t('total')+': '+esc(r.amount||'0')+' · '+t('paid')+': '+esc(r.paid_amount||'0.00')+' · '+t('due')+': '+esc(r.balance_due??r.amount??'0')+' '+esc(school.currency||'BDT'):esc(r.amount||''))+'</td><td><span class="pill">'+esc(r.status==='partial'?t('partiallyPaid'):r.status)+'</span></td><td>'+esc(JSON.stringify(r.payload||{}))+'</td>'+(canWrite?'<td>'+(module!=='payments'&&(user.role==='school_admin'||Number(r.created_by)===Number(user.id))&&!(module==='fees'&&Number(r.paid_amount||0)>0)?'<button class="soft" data-edit-record="'+r.id+'">Edit</button>':'')+((user.role==='school_admin'||user.role==='accountant')&&module==='payments'&&r.status==='paid'?'<button class="soft" data-print-receipt="'+r.id+'">Print receipt</button>':'')+(user.role==='school_admin'?'<button class="danger" data-delete-record="'+r.id+'">Delete</button>':'')+'</td>':'')+'</tr>').join('')+'</tbody></table>'+(rows.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</div>';
$('view').querySelectorAll('button[data-edit-record]').forEach(button=>button.onclick=()=>{
 const record=rows.find(item=>String(item.id)===button.dataset.editRecord);const form=$('record-form');if(!record||!form)return;
 form.classList.remove('hidden');form.elements.record_id.value=record.id;form.elements.title.value=record.title||'';form.elements.record_date.value=record.record_date||'';form.elements.amount.value=record.amount??'';form.elements.status.value=record.status||'active';
 (moduleFields[module]||[]).forEach(field=>{const input=form.elements['payload_'+field[0]];if(input)input.value=record.payload?.[field[0]]??''});
 const submit=form.querySelector('button[type="submit"]');if(submit)submit.textContent=lang==='bn'?'হালনাগাদ':'Update';form.scrollIntoView({behavior:'smooth',block:'start'});
});
if(canWrite){
$('toggle-record').onclick=()=>{
 const form=$('record-form');form.reset();form.elements.record_id.value='';
 const submit=form.querySelector('button[type="submit"]');if(submit)submit.textContent=t('save');
 if(module==='fees')form.elements.status.value='unpaid';
 if(module==='attendance')form.elements.status.value='present';
 if(module==='payments')form.elements.status.value='paid';
 form.classList.toggle('hidden');
};
if(module==='fees')$('record-form').elements.status.value='unpaid';
if(module==='attendance')$('record-form').elements.status.value='present';
if(module==='payments')$('record-form').elements.status.value='paid';
if(module==='payments'){const feeInput=$('record-form').elements.payload_fee_record_id;const studentInput=$('record-form').elements.payload_student_id;const syncPaymentStudent=()=>{const opt=feeInput.selectedOptions[0];if(opt&&opt.dataset.student&&studentInput)studentInput.value=opt.dataset.student;if(opt&&opt.dataset.amount)$('record-form').elements.amount.value=opt.dataset.amount;};feeInput.onchange=syncPaymentStudent;if(studentInput)studentInput.onchange=syncPaymentStudent;}
if(module==='results'){const examInput=$('record-form').elements.payload_exam_record_id;const subjectInput=$('record-form').elements.payload_subject;const totalInput=$('record-form').elements.payload_total_marks;const syncExamDetails=()=>{const opt=examInput?.selectedOptions?.[0];if(!opt)return;if(subjectInput)subjectInput.value=opt.dataset.subject||'';if(totalInput)totalInput.value=opt.dataset.total||'';};if(examInput)examInput.onchange=syncExamDetails;}
$('record-form').onsubmit=async e=>{
e.preventDefault();const fd=new FormData(e.target),data={title:fd.get('title'),status:fd.get('status')},payload={};
if(fd.get('record_date'))data.record_date=fd.get('record_date');
if(fd.get('amount'))data.amount=Number(fd.get('amount'));
(moduleFields[module]||[]).forEach(f=>{const raw=fd.get('payload_'+f[0]);if(raw!==null&&String(raw).trim()!==''){payload[f[0]]=(['student_id','fee_record_id','exam_record_id'].includes(f[0])||f[2]==='number')?Number(raw):raw}});
if(Object.keys(payload).length)data.payload=payload;
const recordId=fd.get('record_id');try{await api('/records/'+module+(recordId?'/'+recordId:''),{method:recordId?'PATCH':'POST',body:JSON.stringify(data)});msg(recordId?'Record updated.':'Record saved.');await recordsView(module)}catch(err){msg(err.message,true)}
};
}
if(module==='payments'){
 const feeInput=$('record-form')?.elements?.['payload_fee_record_id'];
 const studentInput=$('record-form')?.elements?.['payload_student_id'];
 if(feeInput&&studentInput)feeInput.addEventListener('change',()=>{const option=feeInput.selectedOptions[0];if(option?.dataset.student)studentInput.value=option.dataset.student;const amountInput=$('record-form').elements.amount;if(amountInput&&option?.dataset.amount)amountInput.placeholder='Balance due: '+option.dataset.amount+' '+(school.currency||'BDT')});
}
$('view').querySelectorAll('button[data-delete-record]').forEach(b=>b.onclick=async()=>{if(!confirm('Delete this record?'))return;try{await api('/records/'+module+'/'+b.dataset.deleteRecord,{method:'DELETE'});msg('Record deleted.');await recordsView(module)}catch(e){msg(e.message,true)}});
}
$('view').querySelectorAll('button[data-print-receipt]').forEach(b=>b.onclick=async()=>{const win=window.open('','_blank','width=760,height=850');if(!win){msg('Allow pop-ups to print a fee receipt.',true);return}try{const d=await api('/reports/fee-receipts/'+b.dataset.printReceipt);const r=d.data,schoolInfo=r.school||{},student=r.student||{},fee=r.fee||{},payment=r.payment||{};win.document.write('<!doctype html><html><head><meta charset="utf-8"><title>Fee receipt '+esc(r.receipt_number)+'</title><style>body{font:15px/1.5 system-ui,sans-serif;color:#172033;padding:28px;max-width:720px;margin:auto}h1{margin-bottom:4px}.muted{color:#667085}.line{border-bottom:1px solid #ddd;padding:10px 0;display:flex;justify-content:space-between;gap:16px}.total{font-size:22px;font-weight:800;margin-top:20px}.stamp{border:2px solid #087443;color:#087443;padding:5px 12px;display:inline-block;border-radius:8px;font-weight:800}</style></head><body><h1>'+esc(schoolInfo.name)+'</h1><p class="muted">'+esc(schoolInfo.email||'')+' '+esc(schoolInfo.phone||'')+'</p><hr><div style="display:flex;justify-content:space-between;gap:20px"><div><h2>Fee payment receipt</h2><p>Receipt: <b>'+esc(r.receipt_number)+'</b></p></div><span class="stamp">PAYMENT RECEIVED</span></div><div class="line"><span>Student</span><b>'+esc(student.name)+'</b></div><div class="line"><span>Admission / class</span><b>'+esc(student.admission_number)+' · '+esc(student.class_name)+' '+esc(student.section||'')+'</b></div><div class="line"><span>Fee</span><b>'+esc(fee.title)+'</b></div><div class="line"><span>Total fee</span><b>'+esc(fee.amount)+' '+esc(schoolInfo.currency||'BDT')+'</b></div><div class="line"><span>Total paid to date</span><b>'+esc(fee.paid_amount)+' '+esc(schoolInfo.currency||'BDT')+'</b></div><div class="line"><span>Balance due</span><b>'+esc(fee.balance_due)+' '+esc(schoolInfo.currency||'BDT')+'</b></div><div class="line"><span>Fee status</span><b>'+esc(fee.status)+'</b></div><div class="line"><span>Payment date</span><b>'+esc(payment.record_date||'')+'</b></div><div class="line"><span>Method</span><b>'+esc(payment.payment_method||'—')+'</b></div><div class="line"><span>Reference</span><b>'+esc(payment.transaction_reference||'—')+'</b></div><div class="total">This payment: '+esc(payment.amount)+' '+esc(schoolInfo.currency||'BDT')+'</div><p class="muted" style="margin-top:32px">Generated '+esc(new Date(r.issued_at).toLocaleString())+'</p><script>window.onload=()=>window.print()<\/script></body></html>');win.document.close();win.focus()}catch(err){win.close();msg(err.message,true)}});

async function libraryView(){
 const canManage=user.role==='school_admin',canIssue=canManage||user.role==='teacher';
 const [bookData,loanData]=await Promise.all([api('/library/books'),api('/library/loans')]);
 const books=bookData.books||[],loans=loanData.loans||[];
 let students=[];
 if(canIssue){const d=await api('/students?per_page=100');students=d.data||[]}
 const bookOptions=books.filter(b=>Number(b.copies_available)>0).map(b=>'<option value="'+b.id+'">'+esc(b.title)+' ('+esc(b.copies_available)+' available)</option>').join('');
 const studentOptions=students.filter(s=>s.status==='active').map(s=>'<option value="'+s.id+'">'+esc(s.name)+' — '+esc(s.admission_number)+'</option>').join('');
 $('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('library'))+'</h1><p class="muted">Book catalogue, loans and returns.</p></div></div>'+
 (canManage?'<form id="book-form" class="card"><h2>Add book</h2><div class="row"><div class="field"><label>Title</label><input name="title" required maxlength="200"></div><div class="field"><label>Author</label><input name="author" maxlength="160"></div><div class="field"><label>ISBN</label><input name="isbn" maxlength="40"></div><div class="field"><label>Category</label><input name="category" maxlength="100"></div><div class="field"><label>Total copies</label><input name="copies_total" type="number" min="1" max="10000" value="1" required></div></div><button class="primary">'+esc(t('save'))+'</button></form>':'')+
 (canIssue?'<form id="loan-form" class="card" style="margin-top:12px"><h2>Issue book</h2><div class="row"><div class="field"><label>Book</label><select name="book_id" required>'+bookOptions+'</select></div><div class="field"><label>Student</label><select name="student_id" required>'+studentOptions+'</select></div><div class="field"><label>Issue date</label><input name="issued_on" type="date" value="'+new Date().toISOString().slice(0,10)+'" required></div><div class="field"><label>Due date</label><input name="due_on" type="date" required></div></div><button class="primary">'+esc(t('save'))+'</button></form>':'')+
 '<section class="card" style="margin-top:12px"><h2>Books</h2><div class="tablewrap"><table><thead><tr><th>Title</th><th>Author</th><th>ISBN</th><th>Total</th><th>Available</th></tr></thead><tbody>'+books.map(b=>'<tr><td>'+esc(b.title)+'</td><td>'+esc(b.author||'')+'</td><td>'+esc(b.isbn||'')+'</td><td>'+esc(b.copies_total)+'</td><td>'+esc(b.copies_available)+'</td></tr>').join('')+'</tbody></table></div>'+(books.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</section>'+
 '<section class="card" style="margin-top:12px"><h2>Loans</h2><div class="tablewrap"><table><thead><tr><th>Book</th><th>Student</th><th>Issued</th><th>Due</th><th>Returned</th>'+(canIssue?'<th>Action</th>':'')+'</tr></thead><tbody>'+loans.map(l=>'<tr><td>'+esc(l.book_title)+'</td><td>'+esc(l.student_name)+'</td><td>'+esc(l.issued_on)+'</td><td>'+esc(l.due_on)+'</td><td>'+esc(l.returned_on||'—')+'</td>'+(canIssue?'<td>'+(l.returned_on?'—':'<button class="soft" data-return-loan="'+l.id+'">Mark returned</button>')+'</td>':'')+'</tr>').join('')+'</tbody></table></div>'+(loans.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</section>';
 if(canManage)$('book-form').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));d.copies_total=Number(d.copies_total);try{await api('/library/books',{method:'POST',body:JSON.stringify(d)});msg('Book added.');await libraryView()}catch(err){msg(err.message,true)}};
 if(canIssue)$('loan-form').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));d.book_id=Number(d.book_id);d.student_id=Number(d.student_id);try{await api('/library/loans',{method:'POST',body:JSON.stringify(d)});msg('Book issued.');await libraryView()}catch(err){msg(err.message,true)}};
 $('view').querySelectorAll('[data-return-loan]').forEach(b=>b.onclick=async()=>{try{await api('/library/loans/'+b.dataset.returnLoan+'/return',{method:'PATCH'});msg('Book return recorded.');await libraryView()}catch(err){msg(err.message,true)}});
}
async function inventoryView(){
 const isAdmin=user.role==='school_admin';
 const d=await api('/inventory'),items=d.items||[];
 $('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('inventory'))+'</h1><p class="muted">Track school supplies and available stock.</p></div></div>'+
 (isAdmin?'<form id="inventory-form" class="card"><h2>Add inventory item</h2><div class="row"><div class="field"><label>Item name</label><input name="item_name" required maxlength="200"></div><div class="field"><label>Category</label><input name="category" maxlength="100"></div><div class="field"><label>Quantity</label><input name="quantity" type="number" min="0" step="0.01" value="0" required></div><div class="field"><label>Unit</label><input name="unit" value="piece" maxlength="40" required></div><div class="field"><label>Notes</label><input name="notes" maxlength="2000"></div></div><button class="primary">'+esc(t('save'))+'</button></form>':'')+
 '<section class="card tablewrap" style="margin-top:12px"><table><thead><tr><th>Item</th><th>Category</th><th>Quantity</th><th>Unit</th><th>Notes</th><th>Actions</th></tr></thead><tbody>'+items.map(item=>'<tr><td>'+esc(item.item_name)+'</td><td>'+esc(item.category||'')+'</td><td><input data-quantity="'+item.id+'" type="number" min="0" step="0.01" value="'+esc(item.quantity)+'" style="min-width:90px"></td><td>'+esc(item.unit)+'</td><td>'+esc(item.notes||'')+'</td><td><button class="soft" data-save-stock="'+item.id+'">Save quantity</button>'+(isAdmin?'<button class="danger" data-delete-stock="'+item.id+'">Delete</button>':'')+'</td></tr>').join('')+'</tbody></table>'+(items.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</section>';
 if(isAdmin)$('inventory-form').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));d.quantity=Number(d.quantity);try{await api('/inventory',{method:'POST',body:JSON.stringify(d)});msg('Inventory item added.');await inventoryView()}catch(err){msg(err.message,true)}};
 $('view').querySelectorAll('[data-save-stock]').forEach(b=>b.onclick=async()=>{const field=$('view').querySelector('[data-quantity="'+b.dataset.saveStock+'"]');try{await api('/inventory/'+b.dataset.saveStock,{method:'PATCH',body:JSON.stringify({quantity:Number(field.value)})});msg('Stock quantity updated.');await inventoryView()}catch(err){msg(err.message,true)}});
 $('view').querySelectorAll('[data-delete-stock]').forEach(b=>b.onclick=async()=>{if(!confirm('Delete this inventory item?'))return;try{await api('/inventory/'+b.dataset.deleteStock,{method:'DELETE'});msg('Inventory item deleted.');await inventoryView()}catch(err){msg(err.message,true)}});
}

async function usersView(){
if(user.role!=='school_admin')throw new Error('Only school administrators can manage accounts.');
const [d,sd]=await Promise.all([api('/users?per_page=100'),api('/students?per_page=100&status=active')]);const rows=d.data||[],students=sd.data||[];
const studentOptions='<option value="">Select linked student…</option>'+students.map(s=>'<option value="'+s.id+'">'+esc(s.name)+' — '+esc(s.admission_number)+'</option>').join('');
$('view').innerHTML='<div class="toolbar"><div><h1>'+esc(t('users'))+'</h1><p class="muted">School-specific accounts and roles</p></div><button class="primary" id="toggle-user">'+esc(t('add'))+'</button></div><form id="user-form" class="card hidden"><div class="row"><div class="field"><label>'+esc(t('name'))+'</label><input name="name" required></div><div class="field"><label>'+esc(t('email'))+'</label><input name="email" type="email" required></div><div class="field"><label>Role</label><select name="role"><option value="teacher">Teacher</option><option value="accountant">Accountant</option><option value="guardian">Guardian</option><option value="student">Student</option><option value="school_admin">School Admin</option></select></div><div class="field" id="student-link-field"><label>Linked student (required for student role)</label><select name="student_id">'+studentOptions+'</select></div><div class="field hidden" id="guardian-link-field"><label>Linked students (select one or more)</label><select name="student_ids" multiple size="4">'+studentOptions+'</select></div><div class="field"><label>Password (at least 12 characters)</label><input name="password" type="password" minlength="12" required></div><div class="field"><label>Confirm password</label><input name="password_confirmation" type="password" minlength="12" required></div></div><button class="primary">'+esc(t('save'))+'</button></form><div class="card tablewrap" style="margin-top:12px"><table><thead><tr><th>'+esc(t('name'))+'</th><th>'+esc(t('email'))+'</th><th>Role</th><th>Linked student</th><th>Status</th><th>Action</th></tr></thead><tbody>'+rows.map(u=>'<tr><td>'+esc(u.name)+'</td><td>'+esc(u.email)+'</td><td>'+esc(u.role)+'</td><td>'+esc(u.student?.name||(u.linked_students||[]).map(s=>s.name).join(', '))+'</td><td>'+esc(u.is_active?'Active':'Disabled')+'</td><td>'+(u.role==='guardian'?'<button class="secondary" data-guardian-links="'+u.id+'" data-linked="'+(u.linked_students||[]).map(s=>s.id).join(',')+'">Edit linked students</button> ':'')+'<button class="'+(u.is_active?'danger':'soft')+'" data-id="'+u.id+'" data-active="'+(u.is_active?'0':'1')+'">'+(u.is_active?'Disable':'Enable')+'</button></td></tr>').join('')+'</tbody></table></div>';
$('toggle-user').onclick=()=>$('user-form').classList.toggle('hidden');
$('user-form').elements.role.onchange=()=>{$('student-link-field').classList.toggle('hidden',$('user-form').elements.role.value!=='student');$('guardian-link-field').classList.toggle('hidden',$('user-form').elements.role.value!=='guardian')};
$('user-form').elements.role.dispatchEvent(new Event('change'));
$('user-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));if(!data.student_id)delete data.student_id;else data.student_id=Number(data.student_id);const linked=Array.from(e.target.elements.student_ids.selectedOptions).map(o=>Number(o.value)).filter(Boolean);delete data.student_ids;if(data.role==='guardian')data.student_ids=linked;try{await api('/users',{method:'POST',body:JSON.stringify(data)});msg('Account created.');await usersView()}catch(err){msg(err.message,true)}};
$('view').querySelectorAll('button[data-guardian-links]').forEach(b=>b.onclick=async()=>{const choices=students.map(s=>s.id+': '+s.name+' ('+s.admission_number+')').join('\n');const current=b.dataset.linked||'';const answer=prompt('Enter one or more active student IDs, separated by commas. Available students:\n'+choices,current);if(answer===null)return;const ids=answer.split(',').map(v=>Number(v.trim())).filter(Number.isInteger).filter(v=>v>0);if(!ids.length){msg('Enter at least one valid student ID.',true);return}try{await api('/users/'+b.dataset.guardianLinks+'/guardian-students',{method:'PATCH',body:JSON.stringify({student_ids:[...new Set(ids)]})});msg('Guardian student links updated.');await usersView()}catch(e){msg(e.message,true)}});
$('view').querySelectorAll('button[data-id]').forEach(b=>b.onclick=async()=>{try{await api('/users/'+b.dataset.id+'/status',{method:'PATCH',body:JSON.stringify({is_active:b.dataset.active==='1'})});await usersView()}catch(e){msg(e.message,true)}});
}
async function reportsView(){
let students=[];
if(user.role==='student'){if(user.student)students=[user.student]}
else if(user.role==='guardian'){students=user.linked_students||[]}
else{const d=await api('/students?per_page=100');students=d.data||[]}
if(!students.length){$('view').innerHTML='<div class="card"><h1>Student reports</h1><p class="muted">No linked student records are available for this account.</p></div>';return}
$('view').innerHTML='<div class="toolbar"><div><h1>Student report / marksheet</h1><p class="muted">Attendance, academic results and fee summary.</p></div><div class="actions"><select id="report-student" style="min-width:230px">'+students.map(s=>'<option value="'+s.id+'">'+esc(s.name)+' — '+esc(s.admission_number)+'</option>').join('')+'</select><button id="load-report" class="primary">Generate report</button></div></div><div id="report-content"></div>';
async function loadReport(){const id=$('report-student').value;try{const d=await api('/reports/students/'+id);const s=d.student,schoolInfo=d.school||{},sum=d.summary||{},records=d.records||{};const money=schoolInfo.currency||'BDT';const stat=(label,value)=>'<div class="card stat"><span class="muted">'+esc(label)+'</span><strong>'+esc(value??'—')+'</strong></div>';const table=(title,items,fields)=>'<section class="card" style="margin-top:12px"><h2>'+esc(title)+'</h2><div class="tablewrap"><table><thead><tr>'+fields.map(f=>'<th>'+esc(f[1])+'</th>').join('')+'</tr></thead><tbody>'+items.map(r=>'<tr>'+fields.map(f=>'<td>'+esc(f[2](r)??'')+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>'+(items.length?'':'<div class="empty">'+esc(t('empty'))+'</div>')+'</section>';$('report-content').innerHTML='<div class="card" id="print-report"><div class="toolbar"><div><h2>'+esc(schoolInfo.name||'School')+'</h2><h1>'+esc(s.name)+'</h1><p class="muted">Admission: '+esc(s.admission_number)+' · Class: '+esc(s.class_name)+' '+esc(s.section||'')+' · Roll: '+esc(s.roll_number||'')+'</p></div><button id="print-report-button" class="soft">Print report</button></div><div class="stats">'+stat('Attendance records',sum.attendance_records)+stat('Present / Absent / Late',String(sum.present||0)+' / '+String(sum.absent||0)+' / '+String(sum.late||0))+stat('Marks percentage',sum.percentage===null?'—':String(sum.percentage)+'%')+stat('Average GPA',sum.average_gpa===null?'—':sum.average_gpa)+stat('Unpaid fees',String(sum.unpaid_fees||0)+' '+money)+stat('Paid amount',String(sum.paid_amount||0)+' '+money)+'</div></div>'+table('Results',records.results||[],[['date','Date',r=>r.record_date],['subject','Subject',r=>r.payload?.subject],['marks','Marks',r=>(r.payload?.marks_obtained??'')+' / '+(r.payload?.total_marks??'')],['grade','Grade',r=>r.payload?.grade],['gpa','GPA',r=>r.payload?.gpa]])+table('Attendance',records.attendance||[],[['date','Date',r=>r.record_date],['status','Status',r=>r.status],['note','Details',r=>r.payload?.note||r.title]])+table('Homework',records.homework||[],[['title','Title',r=>r.title],['due','Due date',r=>r.payload?.due_date],['description','Details',r=>r.payload?.description||'']])+table('Exams',records.exams||[],[['title','Exam',r=>r.title],['subject','Subject',r=>r.payload?.subject],['date','Date',r=>r.payload?.exam_date],['total','Total marks',r=>r.payload?.total_marks]])+table('Fees',records.fees||[],[['title','Fee',r=>r.title],['amount','Amount',r=>r.amount],['date','Date',r=>r.record_date],['status','Status',r=>r.status]])+table('Payments',records.payments||[],[['title','Payment',r=>r.title],['amount','Amount',r=>r.amount],['date','Date',r=>r.record_date],['status','Status',r=>r.status]]);$('print-report-button').onclick=()=>window.print()}catch(e){msg(e.message,true)}}
$('load-report').onclick=loadReport;await loadReport()
}
async function settingsView(){if(user.role!=='school_admin')throw new Error('Only school administrators can update settings.');const s=await api('/school');school=s.school;branding();const defaultScheme=[{min:80,max:100,grade:'A+',gpa:5},{min:70,max:79.99,grade:'A',gpa:4},{min:60,max:69.99,grade:'A-',gpa:3.5},{min:50,max:59.99,grade:'B',gpa:3},{min:40,max:49.99,grade:'C',gpa:2},{min:33,max:39.99,grade:'D',gpa:1},{min:0,max:32.99,grade:'F',gpa:0}];$('view').innerHTML='<h1>'+esc(t('settings'))+'</h1><form id="settings-form" class="card"><div class="row"><div class="field"><label>School name</label><input name="name" required value="'+esc(school.name)+'"></div><div class="field"><label>Contact email</label><input name="email" type="email" required value="'+esc(school.email)+'"></div><div class="field"><label>'+esc(t('phone'))+'</label><input name="phone" value="'+esc(school.phone||'')+'"></div><div class="field"><label>Country code (ISO)</label><input name="country_code" minlength="2" maxlength="2" value="'+esc(school.country_code||'BD')+'"></div><div class="field"><label>Currency (ISO)</label><input name="currency" minlength="3" maxlength="3" value="'+esc(school.currency||'BDT')+'"></div><div class="field"><label>Language</label><select name="locale"><option value="en" '+(school.locale==='en'?'selected':'')+'>English</option><option value="bn" '+(school.locale==='bn'?'selected':'')+'>বাংলা</option></select></div><div class="field"><label>Timezone</label><input name="timezone" value="'+esc(school.timezone||'Asia/Dhaka')+'"></div><div class="field"><label>Grading scheme JSON (percentage bands)</label><textarea name="grading_scheme" rows="8">'+esc(JSON.stringify(school.grading_scheme||defaultScheme,null,2))+'</textarea><small class="muted">Each band needs min, max, grade and GPA. Results calculate percentage, grade and GPA from marks when grade/GPA are left blank.</small></div></div><button class="primary">'+esc(t('save'))+'</button></form><form id="branding-form" class="card" style="margin-top:12px" enctype="multipart/form-data"><h2>School branding</h2><div class="row"><div class="field"><label>Logo (JPG/PNG/WebP, max 2 MB)</label><input name="logo" type="file" accept="image/png,image/jpeg,image/webp"></div><div class="field"><label>Cover image (max 5 MB)</label><input name="cover" type="file" accept="image/png,image/jpeg,image/webp"></div></div><button class="primary">'+esc(t('save'))+'</button></form>';
$('settings-form').onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));try{data.grading_scheme=JSON.parse(data.grading_scheme);const d=await api('/school',{method:'PATCH',body:JSON.stringify(data)});school=d.school;branding();msg(d.message)}catch(err){msg(err.message==='Unexpected end of JSON input'?'Grading scheme must be valid JSON.':err.message,true)}};$('branding-form').onsubmit=async e=>{e.preventDefault();const fd=new FormData(e.target);if(!fd.get('logo').size)fd.delete('logo');if(!fd.get('cover').size)fd.delete('cover');try{const d=await api('/school/branding',{method:'POST',body:fd});school=d.school;branding();msg(d.message)}catch(err){msg(err.message,true)}}}
$('login-form').addEventListener('submit',async e=>{e.preventDefault();msg('Signing in…',false,'login-message');try{const d=await api('/login',{method:'POST',body:JSON.stringify({email:$('email').value,password:$('password').value})});token=d.token;sessionStorage.setItem('schoolPortalToken',token);await start()}catch(err){msg(err.message,true,'login-message')}});
$('logout').addEventListener('click',async()=>{try{await api('/logout',{method:'POST'})}catch{}token='';sessionStorage.removeItem('schoolPortalToken');user=null;school=null;show(false);msg('You have been logged out.','','login-message')});
$('language').addEventListener('change',()=>{languageSelected=true;lang=$('language').value;document.documentElement.lang=lang;$('login-subtitle').textContent=lang==='bn'?'আপনার স্কুল অ্যাকাউন্ট দিয়ে লগইন করুন.':'Sign in with your school account.';renderNav();if(!$('app').classList.contains('hidden'))openView(view);else{if(lang==='bn'){$('email-label').textContent='ইমেইল';$('password-label').textContent='পাসওয়ার্ড';$('login-button').textContent='লগইন';const prompt=$('login').querySelector('a[href="/register-school"]');if(prompt){prompt.textContent='আপনার স্কুল নিবন্ধন করুন';prompt.parentNode.childNodes[0].textContent='নতুন স্কুল? '}}else{$('email-label').textContent='Email';$('password-label').textContent='Password';$('login-button').textContent='Sign in';const prompt=$('login').querySelector('a[href="/register-school"]');if(prompt){prompt.textContent='Register your school';prompt.parentNode.childNodes[0].textContent='New school? '}}}});
loadPlatformBranding();if(token){start().catch(e=>{token='';sessionStorage.removeItem('schoolPortalToken');show(false);msg(e.message,true,'login-message')})}else show(false);
})();
</script></body></html>