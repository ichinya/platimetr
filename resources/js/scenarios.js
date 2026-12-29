import { localMoney } from './pricing/engine.js';

export const scenarioKey = 'platimetr-v2';
export const savedKey = 'payment-scenarios';
const record = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const paymentMethods = ['sbp', 'usdt', 'bank'];
const verification = ['all', 'with', 'without'];

export function paymentCount(value, fallback = 1) {
    return Number.isInteger(value) && value >= 1 && value <= 1000 ? value : fallback;
}

function decimal(value) {
    if (typeof value !== 'string' && typeof value !== 'number') return '';
    const text = String(value).replace(',', '.');
    return /^\d{1,10}(?:\.\d{1,6})?$/.test(text) ? text : '';
}

function subscriptions(rows) {
    const ids = new Set();
    const items = [];
    for (const row of rows) {
        if (!record(row) || typeof row.name !== 'string' || typeof row.id !== 'string' ||
            !/^[a-zA-Z0-9_-]{1,64}$/.test(row.id) || ids.has(row.id)) continue;
        ids.add(row.id);
        items.push({
            id: row.id, name: row.name, amount: decimal(row.amount),
            period: row.period === 'yearly' ? 'yearly' : 'monthly', count: paymentCount(row.count),
        });
    }
    return items;
}

// Only fields declared by the calculator may enter its state.
export function restoreFields(input, defaults) {
    const result = structuredClone(defaults);
    if (!record(input)) return result;
    for (const [key, fallback] of Object.entries(defaults)) {
        const value = input[key];
        if (typeof fallback === 'boolean' && typeof value === 'boolean') result[key] = value;
        if (typeof fallback === 'string' && typeof value === 'string') result[key] = value;
        if (typeof fallback === 'number' && Number.isFinite(value) && value >= 0 && value <= 1000000)
            result[key] = value;
    }
    return result;
}

export function restoreCalculator(input, defaults, cardIds, pages) {
    const data = record(input) ? input : {};
    const state = restoreFields(data, defaults);
    const choices = {
        page: pages, method: paymentMethods, quickMethod: paymentMethods, verification,
        sort: ['cash', 'economic'], taxMode: ['included', 'add'], years: [1, 3, 5], topN: [5, 10],
        balanceCard: cardIds, selectedHorizon: cardIds,
    };
    for (const [key, options] of Object.entries(choices)) {
        if (!options.includes(state[key])) state[key] = defaults[key];
    }
    for (const field of ['amount', 'taxPercent', 'rateOverride']) {
        if (Object.hasOwn(data, field)) state[field] = decimal(data[field]);
    }
    if (!/^[A-Z]{3}$/.test(state.currency)) state.currency = defaults.currency;
    if (typeof data.productSlug === 'string' && /^[a-z0-9-]+$/.test(data.productSlug)) state.productSlug = data.productSlug;
    state.quickCount = paymentCount(state.quickCount, defaults.quickCount);
    state.purchaseCount = paymentCount(state.purchaseCount);
    if (state.quickAmount > 100000) state.quickAmount = defaults.quickAmount;
    if (!Number.isInteger(state.timelineIndex) || state.timelineIndex >= state.years * 12) state.timelineIndex = 0;
    const date = new Date(state.startDate + 'T00:00:00Z');
    if (!Number.isFinite(date.getTime()) || date.toISOString().slice(0, 10) !== state.startDate)
        state.startDate = defaults.startDate;
    if (Array.isArray(data.basket)) state.basket = subscriptions(data.basket);
    if (Array.isArray(data.pins)) state.pins = [...new Set(data.pins.filter((id) => cardIds.includes(id)))];
    if (record(data.balances)) {
        for (const id of cardIds) {
            const balance = data.balances[id];
            if (record(balance)) state.balances[id] = { card: decimal(balance.card), wallet: decimal(balance.wallet) };
        }
    }
    return state;
}

/** @param {number} cents @param {string} taxMode @param {string} currency */
export function paymentTitle(cents, taxMode, currency) {
    return 'Оплата ' + localMoney(cents, taxMode === 'included' ? currency : 'USD');
}

export function readScenarios() {
    try {
        const value = localStorage.getItem(scenarioKey) ?? localStorage.getItem('sravni-oplatu-v2');
        const data = JSON.parse(value || '{}');
        return record(data) ? data : {};
    } catch {
        return {};
    }
}

export function savedScenarios(pages) {
    try {
        const rows = JSON.parse(localStorage.getItem(savedKey) || '[]');
        if (!Array.isArray(rows)) return [];
        return rows.filter((row) => record(row) && pages.includes(row.page) && typeof row.title === 'string' &&
            typeof row.savedAt === 'string' && Number.isFinite(Date.parse(row.savedAt))).slice(0, 12);
    } catch {
        return [];
    }
}
