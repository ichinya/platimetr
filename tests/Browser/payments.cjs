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

    await page.goto('/providers/kartli');
    await page.locator('a[href="/cards/kartli/travel"]').click();
    assert.match(await page.locator('h1').innerText(), /Для путешествий/);
    await page.locator('a.profile-cta').click();
    assert.equal(await page.locator('select[name="balanceCard"]').inputValue(), 'kartli-travel');
    assert.deepEqual(errors, []);
});

test('Invalid saved fields cannot change the calculator markup or hide valid scenarios', async (t) => {
    const browser = await chromium.launch();
    t.after(() => browser.close());
    const page = await browser.newPage({ baseURL });
    page.setDefaultTimeout(8000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/*', (route) => new URL(route.request().url()).origin === new URL(baseURL).origin
        ? route.continue() : route.abort());
    await page.goto('/tools');
    await page.evaluate(() => {
        const broken = '1" data-corrupt="yes';
        localStorage.setItem('platimetr-v2', JSON.stringify({
            purchaseCount: broken, balances: true, pins: [null], amount: '15.50', catalogV2: { search: 5 },
        }));
        const entry = {
            title: 'Пробный расчёт', savedAt: '2026-12-01T10:00:00Z', page: 'subscriptions',
            startDate: 'invalid', years: 100000, unexpected: 'ignore',
            basket: [null, { id: 's1', name: 'Suno', amount: '10', count: broken, period: 'monthly' }],
        };
        localStorage.setItem('payment-scenarios', JSON.stringify([
            null, { ...entry, page: 'unknown' }, { ...entry, savedAt: 'invalid' }, entry,
        ]));
    });
    await page.goto('/tools#topup');
    await page.reload();
    assert.equal(await page.locator('[name="purchaseCount"]').inputValue(), '1');
    assert.equal(await page.locator('[name="amount"]').inputValue(), '15.50');
    assert.equal(await page.locator('[data-corrupt]').count(), 0);
    await page.locator('[data-action="saved"]').first().click();
    await page.locator('[data-action="restore"]').click();
    assert.equal(await page.locator('[data-basket][name="count"]').inputValue(), '1');
    assert.equal(await page.locator('[data-basket][name="name"]').inputValue(), 'Suno');
    assert.equal(await page.locator('[data-corrupt]').count(), 0);
    const state = await page.evaluate(() => JSON.parse(localStorage.getItem('platimetr-v2')));
    assert.equal(state.years, 1);
    assert.equal(Object.hasOwn(state, 'unexpected'), false);
    assert.deepEqual(errors, []);
});
