const amount = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 });
const rate = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 4 });
const unknown = 'Нет данных';

/** @param {import('./providers.js').CardPlan} card */
export function cardLabels(card) {
    const { issueRub, issueUsd, maintenanceRub, monthlyUsd, purchaseFeeUsd, purchasePercent } = card;
    const issue = issueRub == null || issueUsd == null ? unknown
        : issueRub ? amount.format(issueRub) + ' ₽'
        : issueUsd ? '$' + amount.format(issueUsd) : 'Без платы за выпуск';
    const monthly = maintenanceRub ? amount.format(maintenanceRub) + ' ₽ / мес.'
        : card.freeActiveFirstYear ? 'Первый активный год бесплатно'
        : monthlyUsd == null ? unknown
        : monthlyUsd === 0 ? 'Бесплатно' : '$' + amount.format(monthlyUsd) + ' / мес.';
    const charges = [];
    if (purchaseFeeUsd) charges.push('$' + amount.format(purchaseFeeUsd));
    if (purchasePercent) charges.push(amount.format(purchasePercent) + '%');
    const purchase = purchaseFeeUsd == null && purchasePercent == null ? unknown
        : charges.length ? (card.purchaseFrom ? 'от ' : '') + charges.join(' + ') : 'Без комиссии';
    /** @param {string} period @param {number|null} value */
    const limit = (period, value) => value != null ? '$' + amount.format(value)
        : card.unlimitedPeriods?.includes(period) ? 'Без ограничений' : unknown;
    return {
        issue, monthly, purchase,
        operation: limit('operation', card.paymentLimitUsd),
        day: limit('day', card.dailyLimitUsd),
        month: limit('month', card.monthlyLimitUsd),
        rate: card.rate == null ? unknown : rate.format(card.rate) + ' ₽/$',
        transfer: card.directToCard ? 'Отдельный перевод не нужен' : card.minTransferUsd == null ? unknown
            : card.minTransferUsd === 0 ? 'Без минимума' : '$' + amount.format(card.minTransferUsd),
    };
}

/** @param {number} count */
export function planCount(count) {
    const form = new Intl.PluralRules('ru').select(count);
    return count + ' ' + (form === 'one' ? 'тариф' : form === 'few' ? 'тарифа' : 'тарифов');
}
