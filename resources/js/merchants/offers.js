import { invoiceCents } from '../pricing/engine.js';

/** @param {{amount?:string}|null} plan @param {string} amount @param {string} currency */
export function matchesPlanAmount(plan, amount, currency) {
    return Boolean(plan?.amount && currency === 'USD' && invoiceCents(amount) === invoiceCents(plan.amount));
}

/**
 * @typedef {{id:number, name:string, period:string, months?:number}} Plan
 * @typedef {{sbp:number, card?:number, crypto?:number|null, receipt?:boolean, checkout?:boolean}} Quote
 * @typedef {{category:string, service?:string, planId?:number|null, plan?:string|null, months?:number|null,
 *   access?:string, available?:boolean, stock?:number|null, priceKop:number|null, quote:Quote|null, source?:string}} Listing
 * @typedef {{items:Listing[], name:string, date:string, source:string, renewals?:Record<string, import('../pricing/renewals.js').Renewal[]>,
 *   receipt?:{paidKop:number,priceKop:number}, fees?:{sbp:number,card:number,crypto:number}}} Merchant
 */
/** @type {Record<string, Merchant>} */
export const MERCHANTS = JSON.parse(globalThis.document?.getElementById('main')?.dataset.merchants ?? '{}');
const snapshot = MERCHANTS.boloto;
export const BOLOTO = snapshot?.items ?? [];
export const bolotoRenewals = snapshot?.renewals ?? {};
export const bolotoDate = snapshot?.date ?? '';
export const proOrder = snapshot?.receipt;
export const serviceFeeKop = proOrder ? proOrder.paidKop - proOrder.priceKop : 0;
export const serviceFeePercent = snapshot?.fees?.sbp;
export const cardFeePercent = snapshot?.fees?.card;
export const cryptoDiscountPercent = snapshot?.fees?.crypto;

/** @param {Listing[]} items @param {{filter:string, category?:string}} options */
export function filterOffers(items, { filter, category }) {
    return items.filter((offer) => (!category || category === offer.category)
        && (filter === 'all' || offer.access === filter));
}

/** @param {string} slug @param {Plan|null} plan */
export function storeListing(slug, plan, items = BOLOTO) {
    if (!plan) return null;
    const monthly = plan.months == null ? ['месяц', 'календарный месяц'].includes(plan.period) : plan.months === 1;
    if (!monthly) return null;
    const matches = items.filter((offer) => (offer.service ?? offer.category.toLowerCase()) === slug
        && ('planId' in offer ? offer.planId != null && offer.planId === plan.id : offer.plan === plan.name)
        && (offer.months ?? 1) === 1
        && (!offer.access || ['own', 'unknown'].includes(offer.access))
        && offer.available !== false && (offer.stock == null || offer.stock > 0)
        && offer.priceKop > 0 && offer.quote?.sbp > 0);
    return matches.find((offer) => offer.access === 'own') ?? matches[0] ?? null;
}

/** @param {string} slug @param {Plan|null} plan */
export function merchantOffers(slug, plan, merchants = MERCHANTS) {
    const offers = [];
    for (const [shop, catalog] of Object.entries(merchants)) {
        const listing = storeListing(slug, plan, catalog.items);
        if (!listing) continue;
        offers.push({
            id: 'shop-' + shop,
            shop,
            name: shop === 'boloto' ? 'Болото · Boloto Store' : catalog.name,
            mark: catalog.name[0],
            date: catalog.date,
            source: listing.source ?? catalog.source,
            kind: 'shop',
            first: listing.quote.sbp,
            listing,
            next: null,
        });
    }
    return offers;
}
