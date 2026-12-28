import { calculateTopup, invoiceCents, splitCents } from './engine.js';

/**
 * @param {import('../cards/providers.js').CardPlan} card
 * @param {{budget:number, purchases:number, months:number}} trip
 */
export function travelQuote(card, trip) {
    const months = Number(trip.months);
    const purchases = Math.round(trip.purchases);
    if (![1, 3, 6].includes(months) || !(purchases >= 1 && purchases <= 10000))
        return { cashTotalKop: null };
    if (card.lifeMonths != null && months > card.lifeMonths) return { cashTotalKop: null };
    let budget;
    try {
        budget = invoiceCents(trip.budget);
    } catch {
        return { cashTotalKop: null };
    }
    if (budget < purchases) return { cashTotalKop: null };
    const counts = splitCents(purchases, months);
    const amounts = splitCents(budget, Math.min(months, purchases));
    let cashTotalKop = 0, walletBalance = 0, cardBalance = 0, requiresPhone = false;
    for (const [month, purchaseCount] of counts.entries()) {
        const quote = calculateTopup(card, {
            amount: (amounts[month] ?? 0) / 100,
            purchaseCount,
            newCard: month === 0,
            cardAgeMonths: month,
            walletBalance,
            cardBalance,
        });
        if (quote.status === 'unavailable') return quote;
        cashTotalKop += quote.cashTotalKop;
        requiresPhone ||= quote.requiresPhone;
        cardBalance = quote.cardRemainderCents / 100;
        walletBalance = quote.walletRemainderCents / 100;
    }
    return { cashTotalKop, requiresPhone };
}
