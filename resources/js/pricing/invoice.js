import { cents, halfUp, moneyString, num, pct } from './money.js';
import { taxExemptionForCard, taxRegionForCard } from './taxes.js';

/**
 * @typedef {import('./engine.js').Amount} Amount
 * @typedef {import('./engine.js').CardPlan} CardPlan
 * @typedef {import('./engine.js').ExchangeRate} ExchangeRate
 * @typedef {import('./engine.js').Rates} Rates
 * @typedef {import('./engine.js').Invoice} Invoice
 * @typedef {import('./engine.js').PaymentOptions} PaymentOptions
 */
/** Return the merchant invoice in cents for the specified tax rule. */
/** @param {Amount} amount @param {string} [taxMode] @param {Amount} [taxPercent] */
export function invoiceCents(amount, taxMode = 'included', taxPercent) {
    const base = cents(amount, 'Сумма счёта');
    if (taxMode === 'included') return num(base);
    if (!['add', 'fixed'].includes(taxMode)) throw new Error('Выберите режим расчёта налога.');
    const input = String(taxPercent ?? '').trim();
    if (taxMode === 'fixed') {
        if (!/^\d+(?:[.,]\d{1,2})?$/.test(input))
            throw new Error('Введите сумму налога в USD с точностью до цента.');
        return num(base + cents(input, 'Налог'));
    }
    if (!/^\d+(?:[.,]\d{1,4})?$/.test(input))
        throw new Error('Укажите ставку налога или выберите итог из счёта.');
    const tax = pct(input, 'Налог');
    if (tax.n > tax.d) throw new Error('Ставка налога должна быть от 0 до 100%.');
    return num(base + halfUp(base * tax.n, tax.d));
}

/** @param {number} amount @param {ExchangeRate} from @param {ExchangeRate} to */
function convertCents(amount, from, to) {
    if (!from || !to || from.effective_on !== to.effective_on)
        throw new Error('Нет курсов на одну дату. Укажите итог в USD.');
    const numerator = BigInt(from.rub_ten_thousandths) * BigInt(to.nominal);
    const denominator = BigInt(to.rub_ten_thousandths) * BigInt(from.nominal);
    if (numerator <= 0n || denominator <= 0n) throw new Error('Курс должен быть больше нуля.');
    return num(halfUp(BigInt(amount) * numerator, denominator));
}

/** @param {number} cents @param {string} currency */
export function localMoney(cents, currency) {
    return `${(cents / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2 })} ${currency}`;
}

/** Amounts entered as a final invoice take precedence over catalogue prices and tax rules. */
/** @param {Invoice} options */
export function billingInvoice({
    amount = 0, taxMode = 'included', taxPercent, region = null,
    currency = 'USD', rates = {}, regionalPrices = null,
}) {
    const estimate = taxMode === 'estimate';
    const mode = estimate ? (region ? 'add' : 'included') : taxMode;
    const rate = region?.rate ?? taxPercent;
    const local = mode === 'add' ? region?.currency ?? 'USD' : 'USD';
    const hasRate = local !== 'USD' && rates[local] && rates.USD;
    const price = hasRate ? regionalPrices?.[local] : null;
    const billed = mode === 'included' && !estimate ? currency : price ? local : 'USD';
    const base = price ?? invoiceCents(amount);
    const gross = invoiceCents(base / 100, mode, rate);
    const total = billed === 'USD' ? gross : convertCents(gross, rates[billed], rates.USD);
    if (gross > 0 && total === 0) throw new Error('После пересчёта сумма меньше одного цента.');

    // For a USD-only price the local equivalent is indicative. Do not round-trip it or charge an FX fee.
    let conversion = null;
    if (billed !== 'USD') {
        conversion = { currency: billed, base, gross, kind: price ? 'catalog' : 'invoice' };
    } else if (hasRate) {
        conversion = {
            currency: local, kind: 'estimate',
            base: convertCents(base, rates.USD, rates[local]),
            gross: convertCents(gross, rates.USD, rates[local]),
        };
    }

    const tax = billed === 'USD' ? gross - base : total - convertCents(base, rates[billed], rates.USD);
    const estimatedTax = estimate ? { region, cents: region ? tax : null } : null;
    let detail = 'Итог счёта, налог уже учтён';
    if (estimate && !region) detail = 'Ставка неизвестна. Сумма до налога.';
    else if (mode === 'fixed') detail = 'Включая налог ' + moneyString(tax);
    else if (mode === 'add') {
        const label = region ? region.name + ' · ' : '';
        const taxAmount = price ? localMoney(gross - base, billed) : moneyString(tax);
        detail = `${label}налог ${String(rate).replace('.', ',')}% ≈ ${taxAmount}`;
    }
    return { total, base, gross, billed, conversion, estimatedTax, detail };
}

/** @param {CardPlan} card @param {PaymentOptions} options */
export function cardInvoice(card, options) {
    if (options.taxMode !== 'estimate') return billingInvoice(options);

    const exemption = taxExemptionForCard(card, options.productSlug);
    if (exemption) {
        return { ...billingInvoice({ amount: options.amount }), estimatedTax: exemption, detail: exemption.label };
    }
    return billingInvoice({ ...options, region: taxRegionForCard(card) });
}

/** @param {ReturnType<typeof billingInvoice>} bill @param {Rates} rates */
export function invoiceSteps(bill, rates) {
    const { conversion, total, detail } = bill;
    const usd = moneyString(total);
    if (!conversion) return [{ label: 'Счёт сервиса', value: usd, detail }];

    const { currency, gross, kind } = conversion;
    const local = localMoney(gross, currency);
    const equivalent = kind === 'estimate';
    const [from, to] = equivalent ? ['USD', currency] : [currency, 'USD'];
    const rate = convertCents(1000000, rates[from], rates[to]) / 1000000;
    return [
        { label: 'Счёт сервиса', value: equivalent ? usd : local, detail },
        {
            label: equivalent ? 'Местный эквивалент' : 'Пересчёт в USD',
            value: '≈ ' + (equivalent ? local : usd),
            detail: `1 ${from} ≈ ${rate.toLocaleString('ru-RU', { maximumFractionDigits: 6 })} ${to} · ЦБ РФ на ${rates.USD.effective_on}`,
        },
    ];
}
