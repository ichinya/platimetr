import { esc } from '../escape.js';

/** @typedef {{code:string, name:string, currency:string, slug:string, rate:number, source?:string}} TaxRegion */
/** @type {TaxRegion[]} */
const regions = JSON.parse(globalThis.document?.getElementById('main')?.dataset.taxRegions ?? '[]');

// Стандартные ставки для оценки. Указанный пользователем налог имеет приоритет.
const eu = 'https://europa.eu/youreurope/business/finance-and-tax/vat/vat-rules-rates/index_en.htm';
export const TAX_REGIONS = regions.map((region) => ({ source: eu, ...region }));

/** @param {import('../cards/providers.js').CardPlan} card @param {string} [productSlug] */
export function taxExemptionForCard(card, productSlug) {
    const label = productSlug && Object.hasOwn(card.taxExemptions ?? {}, productSlug) ? card.taxExemptions?.[productSlug] : null;
    return label ? { region: null, cents: 0, label } : null;
}

/** @param {import('../cards/providers.js').CardPlan} card */
export function taxRegionForCard(card) {
    const region = (card.estimatedTaxRegion ?? card.billingCountry ?? card.country)?.trim().toLowerCase();
    if (!region) return null;
    return TAX_REGIONS.find(({ code, name, slug }) =>
        code.toLowerCase() === region || name.toLowerCase() === region || slug === region,
    ) ?? null;
}

/** @param {string} mode */
export function taxPathSegment(mode, value = '') {
    if (mode === 'custom' || mode === 'US') {
        const rate = value.trim().replace(',', '.');
        if (/^\d+(?:\.\d{1,4})?$/.test(rate) && Number(rate) <= 100) return `tax-${Number(rate)}`;
        return mode === 'US' ? 'usa' : '';
    }
    return taxRegionByCode(mode)?.slug ?? '';
}

/** @param {string} code */
export const taxRegionByCode = (code) => TAX_REGIONS.find((item) => item.code === code);

/** @param {string} selected @param {'find'|'tools'} page */
export function taxFields(selected, page) {
    const options = page === 'find' ? [
        ['estimate', 'Оценить по сервису и карте'],
        ['included', 'Итог из счёта · ничего не добавлять'],
        ['custom', 'Указать свой процент'],
        ['fixed', 'Указать сумму налога в USD'],
        ['US', 'США · указать ставку из счёта'],
    ] : [
        ['', 'Ввести процент вручную'],
        ['estimate', 'Оценить по сервису и карте'],
        ['fixed', 'Ввести сумму в USD'],
    ];
    const modes = options.map(([value, name]) =>
        `<option value="${value}" ${selected === value ? 'selected' : ''}>${name}</option>`).join('');
    const label = page === 'find' ? 'Оценка по стандартной ставке региона' : 'Стандартные ставки для оценки';
    return {
        options: `${modes}<optgroup label="${label}">${taxOptions(selected)}</optgroup>`,
        manual: !['estimate', 'included'].includes(selected) && !taxRegionByCode(selected),
        unit: selected === 'fixed' ? 'USD' : '%',
        hint: selected === 'included' ? 'Укажите полную сумму. Налог повторно не добавляется.' : taxHint(selected),
    };
}

/** @param {string} selected */
function taxOptions(selected) {
    return TAX_REGIONS.map(
        ({ code, name, rate }) =>
            `<option value="${esc(code)}" ${code === selected ? 'selected' : ''}>${esc(name)} · ${rate.toLocaleString('ru-RU', { maximumFractionDigits: 4 })}%</option>`,
    ).join('');
}

/** @param {string} code */
export function taxHint(code) {
    if (code === 'estimate')
        return 'Оценим налог по сервису и карте. Если ставка неизвестна, покажем цену до налога. Точную сумму смотрите в счёте сервиса.';
    if (code === 'US')
        return 'В США ставка зависит от штата, города и услуги. Введите процент из счёта или выберите «США · Орегон» для адреса в Орегоне. <a href="https://www.usa.gov/state-taxes" target="_blank" rel="noopener noreferrer">Источник</a>';
    const region = taxRegionByCode(code);
    if (!region) return 'Укажите налог из счёта. В США он зависит от штата, местных правил и вида услуги.';
    /** @type {Record<string, string>} */
    const hints = {
        SG: 'Для облагаемых услуг зарегистрированного поставщика покупателю без регистрации GST.',
        'US-OR': 'В Орегоне нет общего налога с продаж. Для других штатов уточните сумму в счёте.',
    };
    const scope = hints[code] ??
        'Стандартная ставка для оценки. У отдельных территорий и категорий покупателей могут быть другие условия.';
    return `${scope} <a href="${esc(region.source)}" target="_blank" rel="noopener noreferrer">Источник ставки</a>`;
}
