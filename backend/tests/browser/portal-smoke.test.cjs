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
