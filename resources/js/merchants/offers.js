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

export function filterOffers(items, { filter, category }) {
    return items.filter((offer) => (!category || category === offer.category)
        && (filter === 'all' || offer.access === filter));
}

export function storeListing(slug, plan, items = BOLOTO) {
    if (!plan || !['месяц', 'календарный месяц'].includes(plan.period)) return null;
    return items.find((offer) => (offer.service ?? offer.category.toLowerCase()) === slug
        && ('planId' in offer ? offer.planId != null && offer.planId === plan.id : offer.plan === plan.name)
        && (offer.months ?? 1) === 1
        && (!offer.access || ['own', 'unknown'].includes(offer.access))
        && offer.available !== false && (offer.stock == null || offer.stock > 0)
        && offer.priceKop > 0 && offer.quote) ?? null;
}

export function merchantOffers(slug, plan, merchants = MERCHANTS) {
    const offers = [];
    for (const [shop, catalog] of Object.entries(merchants)) {
        const listing = storeListing(slug, plan, catalog.items.filter((item) => item.access === 'own'));
        if (!(listing?.quote.sbp > 0)) continue;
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
