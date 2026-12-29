import { cardLabels, planCount } from '../cards/labels.js';
import { travelQuote } from '../pricing/travel.js';
import { restoreFields } from '../scenarios.js';
import { PROVIDERS, cardsByVerification, cardUrl, verificationOptions } from '../cards/providers.js';
import { affiliateLink, cardLinks } from './affiliate-links.js';
import {
    BOLOTO, bolotoDate, proOrder, serviceFeeKop, MERCHANTS, filterOffers,
    serviceFeePercent, cardFeePercent, cryptoDiscountPercent,
} from '../merchants/offers.js';

const clamp = (value, min = 0, max = 1000000) => Math.min(max, Math.max(min, Number(value) || 0));
const cents = (value) => Math.round(clamp(value) * 100);
const selected = (a, b) => (a === b ? ' selected' : '');
const pressed = (a, b) => (a === b ? ' true' : ' false');
const countries = {
    ru: 'Россия',
    kz: 'Казахстан',
    am: 'Армения',
    ge: 'Грузия',
    de: 'Германия',
    gb: 'Великобритания',
    sg: 'Сингапур',
    other: 'Другая страна',
};
const tripCountries = [
    { id: 'tr', name: 'Турция', code: 'TR' },
    { id: 'th', name: 'Таиланд', code: 'TH' },
    { id: 'sg', name: 'Сингапур', code: 'SG' },
    { id: 'id', name: 'Индонезия', code: 'ID' },
];
const platformNames = {
    stripe: 'Stripe',
    paypal: 'PayPal',
    adsense: 'Google AdSense',
    googleplay: 'Google Play',
    clients: 'Клиенты',
};
const sources = {
    wiseStripe: 'https://wise.com/help/articles/2977935/how-do-i-receive-money-from-stripe-with-wise',
    wisePaypal:
        'https://wise.com/help/articles/5G6pZYCN1QXWYIlskNykYJ/how-do-i-receive-money-from-paypal-with-wise',
    wiseRegions: 'https://wise.com/help/articles/2978049/where-can-i-use-wise',
    payoneer: 'https://www.payoneer.com/resources/how-to-use-payoneer/adsense-payments/',
    googlePlay: 'https://support.google.com/googleplay/android-developer/answer/15685001',
    googleBank: 'https://support.google.com/googleplay/android-developer/answer/7161440',
    googleAdsense: 'https://support.google.com/adsense/answer/6025222',
    paypalWithdraw:
        'https://www.paypal.com/us/cshelp/article/how-do-i-get-money-out-of-my-paypal-account-help394',
    stripePayouts: 'https://docs.stripe.com/payouts',
    payoneerRegions: 'https://investor.payoneer.com/static-files/2c966bd4-74a3-4fcc-8a3e-651da4d00ed1',
};

export function restoreExplore(data) {
    const receive = restoreFields(data.receive, {
        source: 'stripe',
        residence: 'ru',
        platformCountry: 'ru',
        entity: 'personal',
        currency: 'USD',
        amount: 500,
        payouts: 1,
        feePercent: 1,
        feeFixed: 0,
        monthlyFee: 0,
        calcOpen: false,
    });
    if (!Object.hasOwn(platformNames, receive.source)) receive.source = 'stripe';
    if (!Object.hasOwn(countries, receive.residence)) receive.residence = 'ru';
    if (!Object.hasOwn(countries, receive.platformCountry)) receive.platformCountry = 'ru';
    if (!['personal', 'business'].includes(receive.entity)) receive.entity = 'personal';
    if (!['USD', 'EUR', 'GBP'].includes(receive.currency)) receive.currency = 'USD';
    receive.payouts = Math.round(clamp(receive.payouts, 1, 10000));
    receive.feePercent = clamp(receive.feePercent, 0, 100);
    const travelV2 = restoreFields(data.travelV2, {
        countries: ['tr'],
        months: 1,
        budget: 1500,
        purchases: 30,
        phone: true,
        plastic: false,
        cash: 0,
        deposit: 0,
        advancedOpen: false,
    });
    if (![1, 3, 6].includes(travelV2.months)) travelV2.months = 1;
    travelV2.purchases = Math.max(1, Math.round(travelV2.purchases));
    if (Array.isArray(data.travelV2?.countries)) {
        const valid = tripCountries.map((c) => c.id).filter((id) => data.travelV2.countries.includes(id));
        if (valid.length) travelV2.countries = valid;
    }
    const catalogV2 = restoreFields(data.catalogV2, { filter: 'all', search: '', country: 'all', verification: 'all' });
    if (!['all', 'phone', 'nofee'].includes(catalogV2.filter)) catalogV2.filter = 'all';
    if (!['all', 'known', 'unknown'].includes(catalogV2.country)) catalogV2.country = 'all';
    if (!['all', 'with', 'without'].includes(catalogV2.verification)) catalogV2.verification = 'all';
    const shopsV2 = restoreFields(data.shopsV2, { filter: 'all', method: 'sbp', category: '' });
    if (!['sbp', 'crypto'].includes(shopsV2.method)) shopsV2.method = 'sbp';
    return { receive, travelV2, catalogV2, shopsV2 };
}

const field = (
    ui,
    label,
    scope,
    key,
    value,
    { type = 'number', min = '0', max = '1000000', step = '1', suffix = '', placeholder = '' } = {},
) =>
    `<label class="e-field"><span>${label}</span><span class="e-input-wrap"><input class="field-input" data-explore-field="${scope}.${key}" type="${type}" value="${ui.esc(value)}" min="${min}" max="${max}" step="${step}" ${placeholder ? `placeholder="${ui.esc(placeholder)}"` : ''}>${suffix ? `<b>${suffix}</b>` : ''}</span></label>`;
const selectField = (ui, label, scope, key, value, options) =>
    `<label class="e-field"><span>${label}</span><select class="select" data-explore-field="${scope}.${key}">${options.map(([id, text]) => `<option value="${id}"${selected(value, id)}>${text}</option>`).join('')}</select></label>`;
const heading = (ui, kicker, title, description, badge = '') =>
    `<div class="e-heading"><div><div class="eyebrow">${kicker}</div><h1>${title}</h1><p>${description}</p></div>${badge ? `<span class="e-soft-tag">${badge}</span>` : ''}</div>`;
const note = (ui, title, text, tone = '') =>
    `<div class="e-note ${tone}">${ui.icon('info', 20)}<div><strong>${title}</strong><p>${text}</p></div></div>`;
const sourceLink = (url, label) => `<a href="${url}" target="_blank" rel="noopener noreferrer">${label}</a>`;

function cardArt(p, ui, compact = false) {
    return `<div class="e-card-art e-card-${p.id}${compact ? ' compact' : ''}" aria-label="${ui.esc(p.provider)} — ${ui.esc(p.plan)}"><div class="e-card-art-head"><strong>${ui.esc(p.provider)}</strong><span>${ui.esc(p.network || 'USD')}</span></div><div class="e-card-art-design" aria-hidden="true"><i></i><i></i><i></i></div><div class="e-card-art-foot"><span>${ui.esc(p.plan)}</span><b>USD</b></div></div>`;
}

function routeNotes(r) {
    if (r.source === 'googleplay')
        return 'Для выплат Google Play банк должен соответствовать стране аккаунта продавца. Российские банковские счета для этих выплат не поддерживаются.';
    if (r.source === 'adsense')
        return 'Способ выплаты зависит от страны AdSense. Для международного перевода страна банка должна совпадать со страной платёжного профиля.';
    if (r.source === 'paypal')
        return 'Проверяем вывод баланса PayPal. Привязка карты для покупок не подтверждает, что на неё можно получать деньги.';
    if (r.source === 'stripe')
        return 'Проверяем вывод вашего баланса Stripe на реквизиты счёта. Выплаты платформ через Stripe Connect — отдельный сценарий.';
    return 'Для оплаты за работу важны разрешённые коммерческие поступления, тип получателя и документы по сделке.';
}

function receivingOptions(r) {
    const inRussia = r.residence === 'ru';
    const rfProfile = r.platformCountry === 'ru';
    const noWiseRoute = !['stripe', 'paypal', 'clients'].includes(r.source);
    return [
        {
            id: 'wise',
            name: r.entity === 'business' ? 'Wise Business' : 'Wise',
            kind: 'Мультивалютные реквизиты',
            style: 'wise',
            label: inRussia
                ? 'Недоступен для резидентов РФ'
                : noWiseRoute
                  ? 'Нужна проверка маршрута'
                  : 'При соблюдении условий',
            status: inRussia ? 'blocked' : 'conditional',
            description: inRussia
                ? 'Wise не обслуживает пользователей в России. Выбор зарубежной валюты не меняет доступность оформления.'
                : r.source === 'paypal' && r.entity === 'personal'
                  ? 'Для дохода от товаров, услуг и фриланса Wise требует Business. Условия привязки зависят от страны PayPal.'
                  : 'Нужны доступные вам реквизиты, совместимая валюта и подтверждённый аккаунт отправителя.',
            source:
                r.source === 'paypal'
                    ? sources.wisePaypal
                    : r.source === 'stripe'
                      ? sources.wiseStripe
                      : sources.wiseRegions,
            bullets: ['Реквизиты счёта вместо номера карты', 'Страна и документы проверяются отдельно'],
        },
        {
            id: 'payoneer',
            name: 'Payoneer',
            kind: 'Коммерческие поступления',
            style: 'payoneer',
            label: inRussia
                ? 'Недоступен для клиентов в РФ'
                : r.source === 'adsense'
                  ? 'Есть описанный маршрут'
                  : 'Требуется подтверждение',
            status: inRussia ? 'blocked' : 'conditional',
            description: inRussia
                ? 'Payoneer указывает, что не предоставляет услуги клиентам в России.'
                : r.source === 'adsense'
                  ? 'Payoneer описывает получение AdSense, если Google принимает эти реквизиты для страны и валюты вашего профиля.'
                  : 'Подходит для определённых коммерческих выплат. Поддержку выбранного источника и вашего получателя нужно подтвердить.',
            source: inRussia ? sources.payoneerRegions : sources.payoneer,
            bullets: ['Приём платежей за работу и продажи', 'Условия зависят от отправителя'],
        },
        {
            id: 'bank',
            name: 'Банковский счёт',
            kind: 'В подходящей юрисдикции',
            style: 'bank',
            label:
                rfProfile && r.source === 'googleplay'
                    ? 'Российский счёт не подходит'
                    : 'Подбор по вашей ситуации',
            status: 'conditional',
            description:
                rfProfile && r.source === 'googleplay'
                    ? 'Выплаты Google Play на российский банк приостановлены. Один зарубежный номер карты не решает вопрос платёжного профиля.'
                    : 'Сначала проверяем допустимую страну получателя и входящие переводы, затем возможность оформления счёта на ваши документы.',
            source:
                {
                    googleplay: sources.googleBank,
                    adsense: sources.googleAdsense,
                    paypal: sources.paypalWithdraw,
                    stripe: sources.stripePayouts,
                }[r.source] || null,
            bullets: [
                'Входящие SWIFT / SEPA / локальные переводы',
                'Карта выпускается к счёту при необходимости',
            ],
        },
    ];
}

function renderReceive(state, ui) {
    const r = state.receive;
    const amount = cents(r.amount),
        fixed = cents(r.feeFixed) * Math.round(clamp(r.payouts, 1, 10000));
    const percent = Math.round((amount * clamp(r.feePercent, 0, 100)) / 100),
        monthly = cents(r.monthlyFee);
    const fees = percent + fixed + monthly,
        net = amount - fees;
    const fmt = (v) =>
        `${(v / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${r.currency}`;
    const connector = '<div class="e-route-connector" aria-hidden="true"><i></i><i></i><i></i></div>';
    const options = receivingOptions(r);
    return `<section class="e-page e-receive" data-explore-page="receive">
    ${heading(ui, 'ДЕНЬГИ ПРИХОДЯТ К ВАМ', 'Получать деньги из-за рубежа', 'Подберите счёт под источник дохода, страну аккаунта и ваши документы.', `${ui.icon('globe', 16)} Совместимость маршрута`)}
    <div class="e-receive-hero">
      <div class="e-hero-copy"><span class="e-inverse-label">Весь путь выплаты</span><h2>От заработанного доллара<br>до вашего счёта.</h2><p>Проверяем каждый этап, чтобы подходящая карта действительно принимала нужные выплаты.</p></div>
      <div class="e-money-route" aria-label="Маршрут выплаты"><div class="e-route-node"><span class="e-platform-symbol">${ui.icon(r.source === 'clients' ? 'globe' : 'layers', 25)}</span><strong>${platformNames[r.source]}</strong><small>Источник дохода</small></div>${connector}<div class="e-route-node"><span class="e-platform-symbol">${ui.icon('bank', 25)}</span><strong>Ваш счёт</strong><small>Реквизиты для выплат</small></div>${connector}<div class="e-route-node"><span class="e-platform-symbol">${ui.icon('card', 25)}</span><strong>Ваша карта</strong><small>Покупки и расходы</small></div></div>
    </div>
    <div class="e-receive-layout">
      <aside class="panel e-controls"><div class="e-section-title">${ui.icon('filter', 20)}<h2>Условия получения</h2></div>
        ${selectField(ui, 'Кто вам платит?', 'receive', 'source', r.source, Object.entries(platformNames))}
        ${selectField(ui, 'Где вы проживаете?', 'receive', 'residence', r.residence, Object.entries(countries))}
        ${selectField(ui, 'Страна аккаунта отправителя', 'receive', 'platformCountry', r.platformCountry, Object.entries(countries))}
        ${selectField(ui, 'Тип получателя', 'receive', 'entity', r.entity, [
            ['personal', 'Физическое лицо'],
            ['business', 'ИП или компания'],
        ])}
        <div class="e-divider"></div>
        ${field(ui, 'Сумма выплат в месяц', 'receive', 'amount', r.amount, { min: '1', step: '.01', suffix: r.currency })}
        <div class="e-form-two">${selectField(ui, 'Валюта', 'receive', 'currency', r.currency, [
            ['USD', 'USD'],
            ['EUR', 'EUR'],
            ['GBP', 'GBP'],
        ])}${field(ui, 'Выплат на счёт', 'receive', 'payouts', r.payouts, { min: '1', max: '10000' })}</div>
        <p class="e-field-help">Число выплат на счёт может отличаться от числа покупок ваших клиентов.</p>
      </aside>
      <div class="e-receive-results">
        ${note(ui, 'Проверяем получение выплат', routeNotes(r))}
        <div class="e-section-title e-result-title"><h2>Какие варианты проверить</h2><span class="e-muted-label">Не ценовой рейтинг</span></div>
        <div class="e-receive-options">${options.map((o) => `<article class="panel e-account-option"><div class="e-account-head"><span class="e-account-symbol ${o.style}">${ui.icon(o.id === 'bank' ? 'bank' : 'wallet', 24)}</span><div><h3>${o.name}</h3><span>${o.kind}</span></div><span class="e-status ${o.status}">${o.label}</span></div><p>${o.description}</p><div class="e-account-features">${o.bullets.map((x) => `<span>${ui.icon('check', 14)}${x}</span>`).join('')}</div><button type="button" class="btn btn-secondary" data-explore-action="receive-detail" data-id="${o.id}">Условия и источник</button></article>`).join('')}</div>
        <details class="panel e-net-calculator" data-explore-details="receive.calcOpen" ${r.calcOpen ? 'open' : ''}><summary><div>${ui.icon('calculator', 21)}<strong>Сколько останется после комиссий</strong></div><span>Задать свой тариф</span></summary><div class="e-net-body"><p class="e-field-help">Учебный расчёт по вашим значениям. Это не тариф Wise, Payoneer или банка. Показываем сумму в исходной валюте, без конвертации и налогов.</p><div class="e-form-three">${field(ui, 'Комиссия, %', 'receive', 'feePercent', r.feePercent, { max: '100', step: '.1' })}${field(ui, 'За каждую выплату', 'receive', 'feeFixed', r.feeFixed, { step: '.01', suffix: r.currency })}${field(ui, 'Обслуживание в месяц', 'receive', 'monthlyFee', r.monthlyFee, { step: '.01', suffix: r.currency })}</div><div class="e-net-result"><div><span>Всего комиссий</span><strong>${fmt(fees)}</strong></div><div><span>${net < 0 ? 'Комиссии превышают выплату' : 'Останется на счёте'}</span><strong>${fmt(Math.max(0, net))}</strong></div></div></div></details>
        <div class="e-footnote">${ui.icon('info', 16)}<span>Алтын, Kartli, Zarub и Пипл не отмечены как подтверждённые способы получения этих выплат. Оплата подписок и приём доходов проверяются отдельно.</span></div>
      </div>
    </div>
  </section>`;
}

function renderTravel(state, ui) {
    const t = state.travelV2;
    const stops = tripCountries.filter((c) => t.countries.includes(c.id));
    const candidates = t.plastic
        ? []
        : PROVIDERS.filter((p) => !t.phone || p.walletSupport === true)
              .map((p) => ({ p, q: travelQuote(p, t) }))
              .filter((x) => x.q.cashTotalKop != null)
              .sort((a, b) => a.q.cashTotalKop - b.q.cashTotalKop);
    return `<section class="e-page e-travel" data-explore-page="travel">
    ${heading(ui, 'КАРТА ДЛЯ ПОЕЗДКИ', 'Больше путешествий.<br>Меньше сюрпризов с оплатой.', 'Соберите маршрут и узнайте, какие условия проверить до вылета.', `${ui.icon('plane', 17)} Ваш сценарий поездки`)}
    <div class="e-travel-layout">
      <aside class="panel e-controls"><div class="e-section-title">${ui.icon('plane', 20)}<h2>План поездки</h2></div>
        <div class="e-trip-presets"><button type="button" data-explore-action="trip-preset" data-id="turkey"><b>TR</b><span>Турция<small>На месяц</small></span></button><button type="button" data-explore-action="trip-preset" data-id="asia"><b>AS</b><span>По Азии<small>На полгода</small></span></button></div>
        <span class="e-field-label">Куда едете?</span><div class="e-country-buttons">${tripCountries.map((c) => `<button type="button" data-explore-action="trip-country" data-id="${c.id}" class="${t.countries.includes(c.id) ? 'active' : ''}" aria-pressed="${t.countries.includes(c.id)}">${c.name}${t.countries.includes(c.id) ? ui.icon('check', 13) : ui.icon('plus', 13)}</button>`).join('')}</div>
        <span class="e-field-label">Продолжительность</span><div class="e-toggle-row">${[1, 3, 6].map((m) => `<button type="button" data-explore-action="trip-months" data-value="${m}" class="${t.months === m ? 'active' : ''}" aria-pressed="${t.months === m}">${m} ${m === 1 ? 'месяц' : m === 3 ? 'месяца' : 'месяцев'}</button>`).join('')}</div>
        ${field(ui, 'Покупки за всю поездку', 'travelV2', 'budget', t.budget, { min: '1', step: '.01', suffix: 'USD' })}
        ${field(ui, 'Всего покупок', 'travelV2', 'purchases', t.purchases, { min: '1', max: '10000' })}
        <label class="e-switch-line"><span><strong>Оплата телефоном</strong><small>Apple Pay или Google Pay</small></span><input type="checkbox" data-explore-field="travelV2.phone" ${t.phone ? 'checked' : ''}><i></i></label>
        <label class="e-switch-line"><span><strong>Только пластик</strong><small>Нужна физическая карта</small></span><input type="checkbox" data-explore-field="travelV2.plastic" ${t.plastic ? 'checked' : ''}><i></i></label>
        <details class="e-form-details" data-explore-details="travelV2.advancedOpen" ${t.advancedOpen ? 'open' : ''}><summary>Наличные и депозит</summary>${field(ui, 'Планирую снять наличными', 'travelV2', 'cash', t.cash, { step: '.01', suffix: 'USD' })}${field(ui, 'Резерв для отеля / аренды', 'travelV2', 'deposit', t.deposit, { step: '.01', suffix: 'USD' })}<p class="e-field-help">Депозит — отдельный резерв. Комиссии банкоматов и приём депозитов нужно уточнить.</p></details>
      </aside>
      <div>
        <div class="e-trip-visual"><div class="e-trip-visual-header"><span class="e-inverse-label">Маршрут готов к сравнению</span>${ui.icon('plane', 28)}</div><h2>${stops.length === 1 ? stops[0].name : `${stops.length} страны — одна поездка`}</h2><div class="e-map-lines" aria-hidden="true"><i></i><i></i><i></i></div><div class="e-trip-route">${stops.map((c) => `<div class="e-trip-stop"><b>${c.code}</b><span>${c.name}</span><small>Приём карты уточнить</small></div>`).join('')}</div><div class="e-trip-stats"><div><span>Срок</span><strong>${t.months} ${t.months === 1 ? 'месяц' : t.months === 3 ? 'месяца' : 'месяцев'}</strong></div><div><span>Покупки</span><strong>${ui.usd(cents(t.budget))}</strong></div><div><span>Операции</span><strong>${t.purchases}</strong></div></div></div>
        <p class="e-field-help">Распределяем бюджет поровну между месяцами с покупками. Если покупок меньше, чем месяцев, считаем их в начале поездки. Остатки переносим. Планируем одно пополнение в месяц.</p>
        <div class="e-section-title e-result-title"><h2>${t.plastic ? 'Проверим пластиковые карты' : 'Варианты по известным условиям'}</h2><span class="e-soft-tag">Тарифов: ${candidates.length}</span></div>
        ${
            t.plastic
                ? `<div class="panel e-empty">${ui.icon('card', 35)}<h3>Для пластика пока не хватает данных</h3><p>Нужны цена выпуска и доставки, срок получения и доступность оформления. В этой версии сравниваем подтверждённые условия виртуальных карт.</p><button class="btn btn-primary" data-explore-action="trip-virtual" type="button">Показать виртуальные карты</button></div>`
                : `<div class="e-travel-cards">${candidates
                      .slice(0, 4)
                      .map(
                          ({ p, q }) =>
                              `<article class="panel e-travel-card">${cardArt(p, ui, true)}<div class="e-travel-card-copy"><h3>${ui.esc(p.provider)}</h3><p>${ui.esc(p.plan)}</p><span class="e-status conditional">${p.walletSupport ? 'Оплата телефоном указана в тарифе' : 'Сценарий онлайн-покупок'}</span></div><div class="e-travel-price"><span>Известная часть расходов</span><strong>≈ ${ui.rub(q.cashTotalKop)}</strong><small>Покупки, выпуск и комиссии из снимка${q.requiresPhone ? '. Нужно подтвердить телефон' : ''}</small></div><button class="btn btn-secondary" type="button" data-explore-action="provider" data-id="${p.id}">Условия</button></article>`,
                      )
                      .join('')}</div>`
        }
        ${t.deposit > 0 ? `<div class="panel e-reserve"><span>${ui.icon('lock', 20)}</span><div><h3>Резерв на депозит</h3><p>Эта сумма может временно блокироваться и не считается расходом.</p></div><strong>${ui.usd(cents(t.deposit))}</strong></div>` : ''}
        ${note(ui, 'Перед поездкой нужно подтвердить', `Приём карты в выбранных странах (${stops.map((s) => s.name).join(', ')}), доступность оформления и курс местной валюты.${t.cash > 0 ? ` Вы планируете снять ${ui.usd(cents(t.cash))}: сумма и комиссии снятия не включены в расчёт.` : ''} Показанные суммы — расчёт известной части по историческим тарифам, а не полная стоимость поездки.`, 'warm')}
      </div>
    </div>
  </section>`;
}

function renderCards(state, ui) {
    const percent = (value) => value == null ? 'Нет данных' : `${String(value).replace('.', ',')}%`;
    const c = state.catalogV2;
    const q = c.search.trim().toLocaleLowerCase('ru-RU');
    const list = cardsByVerification(c.verification).filter(
        (p) =>
            (c.filter !== 'phone' || p.walletSupport === true) &&
            (c.filter !== 'nofee' || (p.purchaseFeeUsd === 0 && !p.purchasePercent)) &&
            (c.country === 'all' || (c.country === 'known' ? !!p.country : !p.country)) &&
            `${p.provider} ${p.plan}`.toLocaleLowerCase('ru-RU').includes(q),
    );
    return `<section class="e-page e-catalog" data-explore-page="cards">
    ${heading(ui, 'КАТАЛОГ КАРТ', 'Каждая карта —<br>со всеми её условиями.', 'Выпуск, обслуживание, комиссии и источники. Сравнивайте тарифы под свою задачу.', `${planCount(PROVIDERS.length)} · сервисов ${new Set(PROVIDERS.map((card) => card.service)).size}`)}
    <div class="panel e-catalog-toolbar"><div class="e-filter-tabs">${[
        ['all', 'Все карты'],
        ['phone', 'Оплата телефоном'],
        ['nofee', 'Без комиссии покупки'],
    ]
        .map(
            ([id, label]) =>
                `<button type="button" class="${c.filter === id ? 'active' : ''}" data-explore-action="catalog-filter" data-id="${id}" aria-pressed="${c.filter === id}">${label}</button>`,
        )
        .join(
            '',
        )}</div><label class="e-search">${ui.icon('search', 19)}<input type="search" data-explore-field="catalogV2.search" placeholder="Карта или сервис" value="${ui.esc(c.search)}" aria-label="Поиск карты"></label></div>
    <div class="e-catalog-subhead">
        <span>${planCount(list.length)}</span>
        <label>Верификация <select data-explore-field="catalogV2.verification">${verificationOptions(c.verification)}</select></label>
        <label>Страна выпуска <select data-explore-field="catalogV2.country" aria-label="Фильтр по подтверждению страны"><option value="all"${selected(c.country, 'all')}>Все</option><option value="known"${selected(c.country, 'known')}>Есть данные о стране</option><option value="unknown"${selected(c.country, 'unknown')}>Страна уточняется</option></select></label>
    </div>
    ${
        list.length
            ? `<div class="e-catalog-grid">${list
                  .map((p) => {
                      const quote = calculateTopup(p, {
                          amount: 100,
                          purchaseCount: 3,
                          newCard: true,
                          method: 'sbp',
                      });
                      const { issue, monthly, purchase } = cardLabels(p);
                      const pinned = state.pins.includes(p.id);
                      return `<article class="panel e-catalog-card"><div class="e-catalog-art-wrap">${cardArt(p, ui)}<button class="e-pin ${pinned ? 'pinned' : ''}" type="button" data-explore-action="pin" data-id="${p.id}" aria-label="${pinned ? 'Открепить' : 'Закрепить'} ${ui.esc(p.provider)} ${ui.esc(p.plan)}" aria-pressed="${pinned}">${ui.icon('pin', 18)}</button></div><div class="e-catalog-name"><div><h2>${ui.esc(p.provider)}</h2><p>${ui.esc(p.plan)}</p></div><span class="e-soft-tag">Виртуальная</span></div><div class="e-catalog-badges"><span>${ui.icon('globe', 14)}${ui.esc(p.country || 'Страна уточняется')}</span><span>${ui.icon(p.walletSupport ? 'check' : 'card', 14)}${p.walletSupport ? 'Apple Pay / Google Pay' : 'Для онлайн-платежей'}</span></div><dl class="e-fees"><div><dt>Выпуск карты</dt><dd>${issue}</dd></div><div><dt>Обслуживание</dt><dd>${monthly}</dd></div><div><dt>За покупку</dt><dd>${purchase}</dd></div>
                      ${p.verificationLabel ? `<div><dt>Верификация</dt><dd>${ui.esc(p.verificationLabel)}</dd></div>` : ''}
                      ${p.minTransferUsd ? `<div><dt>Пополнение карты от</dt><dd>${ui.usd(cents(p.minTransferUsd))}</dd></div>` : ''}
                      ${p.minFundingRub ? `<div><dt>${p.minTransferUsd ? 'Пополнение счёта от' : 'Пополнение от'}</dt><dd>${ui.rub(cents(p.minFundingRub))}</dd></div>` : ''}
                      ${p.firstDepositUsd != null ? `<div><dt>Первое пополнение от</dt><dd>${ui.usd(cents(p.firstDepositUsd))}</dd></div>` : ''}
                      ${p.topupFromPercent != null
                          ? `<div><dt>Комиссия пополнения</dt><dd>от ${percent(p.topupFromPercent)}</dd></div>`
                          : `<div><dt>СБП / зачисление</dt><dd>${percent(p.topupPercent)} / ${percent(p.transferPercent)}</dd></div>`}
                      <div><dt>Срок действия</dt><dd>${p.lifeMonths ? `${p.lifeMonths} месяцев` : 'Нет данных'}</dd></div></dl><div class="e-catalog-example"><span>Пример: $100 · 3 покупки · новая карта</span><strong>${quote.cashTotalKop == null ? 'Нужны условия' : `≈ ${ui.rub(quote.cashTotalKop)}`}</strong><small>Первый месяц по снимку тарифа</small></div><div class="e-catalog-actions"><button type="button" class="btn btn-primary" data-explore-action="use-card" data-id="${p.id}">Рассчитать</button><a class="btn btn-secondary" href="${ui.esc(cardUrl(p, c.verification))}">Условия</a></div>${cardLinks(p.service, 'Перейти в ' + p.provider)}<div class="e-source-caption">${ui.icon('clock', 14)}<span>${ui.esc(p.dateLabel)} · ${ui.esc(p.sourceLabel)}</span></div></article>`;
                  })
                  .join('')}</div>`
            : `<div class="panel e-empty">${ui.icon('search', 34)}<h3>По этим условиям карт нет</h3><p>Измените запрос или сбросьте фильтры.</p><button type="button" class="btn btn-secondary" data-explore-action="catalog-reset">Сбросить фильтры</button></div>`
    }
    ${note(ui, 'Когда проверяли условия', 'Дата рядом с картой относится к тарифу. Курс пополнения может измениться к моменту оплаты. Проверьте его в кабинете сервиса.')}
  </section>`;
}

const offerTypes = JSON.parse(document.getElementById('main').dataset.offerTypes ?? '[]');

function offerName(ui, item) {
    const term = item.days ? ` · ${item.days} дн.` : item.months ? ` · ${item.months} мес.` : '';
    return `<a href="${ui.esc(item.path)}">${ui.esc(item.label ?? item.baseTitle ?? item.title)}</a>
        <small>${ui.esc(item.category)} · ${ui.esc(item.format)}${item.kycIncluded ? ' · KYC включена' : ''}${ui.esc(term)}</small>`;
}

function merchantCatalog(ui, { slug, store, rows, url }, method) {
    const crypto = method === 'crypto';
    const estimated = !crypto && store.fees?.sbp != null;
    const label = crypto ? 'Криптовалюта' : estimated && store.fees.card === store.fees.sbp ? 'Карта / СБП' : 'СБП';
    const summary = crypto ? 'Рублёвый эквивалент без комиссии сети.'
        : estimated ? 'В итог включена примерная комиссия по данным формы заказа.'
        : 'Цены по СБП с сайта магазина.';
    return `<section class="panel store-catalog">
        <span class="eyebrow">${ui.esc(store.name)}</span>
        <div class="store-heading"><h2><a href="${url}">Витрина «${ui.esc(store.storeName)}» →</a></h2></div>
        <p>Проверено ${ui.esc(store.date)} · ${rows.length} из ${store.items.length}. ${summary}</p>
        ${affiliateLink(slug, 'Перейти в магазин')}
        <div class="store-table"><table><thead><tr><th>Товар</th><th>Наличие</th><th>${label}</th></tr></thead>
        <tbody>${rows.map((item) => {
            const price = item.quote?.[method];
            return `<tr><td>${offerName(ui, item)}</td>
                <td data-label="Наличие">В наличии</td>
                <td data-label="${label}"><strong>${price == null ? '—' : (estimated ? '≈ ' : '') + ui.rub(price)}</strong>
                    ${estimated && item.quote?.sbpFee != null ? `<small>В том числе комиссия ${ui.rub(item.quote.sbpFee)}</small>` : ''}</td></tr>`;
        }).join('')}</tbody></table></div>
    </section>`;
}

function bolotoCatalog(ui, rows, method, url) {
    const crypto = method === 'crypto';
    const summary = crypto
        ? `Скидка ${cryptoDiscountPercent}% указана в меню бота. Показываем рублёвый эквивалент без комиссии сети.`
        : `В итог включена комиссия за выбранный способ оплаты. Ставки рассчитаны по экрану оплаты Gemini Pro и чеку ChatGPT Pro 200. Для остальных товаров это оценка.`;
    return `<section class="panel store-catalog">
        <span class="eyebrow">TELEGRAM · BOLOTO STORE</span>
        <div class="store-heading"><h2><a href="${url}">Витрина «Болота» →</a></h2></div>
        <p>Снимок от ${ui.esc(bolotoDate)} · ${rows.length} из ${BOLOTO.length}. ${summary}</p>
        <div class="store-table"><table><thead><tr><th>Товар</th><th>Остаток</th><th>Витрина</th>
        ${crypto ? `<th>Криптовалюта −${cryptoDiscountPercent}%</th>` : `<th>СБП +${serviceFeePercent}%</th><th>Карта / SberPay +${cardFeePercent}%</th>`}</tr></thead>
        <tbody>${rows.map((item) => {
            const quote = item.quote;
            const cell = (label, total, fee, evidence = '') => `<td data-label="${label}">
                <div><strong>${evidence ? '' : '≈ '}${ui.rub(total)}</strong>
                    ${item.months > 1 ? `<small>≈ ${ui.rub(Math.round(total / item.months))}/мес.</small>` : ''}
                    <small>${fee < 0 ? '−' : '+'}${ui.rub(Math.abs(fee))}${evidence ? ' · ' + evidence : ''}</small></div></td>`;
            return `<tr>
                <td>${offerName(ui, item)}</td>
                <td data-label="Остаток">${item.stock} шт.</td>
                <td data-label="Витрина">${ui.rub(item.priceKop)}</td>
                ${crypto
                    ? cell(`Криптовалюта −${cryptoDiscountPercent}%`, quote.crypto, quote.crypto - item.priceKop)
                    : cell(`СБП +${serviceFeePercent}%`, quote.sbp, quote.sbpFee, quote.receipt ? 'чек' : quote.checkout ? 'к оплате' : '')
                    + cell(`Карта / SberPay +${cardFeePercent}%`, quote.card, quote.cardFee, quote.checkout ? 'к оплате' : '')}
            </tr>`;
        }).join('')}</tbody></table></div>
        <p>Проверьте наличие и итог перед оплатой в ${affiliateLink('boloto', 'боте «Болота»')}. Готовые аккаунты, приглашения и верификация не равнозначны личной подписке.</p>
    </section>`;
}

function renderShops(state, ui) {
    const s = state.shopsV2;
    const typeQuery = s.filter === 'all' ? '' : '?type=' + encodeURIComponent(s.filter);
    const stores = Object.entries(MERCHANTS).map(([slug, store]) => ({
        slug, store, url: ui.esc(store.storeUrl + typeQuery), rows: filterOffers(store.items, s),
    })).filter(({ rows }) => rows.length);
    const categories = [...new Set(Object.values(MERCHANTS).flatMap(({ items }) => items.map((item) => item.category)))].sort();
    const lachuga = stores.find(({ slug }) => slug === 'lachuga');
    const boloto = stores.find(({ slug }) => slug === 'boloto');
    const max = lachuga?.rows.find((item) => item.slug === 'claude-max-5x' && item.plan === 'Max');
    const price = max?.quote?.[s.method];
    const showKnown = ['all', 'own'].includes(s.filter) && !s.category;
    return `<section class="e-page e-shops" data-explore-page="shops">
    <div class="page-heading">
        <div><h1>Посредники</h1><p>Сравните цены на подписки, готовые аккаунты и верификацию.</p>
            <a class="profile-link" href="${ui.esc(document.getElementById('main').dataset.providersUrl)}">Обзоры поставщиков →</a>
        </div>
        <button type="button" class="btn btn-secondary" data-explore-action="access-types">Сравнить форматы</button>
    </div>
    <div class="store-links">${stores.map(({ store, url, rows }) =>
        `<a href="${url}">${ui.esc(store.name)} <span>${rows.length}</span> ${ui.icon('arrow', 16)}</a>`
    ).join('')}</div>
    <div class="e-shops-toolbar">
        <label>Тип предложения
            <select class="select" data-explore-field="shopsV2.filter">
                <option value="all">Все предложения</option>
                ${offerTypes.map(({ id, label }) => `<option value="${id}"${selected(id, s.filter)}>${ui.esc(label)}</option>`).join('')}
            </select>
        </label>
        <label>Сервис
            <select class="select" data-explore-field="shopsV2.category">
                <option value="">Все сервисы</option>
                ${categories.map((name) => `<option value="${ui.esc(name)}"${selected(name, s.category)}>${ui.esc(name)}</option>`).join('')}
            </select>
        </label>
        <div class="e-toggle-row"><button type="button" data-explore-action="shop-method" data-id="sbp" class="${s.method === 'sbp' ? 'active' : ''}" aria-pressed="${s.method === 'sbp'}">Карта / СБП</button><button type="button" data-explore-action="shop-method" data-id="crypto" class="${s.method === 'crypto' ? 'active' : ''}" aria-pressed="${s.method === 'crypto'}">Криптовалюта</button></div></div>
    ${showKnown && (lachuga || (s.method === 'sbp' && boloto?.rows.some(item => item.quote.receipt))) ? `
    <details class="shop-examples">
    <summary>Примеры расчёта стоимости</summary>
    <div class="e-shop-grid">
      ${lachuga ? `<article class="panel e-shop-offer">
        <div class="e-shop-art"><span class="e-shop-art-label">Лачуга · lachuga.shop</span>
            <div class="e-claude-glyph" aria-hidden="true">✳</div>
            <div><h2>${price ? 'Claude Max 5×' : 'Лачуга'}</h2><span>${price ? 'На ваш аккаунт · 30 дней' : 'Подписки и готовые аккаунты'}</span></div>
        </div>
        <div class="e-shop-body">
            <span class="e-status conditional">${s.method === 'sbp' ? 'С учётом комиссии' : 'Цены с сайта'}</span>
            <h3><a href="${lachuga.url}">Витрина «Лачуги» →</a></h3>
            <p>Предложений в каталоге — ${lachuga.store.items.length}. Проверено ${ui.esc(lachuga.store.date)} (Екатеринбург).</p>
            ${price ? `<div class="e-shop-price"><span>${s.method === 'sbp' ? 'Карта или СБП' : 'Криптовалюта без комиссии сети'}</span><strong>${s.method === 'sbp' ? '≈ ' : ''}${ui.rub(price)}</strong></div>
            <a class="btn btn-primary" href="${ui.esc(max.path)}">Условия предложения</a>` : `<a class="btn btn-primary" href="${lachuga.url}">Посмотреть каталог</a>`}
            <span class="e-source-caption">Источник — сайт «Лачуги»</span>
        </div></article>` : ''}
      ${
          s.method === 'sbp' && boloto?.rows.some((item) => item.quote.receipt)
              ? `<article class="panel e-shop-offer">
        <div class="e-boloto-art"><span class="e-shop-art-label">Болото · Telegram</span><div class="e-orbit-art" aria-hidden="true"><i></i><i></i><i></i><span>${ui.icon('sparkles', 40)}</span></div><h2>${proOrder.title}</h2></div>
        <div class="e-shop-body"><span class="e-status conditional">Подтверждённая покупка</span><h3>На своём аккаунте на месяц</h3>
        <p>Цена заказа ${ui.rub(proOrder.priceKop)}. Доплата за СБП ${ui.rub(serviceFeeKop)} (${serviceFeePercent}%). Условия следующей покупки могут отличаться.</p>
        <div class="e-shop-price"><span>Оплачено по СБП</span><strong>${ui.rub(proOrder.paidKop)}</strong></div>
        <button type="button" class="btn btn-primary" data-explore-action="shop-detail" data-id="boloto">Разбор чека</button>
        <span class="e-source-caption">Заказ и чек покупателя · Boloto Store</span></div>
      </article>`
              : ''
      }
    </div>
    </details>` : ''}
    ${stores.map((entry) => entry.slug === 'boloto'
        ? bolotoCatalog(ui, entry.rows, s.method, entry.url)
        : merchantCatalog(ui, entry, s.method)).join('')}
    ${!stores.length ? '<p class="panel store-catalog">Для выбранного сервиса предложений этого типа нет.</p>' : ''}
    <div class="e-footnote">${ui.icon('info', 16)}<span>Стоимость и наличие меняются. Перед оформлением проверьте условия у выбранного посредника.</span></div>
  </section>`;
}

function receiveDetail(state, ui, id) {
    const o = receivingOptions(state.receive).find((x) => x.id === id);
    if (!o) return;
    ui.openModal(
        `${o.name}: получение выплат`,
        `<div class="e-modal-copy"><span class="e-status ${o.status}">${o.label}</span><p>${o.description}</p><h3>Что проверить</h3><ul><li>Разрешено ли вам открыть и использовать этот тип счёта.</li><li>Совместимы ли страна аккаунта ${platformNames[state.receive.source]}, валюта и реквизиты.</li><li>Принимаются ли коммерческие поступления на выбранный тип аккаунта.</li><li>Каковы комиссии за зачисление, обмен и дальнейшее использование.</li></ul><p>${routeNotes(state.receive)}</p><div class="e-modal-source">${o.source ? sourceLink(o.source, 'Официальный источник') : 'Условия входящих коммерческих платежей нужно подтвердить у выбранного банка.'}${o.id === 'wise' ? ` · ${sourceLink(sources.wiseRegions, 'Доступные страны')}` : ''}</div><p class="e-field-help">Проверка источников: 04.12.2026. Условия могут меняться; совместимость одного маршрута не означает поддержку всех выплат.</p></div>`,
    );
}

function shopDetail(ui, id) {
    if (id === 'boloto') {
        ui.openModal(
            'Болото · ' + proOrder.title,
            `<div class="e-modal-copy"><p>Активация на аккаунте покупателя на один месяц.</p>
            <dl class="e-fees"><div><dt>Заказ</dt><dd>${ui.rub(proOrder.priceKop)}</dd></div>
            <div><dt>Доплата за СБП · ${serviceFeePercent}%</dt><dd>+ ${ui.rub(serviceFeeKop)}</dd></div>
            <div><dt>Оплачено по чеку</dt><dd>${ui.rub(proOrder.paidKop)}</dd></div></dl>
            <p>Доплата по чеку совпала со ставкой СБП на экране оплаты Gemini Pro. Для других заказов применяем её как оценку. Повторно к чеку комиссию не прибавляем.</p>
            <a class="btn btn-primary" href="${ui.esc(document.getElementById('main').dataset.bolotoUrl)}">Сравнить с оплатой картой</a></div>`,
        );
        return;
    }
}

export function renderExplore(page, state, ui) {
    if (page === 'receive') return renderReceive(state, ui);
    if (page === 'travel') return renderTravel(state, ui);
    if (page === 'cards') return renderCards(state, ui);
    if (page === 'shops') return renderShops(state, ui);
    return '';
}

export function bindExplore(page, state, ui) {
    const scope = document.getElementById('main');
    if (!scope) return;
    const update = () => {
        ui.save();
        ui.render();
    };
    scope.querySelectorAll('[data-explore-details]').forEach((el) =>
        el.addEventListener('toggle', () => {
            const [area, key] = el.dataset.exploreDetails.split('.');
            state[area][key] = el.open;
            ui.save();
        }),
    );
    scope.querySelectorAll('[data-explore-field]').forEach((el) => {
        const handle = () => {
            const [area, key] = el.dataset.exploreField.split('.');
            let value =
                el.type === 'checkbox'
                    ? el.checked
                    : el.type === 'number'
                      ? clamp(el.value, Number(el.min) || 0, Number(el.max) || 1000000)
                      : el.value;
            if (['payouts', 'purchases'].includes(key)) value = Math.max(1, Math.round(value));
            state[area][key] = value;
            const isSearch = el.type === 'search',
                start = el.selectionStart;
            update();
            if (isSearch) {
                const newInput = document.querySelector(`[data-explore-field="${area}.${key}"]`);
                newInput?.focus();
                if (newInput && typeof start === 'number') newInput.setSelectionRange(start, start);
            }
        };
        el.addEventListener(el.type === 'search' ? 'input' : 'change', handle);
    });
    scope.querySelectorAll('[data-explore-action]').forEach((el) =>
        el.addEventListener('click', () => {
            const { exploreAction: action, id, value } = el.dataset;
            if (action === 'provider') {
                ui.showProvider(id);
                return;
            }
            if (action === 'receive-detail') {
                receiveDetail(state, ui, id);
                return;
            }
            if (action === 'pin') {
                const i = state.pins.indexOf(id);
                if (i < 0) state.pins.push(id);
                else state.pins.splice(i, 1);
                ui.toast(i < 0 ? 'Карта закреплена в сравнении' : 'Карта откреплена');
            }
            if (action === 'use-card') {
                state.verification = state.catalogV2.verification;
                state.balanceCard = id;
                state.selectedHorizon = id;
                state.newCard = true;
                ui.save();
                ui.navigate('topup');
                ui.toast('Карта выбрана. Укажите сумму платежа.');
                return;
            }
            if (action === 'catalog-filter') state.catalogV2.filter = id;
            if (action === 'catalog-reset') state.catalogV2 = { filter: 'all', search: '', country: 'all', verification: 'all' };
            if (action === 'trip-preset')
                state.travelV2 = {
                    ...state.travelV2,
                    countries: id === 'asia' ? ['th', 'sg', 'id'] : ['tr'],
                    months: id === 'asia' ? 6 : 1,
                    budget: id === 'asia' ? 6000 : 1500,
                    purchases: id === 'asia' ? 180 : 30,
                };
            if (action === 'trip-country') {
                const c = state.travelV2.countries;
                const index = c.indexOf(id);
                if (index < 0) c.push(id);
                else if (c.length > 1) c.splice(index, 1);
                else {
                    ui.toast('В маршруте должна остаться хотя бы одна страна');
                    return;
                }
            }
            if (action === 'trip-months') state.travelV2.months = Number(value);
            if (action === 'trip-virtual') state.travelV2.plastic = false;
            if (action === 'shop-method') state.shopsV2.method = id;
            if (action === 'shop-detail') {
                shopDetail(ui, id);
                return;
            }
            if (action === 'access-types') {
                ui.openModal(
                    'Какой доступ вы покупаете',
                    `<div class="e-modal-copy">${offerTypes.map(({ label, description }) =>
                        `<h3>${ui.esc(label)}</h3><p>${ui.esc(description)}</p>`,
                    ).join('')}<p>Пометка «KYC включена» относится к самому аккаунту. Верификацию отдельно к его цене не добавляем.</p></div>`,
                );
                return;
            }
            update();
        }),
    );
}
