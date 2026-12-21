import { calculateTopup } from '../pricing/engine.js';

function cardConditions(snapshot) {
    const { terms, checked_on } = snapshot;
    const fx = terms.third_currency;
    const number = (value) => value.toLocaleString('ru-RU');
    const percent = (bps) => number(bps / 100);
    const limits = (value) => value.per_day_usd === null
        ? `${number(value.per_payment_usd)} USD за операцию без суточного и месячного ограничения`
        : `${number(value.per_payment_usd)} USD за операцию, ${number(value.per_day_usd)} USD в сутки`;
    return {
        issueRub: terms.issue.kopecks / 100,
        maintenanceRub: terms.maintenance.kopecks / 100,
        purchasePercent: terms.purchase.bps / 100,
        topupPercent: terms.topup.bps / 100,
        paymentLimitUsd: terms.limits.per_payment_usd,
        dailyLimitUsd: terms.limits.per_day_usd,
        country: terms.card.country,
        walletSupport: terms.card.nfc ? true : null,
        sourceLabel: 'Алтын · карта и FAQ',
        referenceUrl: terms.comparison?.domains_agree ? 'https://altyn.one/faq/' : 'https://altyn.in/faq/',
        sourceUrl: terms.comparison?.domains_agree ? 'https://altyn.one/card/' : 'https://altyn.in/card/',
        dateLabel: `Условия на ${checked_on}`,
        notes: Object.freeze([
            `Выпуск ${number(terms.issue.kopecks / 100)} ₽, обслуживание ${number(terms.maintenance.kopecks / 100)} ₽. Пополнение ${percent(terms.topup.bps)}%, оплата ${percent(terms.purchase.bps)}%, вывод себе ${percent(terms.withdrawal.bps)}%.`,
            `По условиям карты — ${limits(terms.limits)}.`,
            ...(terms.article_limits?.verified && !terms.article_limits.agree
                ? [`В статье Алтына указаны другие лимиты — ${limits(terms.article_limits)}.`]
                : []),
            'Перед оплатой проверьте «Тарифы и лимиты» в приложении.',
            `Для третьей валюты указано ${percent(fx.min_bps)}–${percent(fx.max_bps)}%, в среднем по FAQ ${percent(fx.average_min_bps)}–${percent(fx.average_max_bps)}%. Для оплаты в USD эта надбавка не применяется.`,
        ]),
    };
}

export function withAltynTerms(card, snapshot, estimate = null, rules = null) {
    if (card.id !== 'altyn' || (!snapshot && !estimate && !rules)) return card;
    const subscriptions = rules?.terms.subscriptions;
    const restrictions = [];
    if (subscriptions?.free_trial === false) restrictions.push('Бесплатный пробный период недоступен.');
    if (subscriptions?.zero_authorization === false) restrictions.push('Проверка карты на 0 $ отклоняется.');
    const conditions = snapshot ? cardConditions(snapshot) : {
        dateLabel: 'Условия на 03.12.2026',
        notes: ['Выпуск и комиссии взяты из исторического примера от 03.12.2026.'],
    };
    const rate = estimate ? estimate.kopecks / 100 : card.rate;
    const rateLabel = estimate
        ? `примерный курс на ${estimate.effective_on}`
        : card.rate ? 'курс из исторического примера' : 'курс ещё не загружен';
    const rateNote = estimate
        ? 'Фактический курс оплаты смотрите в кошельке Алтына в разделе «Тарифы и лимиты».'
        : 'Уточните курс в кошельке перед оплатой.';
    return Object.freeze({
        ...card,
        ...conditions,
        rate,
        rateIsEstimated: Boolean(estimate),
        rateLabel,
        rateSourceUrl: estimate?.url,
        freeTrial: subscriptions?.free_trial ?? null,
        zeroAuthorization: subscriptions?.zero_authorization ?? null,
        subscriptionWarning: restrictions.join(' '),
        rulesUrl: rules ? 'https://altyn.one/service-rules.html' : null,
        dateLabel: `${conditions.dateLabel} · ${rateLabel}`,
        notes: Object.freeze([rateNote, ...restrictions, ...conditions.notes]),
    });
}

const data = globalThis.document?.getElementById('main')?.dataset;

export function cardUrl(provider) {
    const anchor = provider.service === provider.id ? '' : '#' + provider.id;
    return data.cardsUrl + '/' + provider.service + anchor;
}

const snapshot = JSON.parse(data?.altyn ?? 'null');
const estimate = JSON.parse(data?.altynRate ?? 'null');
export const exchangeRates = JSON.parse(data?.exchangeRates ?? '{}');
export function invoiceCurrencies(selected) {
    return ['USD', ...Object.keys(exchangeRates).filter((code) => code !== 'USD')]
        .map((code) => `<option value="${code}" ${code === selected ? 'selected' : ''}>${code}</option>`).join('');
}
const rules = JSON.parse(data?.altynRules ?? 'null');
const plans = JSON.parse(data?.cardPlans ?? '[]');
export const PROVIDERS = plans
    .filter((card) => card.id !== 'altyn' || snapshot)
    .map((card) => withAltynTerms(card, snapshot, estimate, rules));

export function cardOffers(productSlug, options, excludeIssue = false, providers = PROVIDERS) {
    const offers = [];
    const payment = { ...options, productSlug, purchaseCount: 1, method: 'sbp', includeMaintenance: true };
    for (const provider of providers) {
        if (!provider.compareSubscriptions) continue;
        const withoutIssue = calculateTopup(provider, { ...payment, newCard: false });
        const withIssue = calculateTopup(provider, { ...payment, newCard: true });
        const calc = excludeIssue ? withoutIssue : withIssue;
        if (calc.status === 'unavailable') continue;
        offers.push({
            id: provider.id,
            provider,
            name: provider.provider + ' · ' + provider.plan,
            mark: provider.service[0].toUpperCase(),
            kind: 'card',
            first: calc.cashTotalKop,
            calc,
            withoutIssue,
            withIssue,
        });
    }
    return offers;
}
