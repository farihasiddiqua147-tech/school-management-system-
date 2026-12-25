(() => {
  const languageSelect = document.getElementById('public-language');
  const registrationLanguage = document.getElementById('registration-locale');
  if (!languageSelect || !registrationLanguage) return;

  const translations = {
    'Interface language': 'ইন্টারফেসের ভাষা',
    'School login': 'স্কুল লগইন',
    'Subscription renewal': 'সাবস্ক্রিপশন নবায়ন',
    'Super Admin': 'সুপার অ্যাডমিন',
    'A smarter way to manage your school': 'স্কুল পরিচালনার আরও সহজ উপায়',
    'School administration, in one place.': 'স্কুল পরিচালনার সবকিছু এক জায়গায়।',
    'Manage student records, attendance, homework, exams, results, fees and school notices through a responsive school portal.': 'রেসপনসিভ স্কুল পোর্টালের মাধ্যমে শিক্ষার্থীর তথ্য, উপস্থিতি, বাড়ির কাজ, পরীক্ষা, ফলাফল, ফি ও নোটিশ পরিচালনা করুন।',
    'Register your school': 'আপনার স্কুল নিবন্ধন করুন',
    'Designed for everyday school work': 'প্রতিদিনের স্কুল পরিচালনার জন্য তৈরি',
    '✓ Student admission and records': '✓ শিক্ষার্থী ভর্তি ও রেকর্ড',
    '✓ Role-based school accounts': '✓ ভূমিকা অনুযায়ী স্কুল অ্যাকাউন্ট',
    '✓ Attendance, exams and results': '✓ উপস্থিতি, পরীক্ষা ও ফলাফল',
    '✓ Fees, notices and school settings': '✓ ফি, নোটিশ ও স্কুল সেটিংস',
    'Registration requires platform approval. A 30-day trial starts after approval.': 'নিবন্ধনের জন্য প্ল্যাটফর্মের অনুমোদন প্রয়োজন। অনুমোদনের পর ৩০ দিনের ট্রায়াল শুরু হবে।',
    'Subscription plans': 'সাবস্ক্রিপশন প্ল্যান',
    'Every plan begins with a 30-day trial after school approval.': 'স্কুল অনুমোদনের পর প্রতিটি প্ল্যানে ৩০ দিনের ট্রায়াল পাওয়া যাবে।',
    'Submit your school details. Your login will be available after the platform administrator approves the registration.': 'স্কুলের তথ্য জমা দিন। প্ল্যাটফর্ম অ্যাডমিন অনুমোদন করলে লগইন চালু হবে।',
    'School name': 'স্কুলের নাম',
    'Owner / administrator name': 'মালিক / অ্যাডমিনের নাম',
    'Contact email (also login email)': 'যোগাযোগের ইমেইল (লগইন ইমেইলও)',
    'Country': 'দেশ',
    'Currency': 'মুদ্রা',
    'Subscription plan': 'সাবস্ক্রিপশন প্ল্যান',
    'Password (at least 12 characters)': 'পাসওয়ার্ড (কমপক্ষে ১২ অক্ষর)',
    'Confirm password': 'পাসওয়ার্ড নিশ্চিত করুন',
    'Submit registration': 'নিবন্ধন জমা দিন',
    'Choose plan': 'প্ল্যান নির্বাচন করুন',
    '/ month': '/ মাস',
    'incl. VAT': 'ভ্যাটসহ',
    'Unlimited students': 'সীমাহীন শিক্ষার্থী',
    'students': 'শিক্ষার্থী',
    'student': 'শিক্ষার্থী',
    'students attendance classes homework exams results fees notices library reports accounts branding priority support all modules': 'শিক্ষার্থী উপস্থিতি শ্রেণি বাড়ির কাজ পরীক্ষা ফলাফল ফি নোটিশ লাইব্রেরি প্রতিবেদন অ্যাকাউন্ট ব্র্যান্ডিং অগ্রাধিকারভিত্তিক সাপোর্ট সব মডিউল',
    'Bangladesh': 'বাংলাদেশ',
    'United States': 'যুক্তরাষ্ট্র',
    'United Kingdom': 'যুক্তরাজ্য',
    'India': 'ভারত',
    'Pakistan': 'পাকিস্তান',
    'Malaysia': 'মালয়েশিয়া',
    'United Arab Emirates': 'সংযুক্ত আরব আমিরাত',
    'Saudi Arabia': 'সৌদি আরব',
    'Canada': 'কানাডা',
    'Australia': 'অস্ট্রেলিয়া',
    'BDT — Bangladeshi Taka': 'BDT — বাংলাদেশি টাকা',
    'USD — US Dollar': 'USD — মার্কিন ডলার',
    'GBP — British Pound': 'GBP — ব্রিটিশ পাউন্ড',
    'INR — Indian Rupee': 'INR — ভারতীয় রুপি',
    'PKR — Pakistani Rupee': 'PKR — পাকিস্তানি রুপি',
    'MYR — Malaysian Ringgit': 'MYR — মালয়েশিয়ান রিঙ্গিত',
    'AED — UAE Dirham': 'AED — আমিরাতি দিরহাম',
    'SAR — Saudi Riyal': 'SAR — সৌদি রিয়াল',
    'CAD — Canadian Dollar': 'CAD — কানাডিয়ান ডলার',
    'AUD — Australian Dollar': 'AUD — অস্ট্রেলিয়ান ডলার',
    'Plans are temporarily unavailable. You can still register below.': 'প্ল্যানগুলো সাময়িকভাবে পাওয়া যাচ্ছে না। নিচে নিবন্ধন করতে পারবেন।',
    'Request failed': 'অনুরোধ ব্যর্থ হয়েছে',
    'Registration received. School access starts after super-admin approval. A 30-day trial begins on approval. Please keep your login email and wait for approval.': 'নিবন্ধন গ্রহণ করা হয়েছে। সুপার অ্যাডমিন অনুমোদনের পর স্কুলের অ্যাক্সেস চালু হবে এবং ৩০ দিনের ট্রায়াল শুরু হবে। লগইন ইমেইলটি সংরক্ষণ করুন।',
    'An account with this email already exists.': 'এই ইমেইল দিয়ে ইতিমধ্যে একটি অ্যাকাউন্ট রয়েছে।',
    'The selected plan is unavailable.': 'নির্বাচিত প্ল্যানটি বর্তমানে পাওয়া যাচ্ছে না।',
    'The given data was invalid.': 'প্রদত্ত তথ্য সঠিক নয়।',
    'The password field confirmation does not match.': 'পাসওয়ার্ড নিশ্চিতকরণের সঙ্গে মিলছে না।'
  };
  const reverse = Object.fromEntries(Object.entries(translations).map(([english, bangla]) => [bangla, english]));
  registrationLanguage.value = languageSelect.value;

  function localize(raw) {
    const value = String(raw ?? '');
    const trimmed = value.trim();
    const translated = languageSelect.value === 'bn' ? translations[trimmed] : reverse[trimmed];
    if (translated) return value.replace(trimmed, translated);
    if (languageSelect.value === 'bn') {
      const count = trimmed.match(/^(\d+) students$/);
      if (count) return value.replace(trimmed, count[1] + ' জন শিক্ষার্থী');
    } else {
      const count = trimmed.match(/^(\d+) জন শিক্ষার্থী$/);
      if (count) return value.replace(trimmed, count[1] + ' students');
    }
    return value;
  }

  function translatePage() {
    document.documentElement.lang = languageSelect.value;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    for (const node of nodes) {
      if (node.parentElement?.closest('script,style')) continue;
      const translatedText = localize(node.nodeValue);
      if (translatedText !== node.nodeValue) node.nodeValue = translatedText;
    }
    document.querySelectorAll('[aria-label],[placeholder],[title]').forEach(element => {
      for (const attribute of ['aria-label', 'placeholder', 'title']) {
        if (element.hasAttribute(attribute)) element.setAttribute(attribute, localize(element.getAttribute(attribute)));
      }
    });
  }

  languageSelect.addEventListener('change', () => {
    registrationLanguage.value = languageSelect.value;
    translatePage();
  });
  registrationLanguage.addEventListener('change', () => {
    languageSelect.value = registrationLanguage.value;
    translatePage();
  });
  document.getElementById('form')?.addEventListener('reset', () => {
    queueMicrotask(() => {
      registrationLanguage.value = languageSelect.value;
      translatePage();
    });
  });

  const observer = new MutationObserver(() => translatePage());
  observer.observe(document.body, { subtree: true, childList: true });
  translatePage();
})();