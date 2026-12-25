const { test } = require('node:test');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const baseURL = process.env.SCHOOL_SAAS_URL || 'http://127.0.0.1:8000';
let browser;

test.before(async () => {
  browser = await chromium.launch({ headless: true });
});

test.after(async () => {
  await browser?.close();
});

for (const viewport of [
  { name: 'desktop', width: 1365, height: 900 },
  { name: 'mobile', width: 390, height: 844 },
]) {
  test(`public and account portals render at ${viewport.name} width`, async () => {
    const page = await browser.newPage({ viewport: { width: viewport.width, height: viewport.height } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));

    for (const route of ['/', '/register-school', '/school-portal', '/subscription', '/super-admin-dashboard']) {
      const response = await page.goto(baseURL + route, { waitUntil: 'domcontentloaded' });
      assert.ok(response && response.status() < 500, `${route} returned a server error`);
      await page.locator('body').waitFor();
      assert.ok((await page.locator('body').innerText()).trim().length > 0, `${route} rendered an empty body`);
    }

    await page.goto(baseURL + '/', { waitUntil: 'domcontentloaded' });
    await page.locator('#public-language').selectOption('bn');
    assert.equal(await page.locator('h1').first().innerText(), 'স্কুল পরিচালনার সবকিছু এক জায়গায়।');
    await page.locator('#public-language').selectOption('en');
    assert.equal(await page.locator('h1').first().innerText(), 'School administration, in one place.');

    await page.goto(baseURL + '/subscription', { waitUntil: 'domcontentloaded' });
    await page.locator('#language').selectOption('bn');
    assert.equal(await page.locator('h1').innerText(), 'সাবস্ক্রিপশন ও নবায়ন');
    await page.locator('#language').selectOption('en');
    assert.equal(await page.locator('h1').innerText(), 'Subscription & renewal');

    await page.goto(baseURL + '/super-admin-dashboard', { waitUntil: 'domcontentloaded' });
    await page.locator('#admin-language').selectOption('bn');
    assert.equal(await page.locator('header .muted').innerText(), 'প্ল্যাটফর্ম পরিচালনা');
    await page.locator('#admin-language').selectOption('en');
    assert.equal(await page.locator('header .muted').innerText(), 'Platform administration');

    await page.goto(baseURL + '/school-portal', { waitUntil: 'domcontentloaded' });
    await page.locator('#login-form').waitFor();
    await page.locator('#email').waitFor();
    await page.locator('#password').waitFor();
    await page.locator('#language').selectOption('bn');
    await page.waitForTimeout(50);
    assert.equal(await page.locator('#email-label').innerText(), 'ইমেইল');

    const dimensions = await page.evaluate(() => ({
      viewport: document.documentElement.clientWidth,
      content: document.documentElement.scrollWidth,
    }));
    assert.ok(dimensions.content <= dimensions.viewport + 2,
      `horizontal overflow at ${viewport.name}: ${JSON.stringify(dimensions)}`);
    assert.deepEqual(errors, [], `browser JavaScript errors: ${errors.join('; ')}`);
    await page.close();
  });
}

test('school registration, Super Admin approval, and school login work end to end', async () => {
  const page = await browser.newPage({ viewport: { width: 1365, height: 900 } });
  const ownerEmail = 'browser-e2e-owner@example.test';
  const ownerPassword = 'School-Owner-Test-2026!';

  await page.goto(baseURL + '/', { waitUntil: 'domcontentloaded' });
  await page.locator('#form input[name="school_name"]').fill('Browser E2E Model School');
  await page.locator('#form input[name="owner_name"]').fill('Browser E2E Owner');
  await page.locator('#form input[name="email"]').fill(ownerEmail);
  await page.locator('#country').selectOption('BD');
  await page.locator('#currency').selectOption('BDT');
  await page.locator('#registration-locale').selectOption('en');
  await page.locator('#plan').selectOption('basic');
  await page.locator('#form input[name="password"]').fill(ownerPassword);
  await page.locator('#form input[name="password_confirmation"]').fill(ownerPassword);
  await page.locator('#form button[type="submit"]').click();
  await page.locator('#message:not(.hidden)').waitFor();
  assert.match(await page.locator('#message').innerText(), /Registration received/i);

  page.on('dialog', dialog => dialog.accept());
  await page.goto(baseURL + '/super-admin-dashboard', { waitUntil: 'domcontentloaded' });
  await page.locator('#email').fill('admin@example.test');
  await page.locator('#password').fill('Browser-Test-Admin-Password-2026!');
  await page.locator('#login-form button[type="submit"]').click();
  await page.locator('#dashboard:not(.hidden)').waitFor();
  const schoolRow = page.locator('#school-rows tr').filter({ hasText: 'Browser E2E Model School' });
  await schoolRow.waitFor();
  await schoolRow.locator('button[data-action="approve"]').click();
  await schoolRow.locator('button[data-action="manage-subscription"]').waitFor();

  await page.goto(baseURL + '/school-portal', { waitUntil: 'domcontentloaded' });
  await page.locator('#email').fill(ownerEmail);
  await page.locator('#password').fill(ownerPassword);
  await page.locator('#login-button').click();
  await page.locator('#app:not(.hidden)').waitFor();
  assert.equal(await page.locator('#login').evaluate(el => el.classList.contains('hidden')), true);
  assert.equal(await page.locator('#school-name').innerText(), 'Browser E2E Model School');
  await page.close();
});
