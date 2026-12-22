import { taxExemptionForCard, taxRegionForCard } from './taxes.js';

/**
 * @typedef {import('../cards/providers.js').CardPlan} CardPlan
 * @typedef {import('./taxes.js').TaxRegion} TaxRegion
 * @typedef {{effective_on: string, rub_ten_thousandths: number, nominal: number}} ExchangeRate
 * @typedef {Record<string, ExchangeRate>} Rates
 * @typedef {number|string} Amount
 * @typedef {{n: bigint, d: bigint}} Ratio
 * @typedef {{amount?:Amount, taxMode?:string, taxPercent?:Amount, currency?:string,
 *   region?:TaxRegion|null, rates?:Rates, regionalPrices?:Record<string,number>|null}} Invoice
 * @typedef {Invoice & {productSlug?:string, method?:string, rateOverride?:Amount|null,
 *   purchaseCount?:number, newCard?:boolean, cardAgeMonths?:number, includeMaintenance?:boolean,
 *   maintenanceOverrideCents?:number, cardBalance?:Amount, walletBalance?:Amount,
 *   minTransferOverride?:Amount|null}} PaymentOptions
 * @typedef {PaymentOptions & {startDate?:string, months?:number, lifeMonthsOverride?:Amount|null,
 *   renewalAssumption?:boolean, subscriptions?:Array<Invoice & {name?:string, count?:number, period?:string}>}} Horizon
 */
export const DATA_VERSION = 'scenario-2026-12-18-v3';

/** @type {(a:bigint, b:bigint) => bigint} */
const max = (a, b) => (a > b ? a : b);
/** @type {(a:bigint, b:bigint) => bigint} */
const ceilDiv = (a, b) => {
    if (b <= 0n || a < 0n) throw new Error('Некорректная дробь');
    return (a + b - 1n) / b;
};
/** @type {(a:bigint, b:bigint) => bigint} */
const halfUp = (a, b) => (a < 0n ? -halfUp(-a, b) : (2n * a + b) / (2n * b));
/** @type {(amount:bigint, step:bigint) => bigint} */
const roundStep = (amount, step) => ceilDiv(amount, step) * step;
/** @param {bigint} n */
const num = (n) => {
    const v = Number(n);
    if (!Number.isSafeInteger(v)) throw new Error('Сумма слишком велика для этого прототипа');
    return v;
};

/** @param {unknown} value */
function decimal(value, name = 'Сумма') {
    const s = String(value ?? 0)
        .trim()
        .replace(/\s/g, '')
        .replace(',', '.');
    if (!/^\d+(?:\.\d{0,10})?$/.test(s)) throw new Error(`${name}: введите неотрицательное число`);
    const [whole, fractional = ''] = s.split('.');
    return { n: BigInt(whole + fractional), d: 10n ** BigInt(fractional.length) };
}
/** @param {Amount} value @param {string} [name] */
function cents(value, name) {
    const v = decimal(value, name);
    return halfUp(v.n * 100n, v.d);
}
/** @param {Amount} value */
function pct(value, name = 'Процент') {
    const v = decimal(value, name);
    return { n: v.n, d: v.d * 100n };
}
/** @param {bigint} usdCents @param {Ratio} rate */
function priceKop(usdCents, rate, rounding = 'ceil') {
    const n = usdCents * rate.n;
    return rounding === 'half' ? halfUp(n, rate.d) : ceilDiv(n, rate.d);
}
/** @param {unknown} value */
function integerCount(value, name = 'Число платежей', allowZero = true) {
    const n = Number(value);
    if (!Number.isInteger(n) || n < (allowZero ? 0 : 1) || n > 100000)
        throw new Error(`${name}: укажите целое число от ${allowZero ? 0 : 1} до 100 000`);
    return n;
}
/** @param {number} v */
const moneyString = (v, sign = '$') =>
    sign === '$'
        ? `$${(v / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
        : `${(v / 100).toLocaleString('ru-RU', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} ₽`;
/** @param {number} value */
const usdString = (value) => `${value / 100}`;
/** @param {string[]} arr */
const dedupe = (arr) => [...new Set(arr.filter(Boolean))];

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
function cardInvoice(card, options) {
    if (options.taxMode !== 'estimate') return billingInvoice(options);

    const exemption = taxExemptionForCard(card, options.productSlug);
    if (exemption) {
        return { ...billingInvoice({ amount: options.amount }), estimatedTax: exemption, detail: exemption.label };
    }
    return billingInvoice({ ...options, region: taxRegionForCard(card) });
}

/** @param {ReturnType<typeof billingInvoice>} bill @param {Rates} rates */
function invoiceSteps(bill, rates) {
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

/** Distribute whole cents without inflating a budget (50000 / 3 = 16667,16667,16666). */
/** @param {number} total @param {number} count */
export function splitCents(total, count) {
    if (!Number.isSafeInteger(total) || total < 0) throw new Error('Бюджет должен быть целым числом центов');
    const n = integerCount(count, 'Число частей', false);
    const base = Math.floor(total / n),
        remainder = total % n;
    return Array.from({ length: n }, (_, i) => base + (i < remainder ? 1 : 0));
}

/** @param {CardPlan} card @param {PaymentOptions} [options] */
function maintenanceCents(
    card,
    {
        includeMaintenance = true,
        newCard = false,
        purchaseCount = 1,
        cardAgeMonths = 0,
        maintenanceOverrideCents,
    } = {},
) {
    if (maintenanceOverrideCents !== undefined && maintenanceOverrideCents !== null) {
        if (!Number.isSafeInteger(maintenanceOverrideCents) || maintenanceOverrideCents < 0)
            throw new Error('Некорректная плата обслуживания');
        return BigInt(maintenanceOverrideCents);
    }
    if (!includeMaintenance) return 0n;
    if (newCard && card.freeIssueCalendarMonth) return 0n;
    if (purchaseCount === 0 && card.inactiveMonthlyUsd != null) return cents(card.inactiveMonthlyUsd);
    if (card.freeActiveFirstYear) {
        if (cardAgeMonths < 12) return 0n;
        if (card.afterFirstYearMonthlyUsd == null) throw new Error('Неизвестна комиссия после первого года');
        return cents(card.afterFirstYearMonthlyUsd);
    }
    if (card.monthlyUsd === null || card.monthlyUsd === undefined)
        throw new Error('Неизвестна комиссия обслуживания');
    return cents(card.monthlyUsd);
}

/** @param {CardPlan} card @param {string} reason @param {string[]} [notes] */
function unavailable(card, reason, notes = []) {
    return {
        cardId: card?.id,
        status: /** @type {const} */ ('unavailable'),
        failureReason: reason,
        newCard: false,
        invoiceCents: null,
        purchaseFeeCents: null,
        maintenanceCents: null,
        cardNeededCents: null,
        shortfallCents: null,
        transferGrossCents: null,
        cardCreditCents: null,
        walletDepositCents: null,
        fieldRubKop: null,
        bankFeeKop: null,
        bankTotalKop: null,
        issueRubKop: null,
        issuePriceKop: null,
        cashTotalKop: null,
        cardRemainderCents: null,
        walletRemainderCents: null,
        economicCostKop: null,
        nominalRate: card?.rate ?? null,
        steps: [],
        notes: dedupe(notes),
        minApplied: false,
        minimumTransferAppliedCents: 0,
        dataVersion: DATA_VERSION,
    };
}

/**
 * One payment, or an aggregate budget with purchaseCount operations.
 * amount is the TOTAL invoice, not the amount of every purchase.
 * issuance in USD is paid from the provider wallet and already included in bankTotalKop.
 */
/** @param {CardPlan} card @param {PaymentOptions} [options] */
export function calculateTopup(card, options = {}) {
    const notes = [...(card?.notes ?? [])];
    try {
        if (!card) throw new Error('Тариф не найден');
        const method = options.method ?? 'sbp';
        if (!(card.fundingMethods ?? ['sbp']).includes(method)) {
            return unavailable(
                card,
                `Нет подтверждённой котировки для ${method === 'usdt' ? 'USDT' : method === 'bank' ? 'банковской карты' : method}`,
                notes,
            );
        }
        if ((card.maintenanceRub ?? 0) > 0)
            return unavailable(card, 'Проверьте период списания платы за обслуживание в рублях.', notes);
        if (card.purchaseFeeUsd === null || card.purchaseFeeUsd === undefined)
            throw new Error('Неизвестна комиссия покупки');
        if (card.transferPercent === null || card.transferPercent === undefined)
            throw new Error('Неизвестна комиссия перевода на карту');
        if (card.topupPercent === null || card.topupPercent === undefined)
            throw new Error('Неизвестна комиссия пополнения');
        const hasRateOverride = options.rateOverride !== null && options.rateOverride !== undefined && options.rateOverride !== '';
        const rateValue = hasRateOverride ? options.rateOverride : card.rate;
        const rateTitle = hasRateOverride ? 'Ваш курс' : card.rateIsEstimated ? 'Примерный курс' : 'Курс сценария';
        const rate = decimal(rateValue, 'Курс');
        if (rate.n === 0n) throw new Error('Курс должен быть больше нуля');
        if (hasRateOverride)
            notes.push('Применён курс пользователя; результат является его сценарием.');
        const bill = cardInvoice(card, options);
        const invoice = BigInt(bill.total);
        const purchaseCount = integerCount(options.purchaseCount ?? (invoice > 0n ? 1 : 0));
        if (invoice > 0n && purchaseCount === 0)
            throw new Error('Для ненулевого счёта нужна хотя бы одна покупка');
        if (card.monthlyLimitUsd != null && invoice > cents(card.monthlyLimitUsd)) {
            return unavailable(card, 'Превышен месячный лимит покупок.', notes);
        }
        const largestPayment = purchaseCount ? ceilDiv(invoice, BigInt(purchaseCount)) : 0n;
        if (card.paymentLimitUsd != null && largestPayment > cents(card.paymentLimitUsd)) {
            return unavailable(card, 'Превышен лимит на одну оплату.', notes);
        }
        if (card.dailyLimitUsd != null && invoice > cents(card.dailyLimitUsd)) {
            notes.push('Сумма превышает суточный лимит карты. Проверьте даты платежей.');
        }
        const purchaseRate = pct(card.purchasePercent ?? 0, 'Комиссия покупки');
        const fee = cents(card.purchaseFeeUsd) * BigInt(purchaseCount) + ceilDiv(invoice * purchaseRate.n, purchaseRate.d);
        const maintenance = maintenanceCents(card, { ...options, purchaseCount });
        if (bill.billed !== 'USD' && (card.conversionFeeUsd == null || card.conversionBps == null))
            notes.push('Комиссия за конвертацию неизвестна. В расчёт она не включена.');
        const conversionFee = bill.billed === 'USD' ? 0n
            : cents(card.conversionFeeUsd ?? 0) * BigInt(purchaseCount) + ceilDiv(invoice * BigInt(card.conversionBps ?? 0), 10000n);
        const needed = invoice + fee + conversionFee + maintenance;
        const cardBalance = cents(options.cardBalance ?? 0, 'Остаток на карте');
        const walletBalance = cents(options.walletBalance ?? 0, 'Остаток на счёте');
        const shortfall = max(0n, needed - cardBalance);
        const transfer = pct(card.transferPercent ?? 0, 'Комиссия перевода');
        if (transfer.n >= transfer.d) throw new Error('Удержание должно быть меньше 100%');
        const bankPercent = pct(card.topupPercent ?? 0, 'Комиссия пополнения');
        let gross = shortfall > 0n ? ceilDiv(shortfall * transfer.d, transfer.d - transfer.n) : 0n;
        const hasMinimumOverride =
            options.minTransferOverride !== null &&
            options.minTransferOverride !== undefined &&
            options.minTransferOverride !== '';
        const isNew = options.newCard === true;
        const minimumValue = hasMinimumOverride ? options.minTransferOverride
            : isNew && card.firstDepositUsd != null ? card.firstDepositUsd : card.minTransferUsd;
        const minimum =
            minimumValue === null || minimumValue === undefined
                ? 0n
                : cents(minimumValue, 'Минимум перевода');
        let minApplied = false;
        if ((gross > 0n || isNew) && minimum > 0n) {
            const grossMinimum =
                card.minTransferBasis === 'net'
                    ? ceilDiv(minimum * transfer.d, transfer.d - transfer.n)
                    : minimum;
            if (gross < grossMinimum) {
                gross = grossMinimum;
                minApplied = true;
            }
            if (hasMinimumOverride) notes.push('Минимум перевода задан пользователем для сценария.');
            if (minApplied && card.minTransferBasis === 'gross-assumed')
                notes.push(
                    `Минимум ${moneyString(num(minimum))} применён к сумме перевода до комиссии. Уточните это условие перед пополнением.`,
                );
        }
        if (!card.directToCard && (minimumValue === null || minimumValue === undefined))
            notes.push('Минимум пополнения в исходных данных неизвестен; сумма ориентировочная.');
        const net = (gross * (transfer.d - transfer.n)) / transfer.d; // conservative credit rounded down to cents
        if (isNew && (card.issueUsd == null || card.issueRub == null))
            throw new Error('Неизвестна стоимость выпуска карты');
        const issueUsd = isNew && card.issueUsd != null ? cents(card.issueUsd) : 0n;
        const issueRub = isNew && card.issueRub != null ? cents(card.issueRub) : 0n;
        const walletRequired = gross + issueUsd;
        const depositNeeded = max(0n, walletRequired - walletBalance);
        const fieldStep = BigInt(card.fieldStepKop ?? 1);
        const feeStep = BigInt(card.bankFeeStepKop ?? 1);
        if (fieldStep < 1n || feeStep < 1n) throw new Error('Некорректный шаг округления');
        let field = depositNeeded > 0n ? roundStep(priceKop(depositNeeded, rate), fieldStep) : 0n;
        let bankMinimumApplied = false;
        if (field > 0n && card.minFundingRub !== null && card.minFundingRub !== undefined) {
            const minimumField = roundStep(cents(card.minFundingRub), fieldStep);
            if (field < minimumField) {
                field = minimumField;
                bankMinimumApplied = true;
            }
        }
        if (card.fundingWarning && card.fundingWarningRub != null && field > cents(card.fundingWarningRub)) {
            notes.push(card.fundingWarning);
        }
        const bankFee =
            field === 0n
                ? 0n
                : roundStep(
                      max(ceilDiv(field * bankPercent.n, bankPercent.d), cents(card.minBankFeeRub ?? 0)),
                      feeStep,
                  );
        const bankTotal = field + bankFee;
        // Forward verification. RUB kopeks / (RUB per USD) yields USD cents.
        const deposited = (field * rate.d) / rate.n;
        const extraCredit = card.directToCard ? max(0n, deposited - depositNeeded) : 0n;
        const walletRemaining = walletBalance + deposited - walletRequired - extraCredit;
        const cardRemaining = cardBalance + net + extraCredit - needed;
        if (walletRemaining < 0n || cardRemaining < 0n)
            throw new Error('Прямой проверке не хватило средств после округления');
        const cashTotal = bankTotal + issueRub;
        const walletIssueKop = priceKop(issueUsd, rate);
        const issuePriceKop = issueRub + walletIssueKop;
        const issueEstimate = issuePriceKop + ceilDiv(walletIssueKop * bankPercent.n, bankPercent.d);
        const balanceDifference = cardBalance + walletBalance - cardRemaining - walletRemaining;
        const economicCost = cashTotal + halfUp(balanceDifference * rate.n, rate.d);
        if (cardBalance > 0n || walletBalance > 0n || minApplied || bankMinimumApplied)
            notes.push(
                'Для стоимости платежа остатки оценены по курсу сценария. Это не гарантированная сумма возврата денег.',
            );
        if (
            options.includeMaintenance === false &&
            options.maintenanceOverrideCents === undefined &&
            ((card.monthlyUsd ?? 0) > 0 || card.freeActiveFirstYear)
        )
            notes.push('Обслуживание в этот платёж не включено; при необходимости включите его отдельно.');
        const steps = [
            ...invoiceSteps(bill, options.rates ?? {}),
            {
                label: 'Комиссия покупки',
                value: moneyString(num(fee)),
                detail: [
                    card.purchaseFeeUsd || !card.purchasePercent
                        ? `${purchaseCount} × ${moneyString(num(cents(card.purchaseFeeUsd)))}` : '',
                    card.purchasePercent ? `${card.purchasePercent}% от суммы покупок` : '',
                ].filter(Boolean).join(' + '),
            },
            ...(conversionFee > 0n ? [{
                label: 'Конвертация в USD',
                value: moneyString(num(conversionFee)),
                detail: `${moneyString(num(cents(card.conversionFeeUsd ?? 0)))} за платёж + ${((card.conversionBps ?? 0) / 100).toLocaleString('ru-RU')}%`,
            }] : []),
            {
                label: 'Обслуживание',
                value: moneyString(num(maintenance)),
                detail:
                    maintenance === 0n
                        ? 'В выбранном сценарии не начисляется'
                        : 'Учтено один раз для этой карты',
            },
            {
                label: 'Нужно на карте',
                value: moneyString(num(needed)),
                detail:
                    cardBalance > 0n
                        ? `Уже есть ${moneyString(num(cardBalance))}`
                        : 'При нулевом исходном остатке',
            },
            {
                label: card.directToCard ? 'Зачисление на карту' : 'Перевод со счёта',
                value: moneyString(num(gross + extraCredit)),
                detail:
                    gross === 0n
                        ? 'Пополнение не требуется'
                        : `Комиссия ${card.transferPercent ?? 0}%${minApplied ? `. Учтён минимум ${moneyString(num(minimum))}` : ''}`,
            },
        ];
        if (transfer.n > 0n)
            steps.push({
                label: 'Удержано при зачислении',
                value: moneyString(num(gross - net)),
                detail: `На карту поступит ${moneyString(num(net))}`,
            });
        if (issueUsd > 0n)
            steps.push({
                label: 'Выпуск со счёта',
                value: moneyString(num(issueUsd)),
                detail: 'Включён в пополнение счёта; повторно не прибавляется',
            });
        if (walletBalance > 0n)
            steps.push({
                label: 'Уже на счёте',
                value: moneyString(num(walletBalance)),
                detail: 'Используется перед внесением новых денег',
            });
        steps.push(
            {
                label: 'Введите при пополнении',
                value: moneyString(num(field), '₽'),
                detail: `${bankMinimumApplied ? 'Минимальное пополнение. ' : ''}${rateTitle} ${String(Number(rate.n) / Number(rate.d)).replace('.', ',')} ₽/$${fieldStep === 100n ? '; вверх до целого рубля' : ''}`,
            },
            {
                label: 'Комиссия пополнения',
                value: card.topupFromPercent != null ? 'Включена в курс' : moneyString(num(bankFee), '₽'),
                detail: card.topupFromPercent != null
                    ? `От ${String(card.topupFromPercent).replace('.', ',')}% в зависимости от способа пополнения`
                    : `${card.topupPercent ?? 0}% сверху${feeStep === 100n ? '; вверх до целого рубля' : ''}`,
            },
            {
                label: 'Спишется из банка',
                value: moneyString(num(bankTotal), '₽'),
                detail:
                    issueRub > 0n
                        ? 'За пополнение; выпуск оплачивается отдельно'
                        : 'Внесение и комиссия пополнения',
            },
        );
        if (issueRub > 0n)
            steps.push({
                label: 'Отдельно за выпуск',
                value: moneyString(num(issueRub), '₽'),
                detail: 'Отдельный заказ, не сумма поля пополнения',
            });
        steps.push(
            {
                label: 'Всего новых денег',
                value: moneyString(num(cashTotal), '₽'),
                detail: isNew ? 'Включая оформление новой карты' : 'Карта уже оформлена',
            },
            {
                label: 'Останется на счёте',
                value: moneyString(num(walletRemaining)),
                detail: 'Переносится на следующую оплату',
            },
            {
                label: 'Останется на карте',
                value: moneyString(num(cardRemaining)),
                detail: 'После оплаты счёта и учтённых комиссий',
            },
        );
        return {
            cardId: card.id,
            invoiceCents: num(invoice),
            conversion: bill.conversion,
            conversionFeeCents: num(conversionFee),
            estimatedTax: bill.estimatedTax,
            purchaseFeeCents: num(fee),
            maintenanceCents: num(maintenance),
            cardNeededCents: num(needed),
            shortfallCents: num(shortfall),
            transferGrossCents: num(gross),
            cardCreditCents: num(net + extraCredit),
            transferFeeCents: num(gross - net),
            walletDepositCents: num(deposited),
            walletDepositNeededCents: num(depositNeeded),
            fieldRubKop: num(field),
            bankFeeKop: num(bankFee),
            bankTotalKop: num(bankTotal),
            issueRubKop: num(issueEstimate),
            issuePriceKop: num(issuePriceKop),
            issueSeparateRubKop: num(issueRub),
            issueUsdCents: num(issueUsd),
            issueIncludedInTopup: issueUsd > 0n,
            cashTotalKop: num(cashTotal),
            cardRemainderCents: num(cardRemaining),
            walletRemainderCents: num(walletRemaining),
            economicCostKop: num(economicCost),
            nominalRate: Number(rate.n) / Number(rate.d),
            rateTitle,
            steps,
            notes: dedupe(notes),
            status: /** @type {const} */ ('estimate'),
            failureReason: null,
            minApplied: minApplied || bankMinimumApplied,
            minimumTransferAppliedCents: minApplied ? num(minimum) : 0,
            newCard: isNew,
            dataVersion: DATA_VERSION,
            roundingLabel:
                'Десятичный расчёт; зачисление округлено вниз до центов. Правила сценария указаны в источниках.',
        };
    } catch (e) {
        return unavailable(card, e instanceof Error ? e.message : 'Не удалось рассчитать сценарий', notes);
    }
}

/** @param {string} [input] */
function parseDate(input) {
    const s = String(input ?? '2026-12-01');
    if (!/^\d{4}-\d{2}-\d{2}$/.test(s)) throw new Error('Дата должна быть в формате ГГГГ-ММ-ДД');
    const d = new Date(`${s}T00:00:00Z`);
    if (!Number.isFinite(d.getTime()) || d.toISOString().slice(0, 10) !== s)
        throw new Error('Некорректная дата');
    return d;
}
/** @param {Date} date */
const dateString = (date) => date.toISOString().slice(0, 10);
/** @param {Date} date @param {number} months */
function addMonths(date, months) {
    const first = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1));
    const last = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();
    first.setUTCDate(Math.min(last, date.getUTCDate()));
    return first;
}
/** @param {Date} start @param {Date} date */
function monthDifference(start, date) {
    return (date.getUTCFullYear() - start.getUTCFullYear()) * 12 + date.getUTCMonth() - start.getUTCMonth();
}
/** @param {CardPlan} card @param {Date} start @param {Date} end @param {Date} initialDate @param {boolean} active @param {boolean} newCard */
function maintenanceInInterval(card, start, end, initialDate, active, newCard) {
    let due = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth(), 1));
    if (due < start) due = addMonths(due, 1);
    const entries = [];
    while (due < end) {
        const age = monthDifference(initialDate, due);
        const issueCalendarMonth =
            due.getUTCFullYear() === initialDate.getUTCFullYear() &&
            due.getUTCMonth() === initialDate.getUTCMonth();
        let charge = 0n;
        if (!(newCard && issueCalendarMonth && card.freeIssueCalendarMonth)) {
            charge = maintenanceCents(card, {
                purchaseCount: active ? 1 : 0,
                newCard: false,
                cardAgeMonths: age,
            });
        }
        if (charge > 0n) entries.push({ date: dateString(due), amountCents: num(charge) });
        due = addMonths(due, 1);
    }
    return entries;
}

/** Monthly funding simulation. A row amount is its total budget, split across count purchases. */
/** @param {CardPlan} card @param {Horizon} [options] */
export function simulateHorizon(card, options = {}) {
    const notes = [...(card?.notes ?? [])];
    const rows = [],
        events = [];
    let totalCash = 0n,
        totalEconomic = 0n;
    let cardRemaining = 0,
        walletRemaining = 0;
    let status = 'estimate',
        failureReason = null;
    let requestedMonths = Number(options.months ?? 12);
    try {
        if (!card) throw new Error('Тариф не найден');
        if (!Number.isInteger(requestedMonths) || requestedMonths < 1 || requestedMonths > 120)
            throw new Error('Горизонт должен быть от 1 до 120 месяцев');
        const start = parseDate(options.startDate ?? '2026-12-01');
        const subscriptions = Array.isArray(options.subscriptions) ? options.subscriptions : [];
        for (const sub of subscriptions) {
            cents(sub.amount ?? 0, 'Сумма подписки');
            integerCount(sub.count ?? 1, 'Количество покупок', false);
            if (!['monthly', 'yearly'].includes(sub.period ?? 'monthly'))
                throw new Error('Поддерживается ежемесячная или ежегодная подписка');
        }
        cardRemaining = num(cents(options.cardBalance ?? 0));
        walletRemaining = num(cents(options.walletBalance ?? 0));
        const startingCardCents = cardRemaining,
            startingWalletCents = walletRemaining;
        const newCard = options.newCard !== false;
        const knownLife = options.lifeMonthsOverride ?? card.lifeMonths;
        if (
            knownLife !== null &&
            knownLife !== undefined &&
            (!Number.isInteger(Number(knownLife)) || Number(knownLife) < 1)
        )
            throw new Error('Некорректный срок действия карты');
        const life = knownLife ? Number(knownLife) : null;
        let coverageLimit = requestedMonths;
        if (!life && requestedMonths > 12) {
            coverageLimit = 12;
            status = 'incomplete';
            notes.push(
                'Срок действия карты неизвестен. Показана предварительная сумма первых 12 месяцев; полный горизонт не рассчитан.',
            );
            events.push({
                month: 12,
                type: 'unknown',
                label: 'Уточнить срок карты',
                amountKop: null,
                detail: 'Без срока действия и условий продления нельзя посчитать оставшуюся часть горизонта.',
            });
        } else if (!life) {
            notes.push(
                'На выбранном сроке предполагается работа одной карты; срок её действия в источниках не подтверждён.',
            );
        }
        if (!newCard)
            notes.push(
                'Возраст существующей карты не задан: для срока и льгот модель отсчитывает возраст от начала сценария.',
            );
        notes.push('Модель пополняет карту один раз на расчётный месяц при нехватке; остатки переносятся.');
        const hasKnownRenewal =
            (card.renewalRub !== null && card.renewalRub !== undefined) ||
            (card.renewalUsd !== null && card.renewalUsd !== undefined);
        for (let index = 0; index < coverageLimit; index++) {
            const intervalStart = addMonths(start, index),
                intervalEnd = addMonths(start, index + 1);
            const isRenewal = !!life && index > 0 && index % life === 0;
            if (isRenewal && !hasKnownRenewal && !options.renewalAssumption) {
                status = 'incomplete';
                notes.push(
                    `После ${index} месяцев нужна подтверждённая стоимость перевыпуска. Итог охватывает только ${index} месяцев.`,
                );
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'expiry',
                    label: 'Срок карты заканчивается',
                    amountKop: null,
                    detail: 'Стоимость перевыпуска неизвестна. Включите явное допущение или задайте правило.',
                });
                break;
            }
            let purchases = 0,
                purchaseCount = 0;
            const dueSubscriptions = [];
            for (const sub of subscriptions) {
                if ((sub.period ?? 'monthly') === 'yearly' && index % 12 !== 0) continue;
                const amount = invoiceCents(sub.amount ?? 0, sub.taxMode ?? 'included', sub.taxPercent);
                const count = integerCount(sub.count ?? 1, 'Количество покупок', false);
                if (amount === 0) continue;
                const pieces = splitCents(amount, count);
                // Rows represent distinct subscriptions. An average across rows can conceal an oversized charge.
                if (card.paymentLimitUsd != null && BigInt(pieces[0]) > cents(card.paymentLimitUsd))
                    throw new Error('Превышен лимит на одну оплату.');
                purchases += pieces.reduce((a, b) => a + b, 0);
                purchaseCount += pieces.filter((n) => n > 0).length;
                dueSubscriptions.push({
                    name: sub.name ?? 'Подписка',
                    amountCents: amount,
                    period: sub.period ?? 'monthly',
                    count,
                });
            }
            const maintenanceEntries = maintenanceInInterval(
                card,
                intervalStart,
                intervalEnd,
                start,
                purchaseCount > 0,
                newCard,
            );
            const maintenanceTotal = maintenanceEntries.reduce((sum, e) => sum + e.amountCents, 0);
            const periodCard = isRenewal ? {
                ...card,
                issueRub: card.renewalRub ?? (options.renewalAssumption ? card.issueRub : 0),
                issueUsd: card.renewalUsd ?? (options.renewalAssumption ? card.issueUsd : 0),
            } : card;
            const result = calculateTopup(periodCard, {
                amount: usdString(purchases),
                taxMode: 'included',
                method: options.method ?? 'sbp',
                purchaseCount,
                newCard: index === 0 ? newCard : isRenewal,
                cardBalance: usdString(cardRemaining),
                walletBalance: usdString(walletRemaining),
                rateOverride: options.rateOverride ?? null,
                includeMaintenance: false,
                maintenanceOverrideCents: maintenanceTotal,
                cardAgeMonths: index,
                minTransferOverride: options.minTransferOverride ?? null,
            });
            if (result.status === 'unavailable') throw new Error(result.failureReason);
            cardRemaining = result.cardRemainderCents;
            walletRemaining = result.walletRemainderCents;
            totalCash += BigInt(result.cashTotalKop);
            totalEconomic += BigInt(result.economicCostKop);
            rows.push({
                index,
                date: dateString(intervalStart),
                endDate: dateString(intervalEnd),
                cashKop: result.cashTotalKop,
                economicCostKop: result.economicCostKop,
                purchaseCents: purchases,
                purchaseCount,
                feeCents: result.purchaseFeeCents + maintenanceTotal,
                purchaseFeeCents: result.purchaseFeeCents,
                maintenanceCents: maintenanceTotal,
                cardBalanceCents: cardRemaining,
                walletBalanceCents: walletRemaining,
                issueRubKop: result.issueRubKop,
                bankFeeKop: result.bankFeeKop,
                result,
            });
            if (index === 0 && newCard)
                events.push({
                    month: 0,
                    date: dateString(intervalStart),
                    type: 'issue',
                    label: 'Выпуск карты',
                    amountKop: result.issueRubKop,
                    detail: 'Выпуск включён в сумму первого расчётного месяца.',
                });
            if (isRenewal) {
                const assumed = !hasKnownRenewal;
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'renewal',
                    label: assumed ? 'Перевыпуск · допущение' : 'Перевыпуск карты',
                    amountKop: result.issueRubKop,
                    detail: assumed
                        ? 'Предполагается цена первоначального выпуска; это не подтверждённый будущий тариф.'
                        : 'По заданной стоимости перевыпуска.',
                });
                if (assumed)
                    notes.push(
                        'Будущий перевыпуск рассчитан по первоначальной цене выпуска. Льготный год обслуживания повторно не применяется.',
                    );
            }
            if (card.freeActiveFirstYear && index === 12)
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'maintenance',
                    label: 'Конец бесплатного года',
                    amountKop: null,
                    detail: 'Далее обслуживание ' + moneyString(maintenanceTotal) + ' в месяц при покупках.',
                });
            if (card.freeIssueCalendarMonth && index === 1 && newCard)
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'maintenance',
                    label: 'Обслуживание карты',
                    amountKop: null,
                    detail: 'Обслуживание в этом месяце — ' + moneyString(maintenanceTotal) + '.',
                });
            if (result.bankTotalKop > 0)
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'topup',
                    label: 'Пополнение',
                    amountKop: result.bankTotalKop,
                    detail: `Покупки ${moneyString(purchases)}; ${purchaseCount} операций; остаток карты ${moneyString(cardRemaining)}.`,
                });
            for (const subscription of dueSubscriptions.filter((s) => s.period === 'yearly'))
                events.push({
                    month: index,
                    date: dateString(intervalStart),
                    type: 'subscription',
                    label: subscription.name,
                    amountKop: null,
                    amountCents: subscription.amountCents,
                    detail: 'Годовая подписка; включена в бюджет этого месяца.',
                });
            for (const charge of maintenanceEntries)
                events.push({
                    month: index,
                    date: charge.date,
                    type: 'fee',
                    label: 'Ежемесячное обслуживание',
                    amountKop: null,
                    amountCents: charge.amountCents,
                    detail: 'Начисление по календарной дате; включено в расчёт месяца.',
                });
        }
        return {
            cardId: card.id,
            totalCashKop: num(totalCash),
            totalEconomicCostKop: num(totalEconomic),
            averageCashKop: rows.length ? num(halfUp(totalCash, BigInt(rows.length))) : 0,
            firstMonthKop: rows[0]?.cashKop ?? 0,
            secondMonthKop: rows[1]?.cashKop ?? null,
            cardRemainderCents: cardRemaining,
            walletRemainderCents: walletRemaining,
            months: rows,
            events: events.sort(
                (a, b) => a.month - b.month || String(a.date ?? '').localeCompare(String(b.date ?? '')),
            ),
            notes: dedupe(notes),
            status,
            failureReason,
            coverageMonths: rows.length,
            requestedMonths,
            startDate: dateString(start),
            endDate: dateString(addMonths(start, requestedMonths)),
            startingCardCents,
            startingWalletCents,
            newCard,
            dataVersion: DATA_VERSION,
            averageLabel:
                status === 'incomplete'
                    ? `В среднем за ${rows.length} рассчитанных месяцев`
                    : 'В среднем за месяц',
        };
    } catch (e) {
        return {
            cardId: card?.id,
            totalCashKop: null,
            totalEconomicCostKop: null,
            averageCashKop: null,
            firstMonthKop: null,
            secondMonthKop: null,
            cardRemainderCents: cardRemaining,
            walletRemainderCents: walletRemaining,
            months: rows,
            events,
            notes: dedupe(notes),
            status: /** @type {const} */ ('unavailable'),
            failureReason: e instanceof Error ? e.message : 'Не удалось рассчитать сценарий',
            coverageMonths: rows.length,
            requestedMonths,
            newCard: options.newCard !== false,
            dataVersion: DATA_VERSION,
        };
    }
}
