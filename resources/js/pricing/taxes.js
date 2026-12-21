import regions from './tax-regions.json' with { type: 'json' };

// Стандартные ставки для оценки. Указанный пользователем налог имеет приоритет.
const eu = 'https://europa.eu/youreurope/business/finance-and-tax/vat/vat-rules-rates/index_en.htm';
export const TAX_REGIONS = regions.map((region) => ({ source: eu, ...region }));

export const TAX_VERIFIED = '2026-12-18';

export function taxExemptionForCard(card, productSlug) {
    if (productSlug === 'suno' && card.id === 'altyn') {
        return { region: null, cents: 0, label: 'Suno через Алтын — без налога' };
    }
    return null;
}

export function taxRegionForCard(card) {
    const region = (card.estimatedTaxRegion ?? card.billingCountry ?? card.country)?.trim().toLowerCase();
    if (!region) return null;
    return TAX_REGIONS.find(({ code, name, slug }) =>
        code.toLowerCase() === region || name.toLowerCase() === region || slug === region,
    ) ?? null;
}

export function taxPathSegment(mode, value = '') {
    if (mode === 'custom' || mode === 'US') {
        const rate = value.trim().replace(',', '.');
        if (/^\d+(?:\.\d{1,4})?$/.test(rate) && Number(rate) <= 100) return `tax-${Number(rate)}`;
        return mode === 'US' ? 'usa' : '';
    }
    return TAX_REGIONS.find((region) => region.code === mode)?.slug ?? '';
}

export function taxOptions(selected) {
    return TAX_REGIONS.map(
        ({ code, name, rate }) =>
            `<option value="${code}" ${code === selected ? 'selected' : ''}>${name} · ${rate.toLocaleString('ru-RU')}%</option>`,
    ).join('');
}

export function taxHint(code) {
    if (code === 'estimate')
        return 'Оценим налог по сервису и карте. Если ставка неизвестна, покажем цену до налога. Точную сумму смотрите в счёте сервиса.';
    if (code === 'US')
        return 'В США ставка зависит от штата, города и услуги. Введите процент из счёта или выберите «США · Орегон» для адреса в Орегоне. <a href="https://www.usa.gov/state-taxes" target="_blank" rel="noopener noreferrer">Источник</a>';
    const region = TAX_REGIONS.find((item) => item.code === code);
    if (!region) return 'Укажите налог из счёта. В США он зависит от штата, местных правил и вида услуги.';
    const scope =
        {
            SG: 'Для облагаемых услуг зарегистрированного поставщика покупателю без регистрации GST.',
            'US-OR': 'В Орегоне нет общего налога с продаж. Для других штатов уточните сумму в счёте.',
        }[code] ??
        'Стандартная ставка для оценки. У отдельных территорий и категорий покупателей могут быть другие условия.';
    return `${scope} <a href="${region.source}" target="_blank" rel="noopener noreferrer">Источник ставки</a> · ${TAX_VERIFIED.split('-').reverse().join('.')}`;
}
