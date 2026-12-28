import { calculateTopup, localDate, simulateHorizon } from '../pricing/engine.js';

/**
 * @typedef {object} CardPlan
 * @property {string} id
 * @property {string} provider
 * @property {string} service
 * @property {string|null} [verificationLabel]
 * @property {boolean|null} [verificationRequired]
 * @property {string} plan
 * @property {string|null} country
 * @property {string|null} billingCountry
 * @property {string} [estimatedTaxRegion]
 * @property {string} [taxEstimateNote]
 * @property {Record<string, string>} [taxExemptions]
 * @property {boolean} compareSubscriptions
 * @property {boolean} [availableForCalculator]
 * @property {string[]} notes
 * @property {number|null} rate
 * @property {boolean} [rateIsEstimated]
 * @property {string[]} fundingMethods
 * @property {number|null} issueRub
 * @property {number|null} issueUsd
 * @property {number|null} monthlyUsd
 * @property {number} [maintenanceRub]
 * @property {number|null} inactiveMonthlyUsd
 * @property {number|null} afterFirstYearMonthlyUsd
 * @property {number|null} purchaseFeeUsd
 * @property {number|null} purchasePercent
 * @property {boolean} [purchaseFrom]
 * @property {number|null} topupPercent
 * @property {number} [topupFromPercent]
 * @property {number|null} transferPercent
 * @property {number|null} minFundingRub
 * @property {number|null} minBankFeeRub
 * @property {number} [firstDepositUsd]
 * @property {number|null} minTransferUsd
 * @property {string|null} minTransferBasis
 * @property {number|null} conversionFeeUsd
 * @property {number|null} conversionBps
 * @property {number|null} paymentLimitUsd
 * @property {number|null} dailyLimitUsd
 * @property {number} [fundingWarningRub]
 * @property {number|null} [dailyFundingRub]
 * @property {number|null} [monthlyFundingRub]
 * @property {string} [fundingWarning]
 * @property {number|null} monthlyLimitUsd
 * @property {string[]} unlimitedPeriods
 * @property {boolean} [directToCard]
 * @property {boolean} [freeIssueCalendarMonth]
 * @property {boolean} [freeActiveFirstYear]
 * @property {number|null} lifeMonths
 * @property {number|null} renewalRub
 * @property {number|null} renewalUsd
 * @property {number} fieldStepKop
 * @property {number} bankFeeStepKop
 */

const data = globalThis.document?.getElementById('main')?.dataset;

/** @param {CardPlan} provider */
export function cardUrl(provider, verification = 'all') {
    const anchor = provider.service === provider.id ? '' : '#' + provider.id;
    const query = verification === 'with' || verification === 'without' ? '?verification=' + verification : '';
    return (data?.cardsUrl ?? '/cards') + '/' + provider.service + query + anchor;
}

/** @type {import('../pricing/engine.js').Rates} */
export const exchangeRates = JSON.parse(data?.exchangeRates ?? '{}');
/** @param {string} selected */
export function invoiceCurrencies(selected) {
    return ['USD', ...Object.keys(exchangeRates).filter((code) => code !== 'USD')]
        .map((code) => `<option value="${code}" ${code === selected ? 'selected' : ''}>${code}</option>`).join('');
}
/** @type {CardPlan[]} */
const plans = JSON.parse(data?.cardPlans ?? '[]');
export const PROVIDERS = plans.filter((card) => card.availableForCalculator !== false);

/** @param {string} filter @param {CardPlan[]} cards */
export function cardsByVerification(filter, cards = PROVIDERS) {
    if (filter !== 'with' && filter !== 'without') return cards;
    return cards.filter((card) => card.verificationRequired === (filter === 'with'));
}

/** @param {string} selected */
export function verificationOptions(selected) {
    return [['all', 'Все карты'], ['without', 'Без верификации'], ['with', 'С верификацией']]
        .map(([value, title]) => `<option value="${value}"${value === selected ? ' selected' : ''}>${title}</option>`)
        .join('');
}

/** @param {string} value */
export function updateVerificationQuery(value) {
    const url = new URL(location.href);
    if (value === 'with' || value === 'without') url.searchParams.set('verification', value);
    else url.searchParams.delete('verification');
    history.replaceState(null, '', url);
}

/** @param {CardPlan} card @param {import('../pricing/engine.js').PaymentOptions} options */
function annualQuote(card, options) {
    const year = simulateHorizon(card, {
        ...options,
        startDate: localDate().slice(0, 7) + '-01',
        months: 12,
        subscriptions: [{ ...options, period: 'yearly' }],
    });
    if (year.status !== 'estimate' || year.coverageMonths !== 12) return null;
    return {
        ...year.months[0].result,
        annual: {
            totalCashKop: year.totalCashKop,
            cardRemainderCents: year.cardRemainderCents,
            walletRemainderCents: year.walletRemainderCents,
            maintenanceCents: year.months.reduce((sum, month) => sum + month.maintenanceCents, 0),
        },
    };
}

/**
 * @param {CardPlan} card
 * @param {import('../pricing/engine.js').PaymentOptions} options
 * @param {{walletRemainderCents:number,cardRemainderCents:number,newCard?:boolean,annual?:NonNullable<ReturnType<typeof annualQuote>>['annual']}} previous
 */
export function nextPayment(card, options, previous, months = 1) {
    const balances = months === 12
        ? previous.annual ?? annualQuote(card, { ...options, newCard: previous.newCard })?.annual
        : previous;
    if (!balances || (card.lifeMonths != null && card.lifeMonths <= months)) return { cashTotalKop: null };
    return calculateTopup(card, {
        ...options,
        newCard: false,
        cardAgeMonths: months,
        walletBalance: balances.walletRemainderCents / 100,
        cardBalance: balances.cardRemainderCents / 100,
    });
}

/**
 * @param {string} productSlug
 * @param {import('../pricing/engine.js').PaymentOptions} options
 */
export function cardOffers(productSlug, options, excludeIssue = false, providers = PROVIDERS, months = 1) {
    const offers = [];
    const payment = { ...options, productSlug, purchaseCount: 1, method: 'sbp', includeMaintenance: true };
    for (const provider of providers) {
        if (!provider.compareSubscriptions) continue;
        /** @param {boolean} newCard */
        const quote = (newCard) => {
            const scenario = { ...payment, newCard };
            if (months !== 12) return { ...calculateTopup(provider, scenario), annual: null };
            return annualQuote(provider, scenario) ?? { status: 'unavailable', issuePriceKop: null };
        };
        const withoutIssue = quote(false);
        const withIssue = quote(true);
        const calc = excludeIssue ? withoutIssue : withIssue;
        if (calc.status === 'unavailable') continue;
        offers.push({
            id: provider.id,
            provider,
            name: provider.provider + ' · ' + provider.plan,
            mark: provider.service[0].toUpperCase(),
            kind: 'card',
            first: calc.annual?.totalCashKop ?? calc.cashTotalKop,
            calc,
            withoutIssue,
            withIssue,
        });
    }
    return offers;
}
