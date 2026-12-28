import assert from 'node:assert/strict';
import { calculateTopup, billingInvoice, invoiceCents, localDate, simulateHorizon } from '../../resources/js/pricing/engine.js';
import { travelQuote } from '../../resources/js/pricing/travel.js';
import { paymentTitle } from '../../resources/js/scenarios.js';
import regions from '../../resources/js/pricing/tax-regions.json' with { type: 'json' };
import { cardLabels, planCount } from '../../resources/js/cards/labels.js';
import { cardOffers, cardsByVerification, cardUrl, nextPayment } from '../../resources/js/cards/providers.js';
import { planPeriods, renewalOptions } from '../../resources/js/pricing/renewals.js';
import { filterOffers, matchesPlanAmount, merchantOffers, storeListing } from '../../resources/js/merchants/offers.js';
import { sourceLink } from '../../resources/js/pages/affiliate-links.js';
import { TAX_REGIONS, taxPathSegment } from '../../resources/js/pricing/taxes.js';

TAX_REGIONS.push(...regions);
const scenarios = new Map();
const noFees = { purchaseFeeUsd: 0, topupPercent: 0, transferPercent: 0, monthlyUsd: 0, issueUsd: 0, issueRub: 0 };
const kartli = {
    ...noFees, country: 'Сингапур', rate: 95.75, minFundingRub: 1500, directToCard: true,
    purchaseFeeUsd: 0.25, conversionFeeUsd: 0.5, conversionBps: 110,
};
const examples = {
    altyn: { ...noFees, taxExemptions: { suno: 'Suno через Алтын — без налога' }, rate: 85.91, country: 'Сингапур', issueRub: 2990 },
    'kartli-basic': {
        ...kartli, issueRub: 990, monthlyUsd: 1, inactiveMonthlyUsd: 2, freeIssueCalendarMonth: true, monthlyLimitUsd: 10000,
    },
    'kartli-travel': { ...kartli, freeActiveFirstYear: true, afterFirstYearMonthlyUsd: 1 },
    'kartli-premium': { ...noFees, rate: 95.75, country: 'Сингапур', directToCard: true },
    zarub: {
        ...noFees, estimatedTaxRegion: 'SG', rate: 101.94, issueUsd: 19, purchaseFeeUsd: 0.35, topupPercent: 7, minBankFeeRub: 1,
        transferPercent: 1.5, minTransferUsd: 10, minTransferBasis: 'net', minFundingRub: null, fieldStepKop: 100, bankFeeStepKop: 100,
    },
};
const byId = (id) => examples[id];
for (const [id, card] of Object.entries(examples)) card.id = id;

const region = (code) => TAX_REGIONS.find((item) => item.code === code);
const quote = (units, nominal = 1) => ({ rub_ten_thousandths: units, nominal, effective_on: '19.12.2026' });
const rates = { USD: quote(834458), SGD: quote(641496), EUR: quote(893788), SEK: quote(788485, 10) };

scenarios.set('Pipl applies the first deposit only at issue and keeps its effective rate free of duplicate charges', () => {
    const card = { ...noFees, rate: 97.6, issueRub: 1012, firstDepositUsd: 25, topupFromPercent: 3.5, purchaseFeeUsd: 0.30 };
    const first = calculateTopup(card, { amount: 10, newCard: true });
    assert.equal(first.minimumTransferAppliedCents, 2500);
    assert.equal(first.cashTotalKop, 345200);
    const fee = first.steps.find((step) => step.label === 'Комиссия пополнения');
    assert.equal(fee.value, 'Включена в курс');
    assert.match(fee.detail, /3,5%/);
    const renewal = calculateTopup(card, { amount: 10, newCard: false });
    assert.equal(renewal.minimumTransferAppliedCents, 0);
    assert.equal(renewal.cashTotalKop, 100528);
});

scenarios.set('Verification filters individual cards and never treats missing information as no verification', () => {
    const cards = [
        { service: 'zarub', id: 'zarub', verificationRequired: false },
        { service: 'zarub', id: 'zarub-apple-pay', verificationRequired: false },
        { service: 'zarub', id: 'zarub-physical', verificationRequired: true },
        { service: 'other', id: 'unknown', verificationRequired: null },
    ];
    assert.deepEqual(cardsByVerification('without', cards), cards.slice(0, 2));
    assert.deepEqual(cardsByVerification('with', cards), [cards[2]]);
    assert.deepEqual(cardsByVerification('all', cards), cards);
    assert.equal(cardUrl(cards[2], 'with'), '/cards/zarub?verification=with#zarub-physical');
    assert.equal(cardUrl(cards[0], 'all'), '/cards/zarub');
});

scenarios.set('Card comparison switches the primary total while keeping the actual issue price', () => {
    const cards = ['altyn', 'kartli-basic', 'zarub'].map((id) => ({
        ...byId(id), service: id, provider: id, plan: 'USD', compareSubscriptions: true,
    }));
    const options = { amount: '20', taxMode: 'estimate', rates };
    const included = cardOffers('claude', options, undefined, cards);
    const excluded = cardOffers('claude', options, true, cards);
    assert.ok(included.every((o) => o.calc === o.withIssue && o.first === o.calc.cashTotalKop));
    assert.ok(excluded.every((o) => o.calc === o.withoutIssue && o.first === o.calc.cashTotalKop));
    for (const offers of [included, excluded]) {
        assert.deepEqual(offers.map((o) => o.withIssue.issuePriceKop), [299000, 99000, 193686]);
    }
    const [altyn, basic, zarub] = included;
    assert.equal(excluded[0].first, 187284);
    assert.equal(altyn.first, 187284 + 299000);
    assert.equal(basic.calc.maintenanceCents, 0);
    assert.equal(excluded[1].calc.maintenanceCents, 100);
    assert.equal(basic.first - excluded[1].first, 99000 - 9575);
    assert.equal(excluded[2].first, 245400);
    assert.equal(zarub.calc.issueUsdCents, 1900);
    assert.equal(zarub.first, 452700);
    assert.equal(zarub.calc.invoiceCents, excluded[2].calc.invoiceCents);
    const [, small] = cardOffers('suno', { ...options, amount: '5' }, false, cards);
    assert.equal(small.first, 249000);
    assert.equal(small.withoutIssue.cashTotalKop, 150000);
    assert.ok(small.calc.cardRemainderCents > 0);
    const unpriced = [{ ...cards[0], issueRub: null }];
    assert.deepEqual(cardOffers('suno', options, false, unpriced), []);
    const [unknown] = cardOffers('suno', options, true, unpriced);
    assert.equal(unknown.first, 171820);
    assert.equal(unknown.withIssue.status, 'unavailable');
    assert.equal(unknown.withIssue.issuePriceKop, null);
});

scenarios.set('A $100 plan uses the card region and never substitutes the historical Claude invoice', () => {
    const result = calculateTopup(byId('altyn'), { amount: '100', taxMode: 'estimate', rates });
    assert.equal(result.invoiceCents, 10900);
    assert.deepEqual(result.conversion, { currency: 'SGD', kind: 'estimate', base: 13008, gross: 14179 });
    assert.equal(result.estimatedTax.cents, 900);
    assert.equal(result.conversionFeeCents, 0);
    assert.match(result.steps[1].value, /141,79 SGD/);
    assert.match(result.steps[1].detail, /1 USD .* SGD .*19\.12\.2026/);
    const receipt = calculateTopup(byId('altyn'), {
        amount: '149.99', taxMode: 'included', currency: 'SGD', taxPercent: 9,
        rates: { USD: quote(1000000), SGD: quote(773100) },
    });
    assert.equal(receipt.invoiceCents, 11596);
    assert.equal(receipt.estimatedTax, null);
    assert.equal(receipt.conversion.kind, 'invoice');
    assert.equal(receipt.steps[0].value, '149,99 SGD');
    assert.equal(receipt.steps[1].value, '≈ $115,96');
});

scenarios.set('Local invoice to USD uses matching dated rates, honours the nominal and never reapplies tax', () => {
    const invoice = { amount: '149,99', taxMode: 'included', currency: 'SGD', rates };
    assert.equal(billingInvoice(invoice).total, 11531);
    assert.equal(billingInvoice({ ...invoice, amount: 100, currency: 'SEK' }).total, 945);
    assert.throws(() => billingInvoice({ ...invoice, rates: { USD: rates.USD } }), /курсов/);
    assert.throws(() => billingInvoice({ ...invoice, rates: { ...rates, SGD: { ...rates.SGD, effective_on: '18.12.2026' } } }), /дату/);
    assert.throws(() => billingInvoice({ ...invoice, rates: { ...rates, SGD: quote(0) } }), /Курс/);
    assert.equal(billingInvoice({ ...invoice, amount: '100', currency: 'USD' }).total, 10000);
});

scenarios.set('Regional price is taxed in merchant currency before USD conversion and card fees', () => {
    const options = { amount: 10, taxMode: 'add', region: region('DE'), rates, regionalPrices: { EUR: 900 } };
    const plan = billingInvoice(options);
    assert.equal(plan.billed, 'EUR');
    assert.equal(plan.gross, 1071);
    assert.equal(plan.total, 1147);
    assert.equal(plan.conversion.kind, 'catalog');
    const kartli = calculateTopup(byId('kartli-basic'), { ...options, newCard: true });
    assert.equal(kartli.purchaseFeeCents, 25);
    assert.equal(kartli.conversionFeeCents, 63);
    assert.equal(kartli.cardNeededCents, 1235);
    assert.equal(calculateTopup(byId('kartli-premium'), options).conversionFeeCents, 0);
    const invoice = calculateTopup(byId('kartli-travel'), {
        amount: 10.71, taxMode: 'included', currency: 'EUR', rates, newCard: true,
    });
    assert.equal(invoice.cardNeededCents, kartli.cardNeededCents);
    const estimate = calculateTopup(byId('kartli-basic'), { ...options, regionalPrices: null });
    assert.equal(estimate.invoiceCents, 1190);
    assert.equal(estimate.conversionFeeCents, 0);
    assert.equal(estimate.conversion.kind, 'estimate');
    assert.equal(billingInvoice({ ...options, rates: {} }).total, 1190);
    assert.equal(billingInvoice({ ...options, rates: {} }).conversion, null);
    assert.equal(billingInvoice({ ...options, region: region('US-OR') }).total, 1000);
    const unknown = { ...noFees, rate: 100, directToCard: true };
    assert.equal(calculateTopup(unknown, { ...options, taxMode: 'estimate' }).conversion, null);
});

scenarios.set('No implicit tax, no tax on a gross invoice, explicit 0%, decimal rates and fixed amounts', () => {
    assert.equal(invoiceCents('21.80', 'included', 9), 2180);
    assert.throws(() => invoiceCents('20', 'add'));
    assert.throws(() => invoiceCents('20', 'add', ''));
    assert.throws(() => invoiceCents('20', 'add', 101));
    assert.throws(() => invoiceCents('20', 'fixed', -1));
    assert.equal(invoiceCents('20', 'add', 0), 2000);
    assert.equal(invoiceCents('20', 'add', 9), 2180);
    assert.equal(invoiceCents('20', 'add', '8,875'), 2178);
    assert.equal(invoiceCents('20', 'fixed', '1,80'), 2180);
    assert.equal(new Set(TAX_REGIONS.map((region) => region.code)).size, 30);
    assert.equal(TAX_REGIONS.find((region) => region.code === 'FI').rate, 25.5);
    assert.equal(
        TAX_REGIONS.some((region) => region.code === 'US'),
        false,
    );
});

scenarios.set('Suno paid with Altyn matches the USD receipt without additional tax', () => {
    const options = { productSlug: 'suno', amount: '10', taxMode: 'estimate', rates, rateOverride: '85.7940' };
    const payment = calculateTopup(byId('altyn'), options);
    assert.equal(payment.invoiceCents, 1000);
    assert.equal(payment.estimatedTax.cents, 0);
    assert.match(payment.steps[0].detail, /без налога/i);
    assert.equal(payment.conversion, null);
    assert.equal(payment.cashTotalKop, 85794);

    const annual = calculateTopup(byId('altyn'), { ...options, amount: '96', newCard: true });
    assert.equal(annual.invoiceCents, 9600);
    assert.equal(annual.issueSeparateRubKop, 299000);
    assert.equal(calculateTopup(byId('kartli-basic'), options).invoiceCents, 1090);
    assert.equal(calculateTopup(byId('altyn'), { ...options, productSlug: 'claude' }).invoiceCents, 1090);
});

scenarios.set('Explicit tax and invoice amounts take priority over the Suno and Altyn estimate', () => {
    const options = { productSlug: 'suno', amount: '10', rates };
    for (const [input, total] of [
        [{ taxMode: 'add', region: region('SG') }, 1090],
        [{ taxMode: 'add', taxPercent: '5' }, 1050],
        [{ taxMode: 'fixed', taxPercent: '1.89' }, 1189],
        [{ taxMode: 'included', amount: '10.90' }, 1090],
    ]) {
        const payment = calculateTopup(byId('altyn'), { ...options, ...input });
        assert.equal(payment.invoiceCents, total);
        assert.equal(payment.estimatedTax, null);
    }
});

scenarios.set('Estimated tax applies to the subscription before card fees, issuance and renewal', () => {
    const options = { amount: '100.00', taxMode: 'estimate', rateOverride: '86.78' };
    const first = calculateTopup(byId('altyn'), { ...options, newCard: true });
    assert.equal(first.estimatedTax.region.code, 'SG');
    assert.equal(first.estimatedTax.cents, 900);
    assert.equal(first.invoiceCents, 10900);
    assert.equal(first.cashTotalKop, 1244902);
    assert.equal(calculateTopup(byId('altyn'), options).cashTotalKop, 945902);

    const kartli = calculateTopup(byId('kartli-basic'), options);
    assert.equal(kartli.invoiceCents, 10900);
    assert.equal(kartli.cardNeededCents, 11025);
    assert.equal(calculateTopup(byId('kartli-basic'), { ...options, amount: 9500 }).status, 'unavailable');
});

scenarios.set('Zarub estimates Singapore GST for Claude unless the invoice or rate is supplied', () => {
    const card = byId('zarub');
    const options = { productSlug: 'claude', amount: 20, taxMode: 'estimate', rates };
    const estimate = calculateTopup(card, options);
    assert.equal(estimate.estimatedTax.region.code, 'SG');
    assert.equal(estimate.estimatedTax.cents, 180);
    assert.equal(estimate.invoiceCents, 2180);
    assert.equal(estimate.conversion.currency, 'SGD');
    assert.equal(estimate.cardNeededCents, 2215);
    const receipt = calculateTopup(card, { ...options, amount: 21.80, taxMode: 'included' });
    assert.equal(receipt.invoiceCents, 2180);
    assert.equal(receipt.estimatedTax, null);
    assert.equal(calculateTopup(card, { ...options, taxMode: 'add', taxPercent: 0 }).invoiceCents, 2000);
    assert.equal(calculateTopup(card, { ...options, taxMode: 'add', region: region('DE') }).invoiceCents, 2380);
});

scenarios.set('Each estimate uses its own region and distinguishes unknown rates from a confirmed zero', () => {
    const options = { amount: '10.05', taxMode: 'estimate' };
    const card = { ...noFees, rate: 100, directToCard: true };
    const missing = calculateTopup(card, options);
    assert.equal(missing.invoiceCents, 1005);
    assert.deepEqual(missing.estimatedTax, { region: null, cents: null });
    assert.match(missing.steps[0].detail, /до налога/);
    assert.equal(calculateTopup({ ...card, country: 'США' }, options).estimatedTax.cents, null);
    assert.equal(calculateTopup({ ...card, country: 'US-OR' }, options).estimatedTax.cents, 0);
    assert.equal(calculateTopup({ ...card, country: 'Германия' }, options).invoiceCents, 1196);
    assert.equal(calculateTopup({ ...card, country: 'Сингапур' }, options).invoiceCents, 1095);
});

scenarios.set('An invoice, fixed tax and an explicit rate override the card country', () => {
    for (const [taxMode, taxPercent, total] of [['included', '', 10000], ['add', 0, 10000], ['add', 19, 11900], ['fixed', '1.89', 10189]]) {
        const quote = calculateTopup(byId('altyn'), { amount: '100', taxMode, taxPercent });
        assert.equal(quote.invoiceCents, total);
        assert.equal(quote.estimatedTax, null);
    }
});

scenarios.set('Tax links identify a region separately from a user-entered percentage', () => {
    assert.equal(new Set(TAX_REGIONS.map((region) => region.slug)).size, TAX_REGIONS.length);
    for (const { code, slug } of TAX_REGIONS) {
        assert.match(slug, /^[a-z]+(?:-[a-z]+)*$/);
        assert.equal(taxPathSegment(code), slug);
    }
    assert.equal(taxPathSegment('SG'), 'singapore');
    assert.equal(taxPathSegment('US-OR'), 'us-or');
    assert.equal(taxPathSegment('US'), 'usa');
    assert.equal(taxPathSegment('US', '8,875'), 'tax-8.875');
    assert.equal(taxPathSegment('custom', '0'), 'tax-0');
    assert.equal(taxPathSegment('custom', '009.0000'), 'tax-9');
    assert.equal(taxPathSegment('custom', '100'), 'tax-100');
    for (const value of ['', '9.', '-1', '101', '1e1', '7,12345', '9%']) {
        assert.equal(taxPathSegment('custom', value), '');
    }
    for (const mode of ['fixed', 'included', 'estimate']) {
        assert.equal(taxPathSegment(mode, '9'), '');
    }
});

scenarios.set('Boloto keeps the price, payment totals and link from the same server offer', () => {
    const plan = { name: 'Pro 200', period: 'месяц' };
    const offer = {
        category: 'ChatGPT', title: 'ChatGPT Pro 200/X20', plan: plan.name,
        path: '/shops/boloto/chatgpt-pro', stock: 4, own: true, priceKop: 1570000,
        quote: { sbp: 1664200, card: 1679900, crypto: 1522900, receipt: true },
    };
    assert.equal(storeListing('chatgpt', plan, [offer]), offer);
    assert.equal(storeListing('chatgpt', plan, [{ ...offer, quote: null }]), null);
    assert.equal(storeListing('chatgpt', plan, [{ ...offer, priceKop: null }]), null);
    assert.equal(storeListing('chatgpt', plan, [{ ...offer, stock: 0 }]), null);
});

const monthlyPro = {
    service: 'gemini', plan: 'Pro', access: 'own', months: 1, stock: 1,
    priceKop: 199000, quote: { sbp: 210940, card: 212930, crypto: 193030 },
};
const quarterlyPro = {
    ...monthlyPro, months: 3, priceKop: 500000, quote: { sbp: 530000, card: 535000, crypto: 485000 },
};

scenarios.set('Gemini Pro periods come from the same official plan even when both merchant packages sell out', () => {
    const month = { id: 33, planId: 20, months: 1, path: '/find/gemini/pro' };
    const year = { id: 39, planId: 20, months: 12, path: '/find/gemini/pro-1y' };
    const plans = [year, { ...month, planId: 21 }, month];
    const soldOut = [
        { ...monthlyPro, stock: 0, quote: null },
        { ...quarterlyPro, priceKop: 39900, stock: 0, quote: null },
    ];
    for (const plan of [month, year]) {
        assert.deepEqual(planPeriods(plans, plan), [month, year]);
        assert.deepEqual(renewalOptions(soldOut, plan.months), []);
    }
    assert.deepEqual(planPeriods([month], month), [month]);
    assert.deepEqual(planPeriods(plans, null), []);
});

scenarios.set('ChatGPT renewals cover exactly one month even when a longer package is supplied', () => {
    const pro = { ...monthlyPro, service: 'chatgpt', plan: 'Pro 200', quote: { sbp: 1664200, card: 1679900, crypto: 1522900 } };
    const packages = [pro, { ...pro, months: 3 }];
    for (const [method, price] of Object.entries(pro.quote)) {
        const options = renewalOptions(packages, 1, method);
        assert.equal(options.length, 1);
        assert.equal(options[0].total, price);
        assert.equal(options[0].covered, 1);
        assert.equal(options[0].payments, 1);
    }
    for (const months of [2, 3, 6, 9, 12, 18]) assert.deepEqual(renewalOptions(packages, months), []);
    assert.equal(renewalOptions([monthlyPro], 12)[0].payments, 12);
});

scenarios.set('Renewal estimates multiply the charged price before rounding the monthly equivalent', () => {
    const offers = [monthlyPro, quarterlyPro];
    for (const months of [3, 9, 12, 18, 27]) {
        const [quarterly, monthly] = renewalOptions(offers, months);
        assert.equal(quarterly.payments, months / 3);
        assert.equal(quarterly.total, (months / 3) * 530000);
        assert.equal(quarterly.perMonth, 176667);
        assert.equal(monthly.total, months * 210940);
        assert.equal(monthly.perMonth, 210940);
    }
    assert.equal(renewalOptions(offers, 12, 'card')[0].total, 2140000);
    assert.equal(renewalOptions(offers, 12, 'crypto')[0].total, 1940000);
    assert.equal(storeListing('gemini', { name: 'Pro', period: 'месяц' }, [quarterlyPro, monthlyPro]), monthlyPro);
});

scenarios.set('Arbitrary renewal lengths combine whole payments or show the full prepaid term', () => {
    const [option] = renewalOptions([quarterlyPro, monthlyPro], 10);
    assert.deepEqual(option.parts, [{ item: quarterlyPro, count: 3 }, { item: monthlyPro, count: 1 }]);
    assert.equal(option.covered, 10);
    assert.equal(option.total, 1800940);
    assert.equal(option.perMonth, 180094);
    const longer = renewalOptions([quarterlyPro, { ...monthlyPro, access: 'account' }], 10)
        .find(({ item }) => item === quarterlyPro);
    assert.equal(longer.covered, 12);
    assert.equal(longer.total, 2120000);
    assert.equal(renewalOptions([quarterlyPro], 1)[0].total, 530000);
    assert.equal(renewalOptions([quarterlyPro, monthlyPro], 1)[0].item, monthlyPro);
    for (const invalid of [-1, 0, 1.5, NaN, Infinity, Number.MAX_SAFE_INTEGER + 1]) {
        assert.deepEqual(renewalOptions([quarterlyPro], invalid), []);
    }
});

scenarios.set('Renewals skip sold-out packages and those without a price for the selected method', () => {
    for (const missing of [{ stock: 0 }, { quote: null }, { quote: { card: 535000 } }]) {
        const unavailable = { ...quarterlyPro, ...missing };
        assert.deepEqual(renewalOptions([unavailable], 12), []);
        const options = renewalOptions([unavailable, monthlyPro], 12);
        assert.equal(options.length, 1);
        assert.equal(options[0].payments, 12);
        assert.equal(options[0].total, 2531280);
    }
    const options = renewalOptions([quarterlyPro, { ...monthlyPro, stock: 0 }], 10);
    assert.equal(options.length, 1);
    assert.deepEqual(options[0].parts, [{ item: quarterlyPro, count: 4 }]);
});

scenarios.set('Linked offers follow the plan ID even when a display name changes', () => {
    const plan = { id: 34, name: 'Google AI Pro', period: 'месяц' };
    const offer = { ...monthlyPro, planId: 34 };
    assert.equal(storeListing('gemini', plan, [offer]), offer);
    assert.equal(storeListing('gemini', { ...plan, id: 36, name: 'Pro' }, [offer]), null);
    assert.equal(storeListing('gemini', { ...plan, name: 'Pro' }, [{ ...offer, planId: null }]), null);
    assert.equal(storeListing('claude', plan, [offer]), null);
});

scenarios.set('Any shop can list an available monthly offer without colliding with a card or an unverified listing', () => {
    const plan = { id: 35, name: 'Standard', period: 'месяц' };
    const item = {
        service: 'kling', planId: 35, access: 'own', priceKop: 123000,
        quote: { sbp: 123000 }, path: '/shops/altyn/kling-standard',
    };
    const stores = {
        altyn: { name: 'Sample Store', source: 'https://store.example', items: [{ ...item, access: 'unknown' }, item] },
        other: { name: 'Other', items: [{ ...item, access: 'account-subscription' }] },
        empty: { name: 'Sold out', items: [{ ...item, available: false }] },
    };

    const offers = merchantOffers('kling', plan, stores);
    assert.equal(offers.length, 1);
    assert.equal(offers[0].id, 'shop-altyn');
    assert.equal(offers[0].first, 123000);
    assert.equal(offers[0].listing, item);
    assert.equal(offers[0].source, stores.altyn.source);
    assert.deepEqual(merchantOffers('kling', { ...plan, period: 'год' }, stores), []);
    assert.deepEqual(merchantOffers('gemini', plan, stores), []);
});

scenarios.set('Boloto Suno Pro with unconfirmed activation is ranked by its full SBP price', () => {
    const plan = { id: 73, name: 'Pro', period: 'месяц' };
    const item = {
        service: 'suno', planId: plan.id, plan: 'Pro', title: 'Suno Pro', access: 'unknown', months: null,
        stock: 9, priceKop: 125000, quote: { sbp: 132500, sbpFee: 7500 }, path: '/shops/boloto/suno-pro',
    };
    const compare = (items) => merchantOffers('suno', plan, { boloto: { name: 'Болото', items } });
    const offers = compare([item]);
    assert.equal(offers.length, 1);
    assert.equal(offers[0].first, 132500);
    assert.equal(offers[0].listing, item);
    for (const change of [{ stock: 0 }, { planId: 74 }, { months: 3 }, { quote: null }, { quote: { sbp: 0 } }]) {
        assert.deepEqual(compare([{ ...item, ...change }]), []);
    }
});

scenarios.set('Shop filters distinguish account bundles, accounts with KYC and standalone verification', () => {
    const offers = [
        { category: 'Claude', access: 'kyc' },
        { category: 'Claude', access: 'account', kycIncluded: true },
        { category: 'Claude', access: 'account-subscription', kycIncluded: true },
        { category: 'ChatGPT', access: 'own' },
    ];
    assert.deepEqual(filterOffers(offers, { filter: 'kyc' }), [offers[0]]);
    assert.deepEqual(filterOffers(offers, { filter: 'account' }), [offers[1]]);
    assert.deepEqual(filterOffers(offers, { filter: 'account-subscription' }), [offers[2]]);
    assert.deepEqual(filterOffers(offers, { filter: 'all', category: 'Claude' }), offers.slice(0, 3));
    assert.deepEqual(filterOffers(offers, { filter: 'own', category: 'Claude' }), []);
});

scenarios.set('Lachuga uses the estimated SBP total once, even without a numeric stock count', () => {
    const plan = { name: 'Max', period: 'месяц' };
    const offer = {
        category: 'Claude', plan: 'Max', access: 'own', available: true, priceKop: 1596000,
        quote: { sbp: 1674712, sbpFee: 78712, card: 1674712, crypto: 1516200 }, path: '/shops/lachuga/claude-max-5x',
    };
    assert.equal(storeListing('claude', plan, [offer]), offer);
    const [option] = merchantOffers('claude', plan, { lachuga: { name: 'Лачуга', items: [offer] } });
    assert.equal(option.first, 1674712);
    for (const access of ['kyc', 'account', 'account-subscription', 'invite', 'other']) {
        assert.equal(storeListing('claude', plan, [{ ...offer, access }]), null);
    }
    assert.equal(storeListing('claude', plan, [{ ...offer, available: false }]), null);
    assert.equal(storeListing('claude', { ...plan, period: 'год' }, [offer]), null);
});

scenarios.set('Boloto matches only the exact available monthly subscription, never a similar account or trial', () => {
    const plan = { name: 'Plus', period: 'месяц' };
    const offers = [
        { category: 'ChatGPT', title: 'ChatGPT Plus FW', stock: 61, priceKop: 109900 },
        { category: 'ChatGPT', title: 'ChatGPT Plus', plan: 'Plus', stock: 1, priceKop: 195000, quote: { sbp: 206700, card: 208650 } },
        { category: 'Claude', title: 'Claude Pro', stock: 0, priceKop: null },
        { category: 'Claude', title: 'Готовый аккаунт', stock: 8, priceKop: 39000 },
    ];
    const plus = storeListing('chatgpt', plan, offers);
    assert.equal(plus.title, 'ChatGPT Plus');
    assert.equal(plus.quote.sbp, 206700);
    assert.equal(plus.quote.card, 208650);
    assert.equal(storeListing('chatgpt', { ...plan, period: 'год' }, offers), null);
    assert.equal(storeListing('suno', plan, offers), null);
    assert.equal(storeListing('claude', { name: 'Pro', period: 'месяц' }, offers), null);
});

scenarios.set('The current issue fee applies only to new cards and renewal uses its own price', () => {
    const card = { ...byId('altyn'), lifeMonths: 12, renewalRub: 500 };
    const options = { months: 13, subscriptions: [{ amount: 10 }], newCard: true };
    const horizon = simulateHorizon(card, options);
    assert.equal(horizon.months[0].result.issueSeparateRubKop, 299000);
    assert.equal(horizon.months[1].result.issueSeparateRubKop, 0);
    assert.equal(horizon.months[12].result.issueSeparateRubKop, 50000);
    assert.equal(simulateHorizon(card, { ...options, newCard: false }).months[0].result.issueSeparateRubKop, 0);
});

scenarios.set('Verified Altyn conditions update card costs without changing the historical exchange rate', () => {
    const card = { ...byId('altyn'), issueRub: 3200.5, purchasePercent: 1.5, topupPercent: 1, paymentLimitUsd: 50000 };
    const updatedCountry = { ...card, country: 'Германия' };
    assert.equal(calculateTopup(updatedCountry, { amount: '100', taxMode: 'estimate' }).invoiceCents, 11900);
    assert.equal(card.issueRub, 3200.5);
    assert.equal(card.country, 'Сингапур');
    const quote = calculateTopup(card, { amount: 100, rateOverride: 100, newCard: true });
    assert.equal(quote.issueSeparateRubKop, 320050);
    assert.equal(quote.purchaseFeeCents, 150);
    assert.equal(quote.bankFeeKop, 10150);
    assert.equal(quote.cashTotalKop, 1345200);
    assert.equal(calculateTopup(card, { amount: 50000 }).status, 'estimate');
    assert.equal(calculateTopup(card, { amount: 50000.01 }).status, 'unavailable');
    const updated = { ...card, paymentLimitUsd: 16000 };
    assert.equal(calculateTopup(updated, { amount: 16000 }).status, 'estimate');
    assert.equal(calculateTopup(updated, { amount: 16000.01 }).status, 'unavailable');
    assert.equal(calculateTopup({ ...card, maintenanceRub: 100 }, { amount: 20 }).status, 'unavailable');
});

scenarios.set('Altyn subscription restrictions come only from verified rules and do not change paid prices', () => {
    const original = byId('altyn');
    const updated = { ...original, freeTrial: false, zeroAuthorization: false };
    const options = { amount: 25, newCard: true };
    assert.equal(calculateTopup(original, options).cashTotalKop, calculateTopup(updated, options).cashTotalKop);
});

scenarios.set('Only Altyn uses the estimated CBR rate unless an exact wallet rate is entered', () => {
    const card = { ...byId('altyn'), rate: 86.37, rateIsEstimated: true };
    const estimated = calculateTopup(card, { amount: 200 });
    assert.equal(estimated.cashTotalKop, 1727400);
    assert.equal(estimated.rateTitle, 'Примерный курс');
    const manual = calculateTopup(card, { amount: 200, rateOverride: '86.56' });
    assert.equal(manual.cashTotalKop, 1731200);
    assert.equal(manual.rateTitle, 'Ваш курс');
    assert.equal(byId('altyn').rate, 85.91);
});

scenarios.set('Kartli applies separate fees and the minimum deposit carries a balance', () => {
    const basic = byId('kartli-basic');
    const first = calculateTopup(basic, { amount: 10, newCard: true });
    assert.equal(first.cashTotalKop, 249000);
    assert.equal(first.maintenanceCents, 0);
    assert.equal(first.purchaseFeeCents, 25);
    assert.equal(first.minApplied, true);
    assert.equal(first.walletRemainderCents, 0);
    assert.equal(first.cardRemainderCents, 541);
    assert.equal(calculateTopup(basic, { amount: 20 }).maintenanceCents, 100);
    assert.equal(calculateTopup(basic, { amount: 0, purchaseCount: 0 }).maintenanceCents, 200);
    assert.equal(
        calculateTopup(byId('kartli-travel'), { amount: 20, cardAgeMonths: 12 }).maintenanceCents,
        100,
    );
    assert.equal(calculateTopup(byId('kartli-premium'), { amount: 20 }).purchaseFeeCents, 0);
    assert.equal(calculateTopup(basic, { amount: 10001 }).status, 'unavailable');
});

scenarios.set('Zarub applies SBP on top, deducts the transfer fee and charges the purchase once', () => {
    const card = { ...byId('zarub'), rate: 101.50 };
    const topup = calculateTopup(card, { amount: '19.05' });
    assert.equal(topup.fieldRubKop, 200000);
    assert.equal(topup.bankFeeKop, 14000);
    assert.equal(topup.cashTotalKop, 214000);
    assert.equal(topup.walletDepositCents, 1970);

    const transfer = calculateTopup(card, { amount: '98.15' });
    assert.equal(transfer.transferGrossCents, 10000);
    assert.equal(transfer.transferFeeCents, 150);
    assert.equal(transfer.cardCreditCents, 9850);

    const purchase = calculateTopup(card, { amount: '21.80', taxMode: 'included' });
    assert.equal(purchase.purchaseFeeCents, 35);
    assert.equal(purchase.cardNeededCents, 2215);
    assert.equal(purchase.issueUsdCents, 0);

    const minimum = calculateTopup({ ...card, minTransferBasis: 'gross-assumed', minTransferUsd: 15 }, { amount: 5 });
    assert.ok(minimum.notes.some((note) => note.includes('$15,00')));
});

scenarios.set('Zarub applies the net minimum to each required card deposit', () => {
    const card = byId('zarub');
    for (const newCard of [true, false]) {
        const quote = calculateTopup(card, { amount: 5, newCard });
        assert.equal(quote.minimumTransferAppliedCents, 1000);
        assert.equal(quote.transferGrossCents, 1016);
        assert.equal(quote.transferFeeCents, 16);
        assert.equal(quote.cardCreditCents, 1000);
        assert.equal(quote.cardRemainderCents, 465);
        assert.equal(quote.walletDepositNeededCents, newCard ? 2916 : 1016);
    }
    assert.equal(calculateTopup(card, { amount: 0, newCard: true }).cardCreditCents, 1000);
    const partiallyCovered = calculateTopup(card, { amount: 5, walletBalance: 10 });
    assert.equal(partiallyCovered.bankTotalKop, 1900);
    const covered = calculateTopup(card, { amount: 5, cardBalance: 5.35 });
    assert.equal(covered.transferGrossCents, 0);
    assert.equal(covered.cashTotalKop, 0);
    assert.equal(covered.minApplied, false);
    const above = calculateTopup(card, { amount: 10 });
    assert.equal(above.minApplied, false);
    assert.equal(above.cardCreditCents, 1035);
    assert.equal(above.transferGrossCents, 1051);
    const changed = calculateTopup({ ...card, minTransferUsd: 15 }, { amount: 5, walletBalance: 20 });
    assert.equal(changed.cardCreditCents, 1500);
    assert.equal(changed.cashTotalKop, 0);
});

scenarios.set('Zarub gross-up, bank fee, issue and maintenance are independent', () => {
    const quote = calculateTopup(byId('zarub'), { amount: 20, taxMode: 'add', taxPercent: 9 });
    assert.equal(quote.invoiceCents, 2180);
    assert.equal(quote.transferGrossCents, 2249);
    assert.equal(quote.transferFeeCents, 34);
    assert.equal(quote.bankFeeKop, 16100);
    assert.equal(quote.cashTotalKop, 245400);
    assert.equal(calculateTopup(byId('zarub'), { amount: 20, newCard: true }).issueUsdCents, 1900);
    assert.equal(calculateTopup(byId('altyn'), { amount: 200, newCard: true }).cashTotalKop, 2017200);
});

scenarios.set('Payment caps apply to every charge even when the average fits', () => {
    const card = { ...byId('altyn'), paymentLimitUsd: 100 };
    const quote = (amount) => calculateTopup(card, { amount, purchaseCount: 2 });
    assert.equal(quote(200).status, 'estimate');
    assert.equal(quote(200.01).status, 'unavailable');
    assert.equal(quote(250).status, 'unavailable');
    assert.equal(calculateTopup(card, { amount: 0, purchaseCount: 0 }).status, 'estimate');
    const horizon = simulateHorizon(card, { months: 1, subscriptions: [{ amount: 99 }, { amount: 101 }] });
    assert.equal(horizon.status, 'unavailable');
    assert.match(horizon.failureReason, /лимит на одну оплату/);
});

scenarios.set('Unknown charges and unlimited periods are distinct from explicit zeroes', () => {
    const missing = cardLabels({ issueRub: null, issueUsd: null, monthlyUsd: null, purchaseFeeUsd: null, rate: null });
    for (const value of Object.values(missing)) assert.equal(value, 'Нет данных');
    const free = cardLabels({ ...noFees, unlimitedPeriods: ['day'], paymentLimitUsd: 100 });
    assert.equal(free.issue, 'Без платы за выпуск');
    assert.equal(free.monthly, 'Бесплатно');
    assert.equal(free.purchase, 'Без комиссии');
    assert.equal(free.operation, '$100');
    assert.equal(free.day, 'Без ограничений');
    assert.equal(free.month, 'Нет данных');
    assert.equal(cardLabels({ ...noFees, directToCard: true }).transfer, 'Отдельный перевод не нужен');
    assert.equal(cardLabels({ ...noFees, issueRub: null }).issue, 'Нет данных');
    assert.deepEqual([1, 3, 11, 21].map(planCount), ['1 тариф', '3 тарифа', '11 тарифов', '21 тариф']);
});

scenarios.set('Source links use partner invitations or preserve the tariff path and query', () => {
    const partners = {
        kartli: 'https://app.kartli.io/r/demo',
        suno: 'https://suno.com/invite/@demo',
        zarub: 'https://zarub.io/?ref=demo',
        pipl: 'https://pipl.io/?refid=demo',
        altyn: 'https://altyn.one?altyn=demo',
    };
    for (const [source, expected] of [
        ['https://kartli.io/tarify/', partners.kartli],
        ['https://suno.com/pricing', partners.suno],
        ['https://zarub.io/tariffs?ref=old#calculator', 'https://zarub.io/tariffs?ref=demo#calculator'],
        ['https://pipl.io/modules/mastercard/action.php?id=120', 'https://pipl.io/modules/mastercard/action.php?id=120&amp;refid=demo'],
        ['https://altyn.in/card/?altyn=demo', 'https://altyn.in/card/?altyn=demo'],
    ]) {
        const link = sourceLink(source, 'Условия', '', partners);
        assert.ok(link.includes(`href="${expected}"`), link);
        assert.match(link, /\bsponsored\b/);
    }
});

scenarios.set('Non-partner sources stay direct and cannot inherit a referral code', () => {
    for (const url of ['https://www.cbr.ru/', 'https://learn.chatgpt.com/docs/pricing', 'https://zarub.io.example/tariffs']) {
        const link = sourceLink(url, 'Источник', '', { zarub: 'https://zarub.io/?ref=demo' });
        assert.ok(link.includes(`href="${url}"`));
        assert.doesNotMatch(link, /sponsored|ref=demo/);
    }
    assert.equal(sourceLink('javascript:void(0)', 'Источник'), '');
});

scenarios.set('Kartli compares limits against the actual ruble deposit after balances', () => {
    const card = { ...noFees, rate: 100, fundingWarningRub: 10000, dailyFundingRub: 100000, monthlyFundingRub: 600000 };
    assert.equal(calculateTopup(card, { amount: 100 }).requiresPhone, false);
    assert.equal(calculateTopup(card, { amount: 1000 }).requiresPhone, true);
    assert.equal(calculateTopup(card, { amount: 1000.01 }).status, 'unavailable');
    assert.match(calculateTopup(card, { amount: 6000.01 }).failureReason, /месячный/);
    assert.equal(calculateTopup(card, { amount: 6000.01, cardBalance: 5000.01 }).fieldRubKop, 10000000);
});

scenarios.set('Kartli Travel includes second year maintenance at annual renewal', () => {
    const card = { ...byId('kartli-travel'), rate: 95.01 };
    const first = calculateTopup(card, { amount: 96, newCard: true });
    assert.equal(nextPayment(card, { amount: 96 }, first, 1).cashTotalKop, 914472);
    assert.equal(nextPayment(card, { amount: 96 }, first, 12).cashTotalKop, 923973);
});

scenarios.set('Annual comparisons include inactive months and carry the final balance into renewal', () => {
    const basic = { ...byId('kartli-basic'), rate: 100, lifeMonths: 36, compareSubscriptions: true, service: 'kartli' };
    const travel = { ...basic, issueRub: 2990, inactiveMonthlyUsd: 1, freeActiveFirstYear: true, afterFirstYearMonthlyUsd: 1 };
    const options = { amount: '96' };
    const [a, b] = cardOffers('suno', options, false, [basic, travel], 12);
    assert.equal(a.first, 1361500);
    assert.equal(a.calc.cashTotalKop, 1061500);
    assert.equal(a.calc.annual.maintenanceCents, 2200);
    assert.equal(a.calc.annual.cardRemainderCents, 800);
    assert.equal(nextPayment(basic, options, a.calc, 12).cashTotalKop, 892500);
    assert.equal(b.first, 1411500);
    assert.equal(b.calc.annual.cardRemainderCents, 400);
    assert.equal(nextPayment(travel, options, b.calc, 12).cashTotalKop, 932500);
    assert.equal(a.withoutIssue.annual.totalCashKop, 1272500);
    assert.deepEqual(cardOffers('suno', options, false, [{ ...basic, lifeMonths: 6 }], 12), []);
});

scenarios.set('Annual projections preserve local conversion fees and the tax exemption of a selected service', () => {
    const card = { ...byId('kartli-basic'), compareSubscriptions: true, service: 'kartli' };
    const invoice = { amount: '96', currency: 'EUR', rates };
    const [offer] = cardOffers('suno', invoice, false, [card], 12);
    const first = calculateTopup(card, { ...invoice, newCard: true });
    assert.equal(offer.calc.invoiceCents, first.invoiceCents);
    assert.equal(offer.calc.conversionFeeCents, first.conversionFeeCents);
    assert.ok(offer.calc.conversionFeeCents > 0);
    const altyn = { ...byId('altyn'), compareSubscriptions: true, service: 'altyn' };
    const [exempt] = cardOffers('suno', { amount: 96, taxMode: 'estimate', rates }, false, [altyn], 12);
    assert.equal(exempt.calc.invoiceCents, 9600);
    assert.equal(exempt.calc.estimatedTax.cents, 0);
});

scenarios.set('Trip payments respect monthly limits and carry minimum deposits into inactive months', () => {
    const card = { ...noFees, directToCard: true, rate: 100, monthlyLimitUsd: 100, purchaseFeeUsd: 0.25, issueRub: 30 };
    const trip = { months: 3, purchases: 7, budget: 299.99 };
    assert.equal(travelQuote(card, trip).cashTotalKop, 3020400);
    assert.equal(travelQuote(card, { ...trip, budget: 300.01 }).cashTotalKop, null);
    const minimum = { ...card, minFundingRub: 1500, inactiveMonthlyUsd: 2 };
    assert.equal(travelQuote(minimum, { ...trip, budget: 10, purchases: 1 }).cashTotalKop, 153000);
    assert.equal(travelQuote(minimum, { ...trip, budget: 11, purchases: 1 }).cashTotalKop, 303000);
});

scenarios.set('Merchant prices apply only to the same catalogue amount and currency', () => {
    const plan = { amount: '10.00' };
    assert.equal(matchesPlanAmount(plan, '10,0', 'USD'), true);
    assert.equal(matchesPlanAmount(plan, '100', 'USD'), false);
    assert.equal(matchesPlanAmount(plan, '10', 'EUR'), false);
    assert.equal(matchesPlanAmount(null, '10', 'USD'), false);
});

scenarios.set('The default horizon starts on the local calendar day', () => {
    assert.equal(localDate(new Date(2027, 0, 2, 0, 5)), '2027-01-02');
    assert.equal(simulateHorizon(byId('kartli-basic'), { months: 1, subscriptions: [{ amount: 10, count: 1 }] }).startDate, localDate());
});

scenarios.set('Saved invoices retain their own currency and tax estimates use dollars', () => {
    assert.equal(paymentTitle(2350, 'included', 'EUR'), 'Оплата 23,50 EUR');
    assert.equal(paymentTitle(2350, 'add', 'EUR'), 'Оплата 23,50 USD');
});

const name = process.argv[2];
if (name === '--list') {
    console.log(JSON.stringify([...scenarios.keys()]));
} else {
    if (!scenarios.has(name)) throw new Error(`Unknown payment scenario: ${name}`);
    await scenarios.get(name)();
}
