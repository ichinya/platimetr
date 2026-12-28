/**
 * @typedef {number|string} Amount
 * @typedef {{n: bigint, d: bigint}} Ratio
 */
/** @type {(a:bigint, b:bigint) => bigint} */
export const max = (a, b) => (a > b ? a : b);
/** @type {(a:bigint, b:bigint) => bigint} */
export const ceilDiv = (a, b) => {
    if (b <= 0n || a < 0n) throw new Error('Некорректная дробь');
    return (a + b - 1n) / b;
};
/** @type {(a:bigint, b:bigint) => bigint} */
export const halfUp = (a, b) => (a < 0n ? -halfUp(-a, b) : (2n * a + b) / (2n * b));
/** @type {(amount:bigint, step:bigint) => bigint} */
export const roundStep = (amount, step) => ceilDiv(amount, step) * step;
/** @param {bigint} n */
export const num = (n) => {
    const v = Number(n);
    if (!Number.isSafeInteger(v)) throw new Error('Сумма слишком велика для этого прототипа');
    return v;
};

/** @param {unknown} value */
export function decimal(value, name = 'Сумма') {
    const s = String(value ?? 0)
        .trim()
        .replace(/\s/g, '')
        .replace(',', '.');
    if (!/^\d+(?:\.\d{0,10})?$/.test(s)) throw new Error(`${name}: введите неотрицательное число`);
    const [whole, fractional = ''] = s.split('.');
    return { n: BigInt(whole + fractional), d: 10n ** BigInt(fractional.length) };
}
/** @param {Amount} value @param {string} [name] */
export function cents(value, name) {
    const v = decimal(value, name);
    return halfUp(v.n * 100n, v.d);
}
/** @param {Amount} value */
export function pct(value, name = 'Процент') {
    const v = decimal(value, name);
    return { n: v.n, d: v.d * 100n };
}
/** @param {bigint} usdCents @param {Ratio} rate */
export function priceKop(usdCents, rate, rounding = 'ceil') {
    const n = usdCents * rate.n;
    return rounding === 'half' ? halfUp(n, rate.d) : ceilDiv(n, rate.d);
}
/** @param {unknown} value */
export function integerCount(value, name = 'Число платежей', allowZero = true) {
    const n = Number(value);
    if (!Number.isInteger(n) || n < (allowZero ? 0 : 1) || n > 100000)
        throw new Error(`${name}: укажите целое число от ${allowZero ? 0 : 1} до 100 000`);
    return n;
}
/** @param {number} value */
export const fmt = (value, minimumFractionDigits = Number.isInteger(value) ? 0 : 2) =>
    value.toLocaleString('ru-RU', { minimumFractionDigits, maximumFractionDigits: 2 });

/** @param {number} minor */
export const moneyString = (minor, sign = '$', minimumFractionDigits = sign === '$' ? 2 : 0) => {
    const amount = fmt(minor / 100, minimumFractionDigits);
    return sign === '$' ? `$${amount}` : `${amount} ₽`;
};

/** @param {number|null} kop */
export const rub = (kop) => kop == null ? '—' : moneyString(kop, '₽', kop % 100 ? 2 : 0);
/** @param {number|null} cents */
export const usd = (cents) => cents == null ? '—' : moneyString(cents, '$', cents % 100 ? 2 : 0);
/** @param {number} value */
export const usdString = (value) => `${value / 100}`;
/** @param {string[]} arr */
export const dedupe = (arr) => [...new Set(arr.filter(Boolean))];

/** Distribute whole cents without inflating a budget (50000 / 3 = 16667,16667,16666). */
/** @param {number} total @param {number} count */
export function splitCents(total, count) {
    if (!Number.isSafeInteger(total) || total < 0) throw new Error('Бюджет должен быть целым числом центов');
    const n = integerCount(count, 'Число частей', false);
    const base = Math.floor(total / n),
        remainder = total % n;
    return Array.from({ length: n }, (_, i) => base + (i < remainder ? 1 : 0));
}
