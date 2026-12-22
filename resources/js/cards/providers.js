import { calculateTopup } from '../pricing/engine.js';

/**
 * @typedef {object} CardPlan
 * @property {string} id
 * @property {string} provider
 * @property {string} service
 * @property {string} plan
 * @property {string|null} country
 * @property {string|null} billingCountry
 * @property {string} [estimatedTaxRegion]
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
export function cardUrl(provider) {
    const anchor = provider.service === provider.id ? '' : '#' + provider.id;
    return (data?.cardsUrl ?? '/cards') + '/' + provider.service + anchor;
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

/**
 * @param {string} productSlug
 * @param {import('../pricing/engine.js').PaymentOptions} options
 */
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
