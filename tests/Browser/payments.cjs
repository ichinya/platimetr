const assert = require('node:assert/strict');
const { test } = require('node:test');
const { chromium } = require('playwright-core');

const baseURL = process.env.BROWSER_TEST_URL || 'http://127.0.0.1:8080';

test('Payment comparison and travel budget work on a mobile screen', async (t) => {
    const browser = await chromium.launch();
    t.after(() => browser.close());
    const page = await browser.newPage({ baseURL, viewport: { width: 390, height: 844 } });
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/*', (route) => new URL(route.request().url()).origin === new URL(baseURL).origin
        ? route.continue() : route.abort());

    const comparison = await page.goto('/find/suno/pro');
    assert.equal(comparison.status(), 200);
    await page.locator('.offers .offer.boloto').first().waitFor();
    assert.match(await page.locator('.result-header .source-line').innerText(), /06\.12\.2026/);
    await page.locator('[data-action="edit"]').click();
    await page.locator('#amount').fill('100');
    await page.locator('#amount-form [type="submit"]').click();
    await page.getByText('Предложения магазинов скрыты.', { exact: false }).waitFor();
    assert.equal(await page.locator('.offers .offer.boloto, #renewals').count(), 0);
    await page.locator('[data-action="edit"]').click();
    await page.locator('#amount').fill('10,00');
    await page.locator('#amount-form [type="submit"]').click();
    await page.locator('.offers .offer.boloto').first().waitFor();

    await page.locator('[data-action="edit"]').click();
    await page.locator('#tax').selectOption('fixed');
    await page.locator('#tax-value').fill('0.50');
    await page.locator('#amount-form [type="submit"]').click();
    assert.match(await page.locator('#main').innerText(), /\$10,50/);

    await page.goto('/find/kling/standard-1y');
    const annual = page.locator('.offers .offer.kartli').first();
    await annual.getByText('Остаток к концу года', { exact: false }).waitFor();
    assert.match(await annual.innerText(), /За год · первый платёж/);
    await annual.locator('button[data-detail]').click();
    await page.getByText('Пополнения за следующие 11 месяцев', { exact: false }).waitFor();
    await page.goto('/tools#travel');
    await page.locator('[data-explore-action="trip-months"][data-value="3"]').click();
    await page.locator('[data-explore-action="trip-months"][aria-pressed="true"][data-value="3"]').waitFor();
    await page.locator('[data-explore-field="travelV2.budget"]').fill('300');
    await page.locator('[data-explore-field="travelV2.phone"]').uncheck();
    await page.locator('.e-travel-price strong').first().waitFor();
    assert.deepEqual(errors, []);
});
