import { esc } from '../escape.js';
import '../../css/tools.css';
import '../../css/explore.css';
import { calculateTopup, simulateHorizon, invoiceCents, localMoney } from '../pricing/engine.js';
import { PROVIDERS, exchangeRates, invoiceCurrencies } from '../cards/providers.js';
import { TAX_REGIONS, taxHint, taxOptions } from '../pricing/taxes.js';
import { renderExplore, bindExplore } from './explore.js';
import { AFFILIATE_LINKS } from './affiliate-links.js';

const PATHS = {
    home: 'M3 10 12 3l9 7v11h-6v-7H9v7H3V10Z',
    card: 'M3 5h18v14H3V5Zm0 5h18M6 15h4',
    calculator: 'M6 3h12v18H6V3Zm3 4h6m-6 5h1m4 0h1m-6 4h1m4 0h1',
    lock: 'M6 10h12v11H6V10Zm2 0V6a4 4 0 0 1 8 0v4M12 14v3',
    wallet: 'M20 7H5a2 2 0 0 1 0-4h13v4m2 0H5a2 2 0 0 0-2 2v12h17V7Zm0 5h-5v4h5',
    check: 'm5 12 4 4L19 6',
    close: 'm6 6 12 12M18 6 6 18',
    plus: 'M12 5v14M5 12h14',
    minus: 'M5 12h14',
    plane: 'm21 3-6 18-4-8-8-4 18-6ZM11 13 21 3',
    globe: 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM2 12h20M12 2c6 6 6 14 0 20-6-6-6-14 0-20Z',
    bank: 'm3 9 9-6 9 6H3Zm2 3v7m5-7v7m4-7v7m5-7v7M3 22h18',
    download: 'M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5',
    receipt: 'M5 3v18l3-2 4 2 4-2 3 2V3l-3 2-4-2-4 2-3-2Zm4 6h6m-6 4h6',
    shield: 'm12 3 8 4v5c0 5-8 9-8 9s-8-4-8-9V7l8-4Zm-4 9 3 3 5-6',
    calendar: 'M4 5h16v16H4V5Zm0 5h16M8 3v4m8-4v4M8 14h2m4 0h2M8 17h2',
    clock: 'M12 7v5l3 2m7-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
    search: 'M16 16l5 5M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z',
    pin: 'M8 3h8l-1 6 4 4v2h-6v6l-2-2v-4H5v-2l4-4-1-6Z',
    save: 'M5 3h14v18l-7-5-7 5V3Z',
    layers: 'm12 3 10 6-10 6L2 9l10-6ZM2 14l10 6 10-6',
    info: 'M12 17v-5m0-4h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
    sparkles: 'm12 3 2.3 6.7L21 12l-6.7 2.3L12 21l-2.3-6.7L3 12l6.7-2.3L12 3Z',
    filter: 'M4 7h16M7 12h10m-7 5h4',
    chart: 'M4 3v17h17M8 16v-5m5 5V7m5 9V4',
    menu: 'M4 6h16M4 12h16M4 18h16',
    chevron: 'm7 10 5 5 5-5',
    copy: 'M8 8h13v13H8V8ZM4 16H2V2h14v2',
    trash: 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7',
    heart: 'M12 21 3 12C-2 5 7 0 12 6c5-6 14-1 9 6l-9 9Z',
    help: 'M9 8a3 3 0 1 1 5 2c-2 1-2 2-2 4m0 3h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z',
};
export const icon = (name, size = 20) =>
    `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${PATHS[name] || PATHS.info}"/></svg>`;
const number = (v) => Number(String(v ?? 0).replace(',', '.')) || 0;
const fmt = (v) =>
    new Intl.NumberFormat('ru-RU', {
        minimumFractionDigits: Number.isInteger(v) ? 0 : 2,
        maximumFractionDigits: 2,
    }).format(v);
const rub = (k) => (k == null ? '—' : `${fmt(k / 100)} ₽`);
const usd = (c) => (c == null ? '—' : `$${fmt(c / 100)}`);
const plural = (n, a, b, c) =>
    n % 100 > 10 && n % 100 < 20 ? c : n % 10 === 1 ? a : n % 10 >= 2 && n % 10 <= 4 ? b : c;
const labels = {
    home: 'Обзор',
    topup: 'Сколько внести',
    subscriptions: 'Мои подписки',
    receive: 'Получать деньги',
    travel: 'Для путешествий',
    cards: 'Все карты',
    shops: 'Магазины подписок',
};
const STORAGE = 'sravni-oplatu-v2';
const DEFAULT = {
    page: 'home',
    quickAmount: 100,
    quickCount: 3,
    quickMethod: 'sbp',
    usePromo: false,
    pins: ['zarub'],
    productSlug: null,
    amount: '21.80',
    currency: 'USD',
    purchaseCount: 1,
    taxMode: 'included',
    taxPercent: '',
    taxRegion: '',
    method: 'sbp',
    newCard: false,
    includeMaintenance: true,
    balanceCard: 'zarub',
    balances: {},
    rateOverride: '',
    topN: 5,
    onlyWallet: false,
    sort: 'cash',
    basket: [
        { id: 's1', name: 'ChatGPT', amount: '100', period: 'monthly', count: 1 },
        { id: 's2', name: 'Облако', amount: '100', period: 'monthly', count: 1 },
        { id: 's3', name: 'Сайт / хостинг', amount: '10', period: 'monthly', count: 1 },
    ],
    years: 1,
    basketNew: true,
    startDate: '2026-12-06',
    selectedHorizon: 'altyn',
    renewalAssumption: false,
    timelineIndex: 0,
};
let stored = {};
try {
    stored = JSON.parse(localStorage.getItem(STORAGE) || '{}');
} catch {}
const state = { ...structuredClone(DEFAULT), ...stored };
if (!Array.isArray(state.basket)) state.basket = structuredClone(DEFAULT.basket);
if (!Array.isArray(state.pins)) state.pins = ['zarub'];
state.balances = state.balances || {};
const initialHash = location.hash.slice(1);
state.page = Object.hasOwn(labels, initialHash) ? initialHash : 'home';
let toastTimer,
    lastResults = [],
    lastHorizons = [];
function save() {
    try {
        localStorage.setItem(STORAGE, JSON.stringify(state));
    } catch {}
}
function toast(message) {
    const el = document.getElementById('toast');
    el.textContent = message;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 3600);
}
function navigate(page) {
    if (!Object.hasOwn(labels, page)) return;
    state.page = page;
    history.replaceState(null, '', `#${page}`);
    document.body.classList.remove('nav-open');
    save();
    render();
    window.scrollTo({ top: 0, behavior: 'instant' });
}
const badge = (p) =>
    `<span class="provider-avatar ${esc(p.service)}" aria-hidden="true">${esc(p.provider.charAt(0).toUpperCase())}</span>`;
const cardArt = (p, extra = '') => !p ? '' :
    `<div class="payment-card ${p.id} ${extra}"><div class="payment-card-top"><span>${esc(p.provider)}</span><span class="card-contactless">)))</span></div><span class="card-chip"><i></i></span><div class="payment-card-bottom"><span>${esc(p.plan)}</span><b>${esc(p.network || 'USD')}</b></div></div>`;
const issueOverride = (p) => (state.usePromo && p.promoIssueRub != null ? p.promoIssueRub : undefined);
function quickModels() {
    return PROVIDERS.map((p) => ({
        p,
        r: simulateHorizon(p, {
            subscriptions: [
                {
                    name: 'Месячный бюджет',
                    amount: String(state.quickAmount),
                    count: Number(state.quickCount),
                    period: 'monthly',
                },
            ],
            months: 12,
            startDate: state.startDate,
            newCard: true,
            method: state.quickMethod,
            issueRubOverride: issueOverride(p),
        }),
    }))
        .filter((x) => x.r.status !== 'unavailable' && x.r.totalCashKop != null)
        .sort((a, b) => a.r.totalCashKop - b.r.totalCashKop);
}
function shell() {
    const nav = [
        ['home', 'home', 'Обзор'],
        ['topup', 'calculator', 'Сколько внести'],
        ['subscriptions', 'layers', 'Мои подписки'],
        ['receive', 'download', 'Получать деньги'],
        ['travel', 'plane', 'Для путешествий'],
    ];
    document.getElementById('sidebar').innerHTML =
        `<a class="brand" href="./" aria-label="На главную — Сравни оплату"><span class="brand-mark"><i></i><i></i></span><span>сравни<br><b>оплату<span class="brand-dot">.</span></b></span></a><button class="icon-btn nav-close" data-action="menu" aria-label="Закрыть меню">${icon('close', 20)}</button><span class="nav-label">ВАШИ ВОЗМОЖНОСТИ</span><nav><a class="nav-item landing-entry" href="./" aria-label="На главную и поиск подписки" title="На главную и поиск подписки">${icon('search')}<span>На главную</span></a>${nav.map(([id, ic, title]) => `<button class="nav-item ${state.page === id ? 'active' : ''}" data-action="navigate" data-page="${id}" aria-label="${esc(title)}" title="${esc(title)}" ${state.page === id ? 'aria-current="page"' : ''}>${icon(ic)}<span>${title}</span>${id === 'receive' ? '<span class="nav-new">NEW</span>' : ''}</button>`).join('')}<span class="nav-label second-label">КАТАЛОГ</span>${[
            ['cards', 'card', 'Все карты'],
            ['shops', 'receipt', 'Магазины подписок'],
        ]
            .map(
                ([id, ic, title]) =>
                    `<button class="nav-item ${state.page === id ? 'active' : ''}" data-action="navigate" data-page="${id}" aria-label="${esc(title)}" title="${esc(title)}" ${state.page === id ? 'aria-current="page"' : ''}>${icon(ic)}<span>${title}</span></button>`,
            )
            .join(
                '',
            )}</nav><div class="sidebar-tip"><span class="tip-symbol">${icon('shield', 25)}</span><h3>Всё по-честному</h3><p>Считаем комиссии.<br>Показываем источники.<br>Объясняем каждый итог.</p><button data-action="methodology">Как это работает</button></div><button class="sidebar-help" data-action="feedback">${icon('help', 18)} Предложить сервис</button>`;
    document.getElementById('header').innerHTML =
        `<div class="topbar-left"><button class="icon-btn mobile-menu" data-action="menu" aria-label="Открыть меню">${icon('menu')}</button><span class="breadcrumb">Калькуляторы <span>/</span> <b>${labels[state.page]}</b></span></div><div class="topbar-right"><button class="data-status" data-action="sources" aria-label="Источники демотарифов">${icon('info', 15)} Демо · ваши тарифы</button><button class="saved-button" data-action="saved" aria-label="Мои сценарии">${icon('save', 18)}<span>Мои сценарии</span></button><span class="profile-avatar" aria-label="Локальный профиль">И</span></div>`;
}
function pageHeading(eyebrow, title, description, action = '') {
    return `<div class="page-heading"><div><div class="eyebrow">${eyebrow}</div><h1>${title}</h1><p>${description}</p></div>${action}</div>`;
}
function home() {
    const models = quickModels(),
        best = models[0],
        altyn = PROVIDERS.find((p) => p.id === 'altyn') ?? PROVIDERS[0];
    return `
<section class="hero"><div class="hero-copy"><div class="hero-eyebrow"><span class="eyebrow-pill">Платежи без границ</span><span>Считаем всё до рубля</span></div><h1>Найди свой способ<br><span>платить за рубежом.</span></h1><p>Карты, подписки и зарубежные выплаты.<br>Сравни полную стоимость под свой сценарий.</p><div class="hero-actions"><button class="btn btn-primary" data-action="navigate" data-page="topup">${icon('calculator', 18)} Рассчитать платёж</button><button class="btn btn-secondary" data-action="navigate" data-page="cards">Посмотреть карты</button></div><div class="hero-trust"><span>${icon('check', 15)} Все комиссии учтены в модели</span><span>${icon('check', 15)} Рейтинг по стоимости</span></div></div><div class="hero-art" aria-label="Визуализация карты и стоимости платежа"><div class="art-orbit orbit-one"></div><div class="art-orbit orbit-two"></div><div class="art-orbit orbit-three"></div><div class="art-spark spark-a">✦</div><div class="art-spark spark-b">✦</div><div class="art-card art-card-back">${cardArt(PROVIDERS[1])}</div><div class="art-card art-card-front">${cardArt(altyn)}</div><div class="art-invoice"><span class="art-invoice-icon">${icon('receipt', 21)}</span><div><small>Ваш месячный бюджет</small><strong>${usd(Math.round(number(state.quickAmount) * 100))}</strong></div><span class="mini-check">${icon('check', 14)}</span></div><div class="art-result"><span class="art-result-label">${icon('sparkles', 15)} По сценарию на год</span><strong>${best ? rub(best.r.averageCashKop) : 'Выберите способ'}</strong><span>в среднем в месяц ${best ? `· ${esc(best.p.provider)}` : ''}</span><div class="art-result-bottom"><span class="tiny-bars"><i></i><i></i><i></i><i></i><i></i></span><span>С выпуском и комиссиями</span></div></div><span class="art-caption">Иллюстрация расчёта · оценка расходов</span></div></section>
<section class="task-grid" aria-label="Выберите задачу">${[
        ['subscriptions', 'layers', 'Оплачивать подписки', 'Соберите свои сервисы', 'blue'],
        ['receive', 'download', 'Получать деньги', 'Google, PayPal, Stripe', 'green'],
        ['travel', 'plane', 'Поехать за границу', 'Карта под ваш маршрут', 'orange'],
        ['shops', 'receipt', 'Купить подписку', 'Сравните предложения', 'violet'],
    ]
        .map(
            ([page, ic, title, sub, color]) =>
                `<button class="task-card" data-action="navigate" data-page="${page}"><span class="task-icon ${color}">${icon(ic, 22)}</span><span><strong>${title}</strong><small>${sub}</small></span><span class="task-plus">+</span></button>`,
        )
        .join('')}</section>
<section class="quick-section"><div class="section-head"><div><div class="eyebrow">ОДНА СУММА. РАЗНЫЕ РАСХОДЫ.</div><h2>Какая карта подойдёт вам?</h2></div><button class="text-button" data-action="navigate" data-page="cards">Все 6 тарифов ${icon('layers', 16)}</button></div><form id="quick-form" class="quick-form panel"><label class="field"><span>Трачу в месяц</span><div class="input-unit"><input name="quickAmount" type="number" min="0.01" max="100000" step="0.01" value="${esc(state.quickAmount)}" aria-label="Бюджет в месяц"><b>USD</b></div></label><label class="field"><span>Платежей в месяц</span><div class="input-unit"><input name="quickCount" type="number" min="1" max="1000" step="1" value="${esc(state.quickCount)}" aria-label="Платежей в месяц"><b>шт.</b></div></label><label class="field"><span>Пополнение</span><select class="select" name="quickMethod"><option value="sbp" ${state.quickMethod === 'sbp' ? 'selected' : ''}>СБП · рубли</option><option value="usdt" ${state.quickMethod === 'usdt' ? 'selected' : ''}>USDT</option><option value="bank" ${state.quickMethod === 'bank' ? 'selected' : ''}>Банковская карта</option></select></label><button class="btn btn-primary" type="submit">Сравнить карты</button><div class="quick-presets"><span>Быстрый сценарий</span>${[25, 100, 200, 500].map((v) => `<button type="button" class="chip ${Number(state.quickAmount) === v ? 'selected' : ''}" data-action="quick-preset" data-value="${v}">$${v}</button>`).join('')}<span class="preset-divider"></span><button type="button" class="chip ${Number(state.quickCount) === 100 ? 'selected' : ''}" data-action="many-payments">100 платежей</button><span class="quick-note">${icon('info', 14)} Выпуск включён в первый год</span></div></form><div id="home-results">${homeResults(models)}</div></section>
<section class="bottom-grid"><div class="insight-feature panel"><span class="feature-icon">${icon('chart', 24)}</span><div><h3>Смотрите дальше первого месяца</h3><p>Карта с дешёвым выпуском может обойтись дороже за год. Сравните обслуживание, комиссии и перевыпуск на таймлайне.</p><button class="text-button" data-action="navigate" data-page="subscriptions">Посчитать мои подписки</button></div><div class="mini-chart" aria-hidden="true"><i style="--h:28%"></i><i style="--h:45%"></i><i style="--h:39%"></i><i style="--h:65%"></i><i style="--h:51%"></i><i style="--h:88%"></i><i style="--h:65%"></i></div></div><div class="transparent-panel"><div class="eyebrow">ПОНЯТНО, ОТКУДА ЦИФРЫ</div><h3>У каждого расчёта<br>есть объяснение.</h3><button data-action="methodology">Источники, допущения и комиссии ${icon('info', 18)}</button></div></section>`;
}
function homeResults(models) {
    if (!models.length)
        return `<div class="empty-state panel">${icon('info', 30)}<h3>Для этого способа пока нет котировок</h3><p>В макете рассчитано пополнение через СБП. Выберите его, чтобы сравнить исторические тарифы.</p><button class="btn btn-secondary" data-action="quick-sbp">Выбрать СБП</button></div>`;
    const shown = models.slice(0, 4);
    const pinned = models.filter((x) => state.pins.includes(x.p.id) && !shown.includes(x));
    return `<div class="comparison-caption"><span>Сравнение за первый год <b>${models.length} тарифов</b></span><span>${icon('shield', 15)} Без влияния партнёрского вознаграждения</span></div><div class="comparison-list panel"><div class="comparison-columns"><span>Карта и условия</span><span>Первый месяц</span><span>Второй месяц</span><span>За первый год</span><span></span></div>${[...shown, ...pinned].map((x) => comparisonRow(x, models.findIndex((y) => y.p.id === x.p.id) + 1)).join('')}</div><div class="comparison-foot"><span>Источники курсов и даты проверки указаны в условиях карт.</span><button class="text-button" data-action="sources">Посмотреть источники</button></div>`;
}
function comparisonRow({ p, r }, rank) {
    return `<article class="compare-row ${rank === 1 ? 'winner' : ''}"><div class="compare-provider">${badge(p)}<div><strong>${esc(p.provider)}${rank === 1 ? '<span class="best-label">Меньше за год</span>' : ''}</strong><span>${esc(p.plan)}</span><small>${p.id === 'altyn' && state.usePromo ? 'Промокод из вашего скриншота' : p.purchasePercent ? `${fmt(p.purchasePercent)}% за покупку` : p.purchaseFeeUsd ? `${usd(p.purchaseFeeUsd * 100)} за покупку` : 'Без комиссии за покупку'}</small></div></div><div class="compare-number"><small>Первый месяц</small><strong>${rub(r.firstMonthKop)}</strong><span>с выпуском</span></div><div class="compare-number"><small>Второй месяц</small><strong>${rub(r.secondMonthKop)}</strong><span>с комиссиями</span></div><div class="compare-number year-number"><small>Первый год</small><strong>${rub(r.totalCashKop)}</strong><span>≈ ${rub(r.averageCashKop)} / мес.</span></div><div class="compare-actions"><button class="icon-btn ${state.pins.includes(p.id) ? 'pinned' : ''}" data-action="pin" data-id="${p.id}" aria-label="${state.pins.includes(p.id) ? 'Открепить' : 'Закрепить'} ${esc(p.provider)}" aria-pressed="${state.pins.includes(p.id)}">${icon('pin', 17)}</button><button class="btn btn-compact btn-secondary" data-action="quick-details" data-id="${p.id}">Расчёт</button></div></article>`;
}
function taxFields() {
    if (state.taxMode !== 'add') return '<p class="field-hint">Налог уже включён в указанную сумму</p>';
    const taxRegion = state.taxRegion || '';
    return `<label class="field"><span>Налог по адресу счёта</span>
        <select name="taxRegion" class="select">
        <option value="">Ввести процент вручную</option>
        <option value="estimate" ${taxRegion === 'estimate' ? 'selected' : ''}>Оценить по сервису и карте</option>
        <option value="fixed" ${taxRegion === 'fixed' ? 'selected' : ''}>Ввести сумму в USD</option>
        <optgroup label="Стандартные ставки для оценки">${taxOptions(taxRegion)}</optgroup></select></label>
        ${taxRegion === 'estimate' || TAX_REGIONS.some((item) => item.code === taxRegion) ? '' : `<label class="field"><span>Налог из счёта, ${taxRegion === 'fixed' ? 'USD' : '%'}</span><input class="field-input" type="text" inputmode="decimal" maxlength="12" name="taxPercent" value="${esc(state.taxPercent)}" placeholder="Введите значение"></label>`}
        <p class="field-hint">${taxHint(taxRegion)}</p>`;
}

function topup() {
    const b = state.balances[state.balanceCard] || {};
    return `${pageHeading('КАЛЬКУЛЯТОР ПОПОЛНЕНИЯ', 'Сколько внести на карту?', 'От суммы в счёте — до точной суммы в форме пополнения.', `<button class="btn btn-secondary" data-action="save">${icon('save', 18)} Сохранить сценарий</button>`)}<div class="calc-layout"><aside><form id="topup-form" class="panel form-panel"><div class="form-heading"><span class="form-icon">${icon('calculator', 22)}</span><h2>Ваш платёж</h2></div><div class="segmented"><button type="button" data-action="tax-mode" data-value="included" class="${state.taxMode === 'included' ? 'active' : ''}">Итог из счёта</button><button type="button" data-action="tax-mode" data-value="add" class="${state.taxMode === 'add' ? 'active' : ''}">Цена без налога</button></div><label class="field amount-field"><span>Нужно оплатить</span><div class="input-unit big-input"><input type="text" inputmode="decimal" name="amount" value="${esc(state.amount)}" aria-label="Сумма к оплате">${state.taxMode === 'included' ? `<select name="currency" aria-label="Валюта счёта">${invoiceCurrencies(state.currency)}</select>` : '<b>USD</b>'}</div></label><div class="preset-row">${[25, 100, 200].map((v) => `<button type="button" class="chip" data-action="amount" data-value="${v}">$${v}</button>`).join('')}<button type="button" class="chip" data-action="devin">Devin + GST</button></div>${taxFields()}<div class="grid-2"><label class="field"><span>Платежей</span><input class="field-input" type="number" min="1" max="1000" name="purchaseCount" value="${state.purchaseCount}"></label><label class="field"><span>Пополнение</span><select class="select" name="method"><option value="sbp" ${state.method === 'sbp' ? 'selected' : ''}>СБП · ₽</option><option value="usdt" ${state.method === 'usdt' ? 'selected' : ''}>USDT</option><option value="bank" ${state.method === 'bank' ? 'selected' : ''}>Карта</option></select></label></div><span class="field-label standalone">Учитывать выпуск карты?</span><div class="segmented"><button type="button" data-action="new-card" data-value="false" class="${!state.newCard ? 'active' : ''}">Карта уже есть</button><button type="button" data-action="new-card" data-value="true" class="${state.newCard ? 'active' : ''}">Нужна новая</button></div><details class="advanced"><summary>Остатки и требования ${icon('chevron', 16)}</summary><label class="field"><span>Остаток конкретной карты</span><select class="select" name="balanceCard">${PROVIDERS.map((p) => `<option value="${p.id}" ${state.balanceCard === p.id ? 'selected' : ''}>${esc(p.provider)} · ${esc(p.plan)}</option>`).join('')}</select></label><div class="grid-2"><label class="field"><span>На карте, $</span><input class="field-input" type="number" min="0" step="0.01" name="cardBalance" value="${esc(b.card || 0)}"></label><label class="field"><span>На счёте, $</span><input class="field-input" type="number" min="0" step="0.01" name="walletBalance" value="${esc(b.wallet || 0)}"></label></div><label class="field"><span>Свой курс, ₽/$</span><input class="field-input" name="rateOverride" type="number" min="0.01" step="0.01" value="${esc(state.rateOverride)}" placeholder="Из условий провайдера"></label><label class="check-line"><input type="checkbox" name="onlyWallet" ${state.onlyWallet ? 'checked' : ''}> Нужны Apple Pay / Google Pay</label><label class="check-line"><input type="checkbox" name="includeMaintenance" ${state.includeMaintenance ? 'checked' : ''}> Учесть обслуживание за месяц</label><label class="check-line"><input type="checkbox" name="usePromo" ${state.usePromo ? 'checked' : ''}> Промокод Алтын из скриншота</label></details><button type="submit" class="btn btn-primary btn-full">Рассчитать пополнение</button></form><div class="quiet-tip">${icon('shield', 21)}<p>Остаток после пополнения остаётся вашим. Мы показываем его отдельно от расходов.</p></div></aside><section class="topup-output"><div id="topup-results" aria-live="polite">${topupResults()}</div></section></div>`;
}
function getTopups() {
    return PROVIDERS.map((p) => {
        const b = state.balances[p.id] || {};
        return {
            p,
            r: calculateTopup(p, {
                productSlug: state.productSlug,
                amount: state.amount,
                currency: state.taxMode === 'included' ? state.currency : 'USD',
                rates: exchangeRates,
                region: state.taxMode === 'add' ? TAX_REGIONS.find((item) => item.code === state.taxRegion) : null,
                taxMode: state.taxMode === 'add' && ['fixed', 'estimate'].includes(state.taxRegion)
                    ? state.taxRegion : state.taxMode,
                taxPercent:
                    TAX_REGIONS.find((item) => item.code === state.taxRegion)?.rate ?? state.taxPercent,
                purchaseCount: state.purchaseCount,
                method: state.method,
                newCard: state.newCard,
                includeMaintenance: state.includeMaintenance,
                cardBalance: b.card || 0,
                walletBalance: b.wallet || 0,
                rateOverride: state.rateOverride || null,
                issueRubOverride: issueOverride(p),
            }),
            filtered: state.onlyWallet && p.walletSupport !== true,
        };
    });
}
function topupResults() {
    const all = getTopups();
    lastResults = all;
    const ranked = all
        .filter((x) => x.r.status !== 'unavailable' && !x.filtered)
        .sort((a, b) =>
            state.sort === 'cash'
                ? a.r.cashTotalKop - b.r.cashTotalKop
                : a.r.economicCostKop - b.r.economicCostKop,
        );
    if (state.taxMode === 'add' && state.taxRegion !== 'estimate') {
        try {
            invoiceCents(
                state.amount,
                state.taxRegion === 'fixed' ? 'fixed' : 'add',
                TAX_REGIONS.find((item) => item.code === state.taxRegion)?.rate ?? state.taxPercent,
            );
        } catch (error) {
            return `<div class="empty-state panel"><h3>Уточните сумму и налог</h3><p>${esc(error.message)}</p></div>`;
        }
    }
    if (!ranked.length || number(state.amount) <= 0)
        return `<div class="empty-state panel">${icon('calculator', 32)}<h3>Не хватает данных для сравнения</h3><p>${number(state.amount) <= 0 ? 'Введите положительную сумму платежа.' : 'Для выбранного способа пополнения или требований пока нет котировки. Для деморасчёта выберите СБП.'}</p></div>`;
    const best = ranked[0],
        shown = ranked.slice(0, state.topN),
        pinned = all.filter((x) => state.pins.includes(x.p.id) && !shown.some((y) => y.p.id === x.p.id));
    return `<div class="result-toolbar"><h2>Ваши варианты <span class="count-tag">${ranked.length}</span></h2><select class="select sort-select" name="sort" aria-label="Сортировка"><option value="cash" ${state.sort === 'cash' ? 'selected' : ''}>Меньше внести сейчас</option><option value="economic" ${state.sort === 'economic' ? 'selected' : ''}>Меньше расходов</option></select></div><div class="recommended-card"><div><span class="recommended-eyebrow">${icon('sparkles', 17)} ${state.sort === 'cash' ? 'Минимальный взнос в модели' : 'Меньше расходов в модели'}</span><h3>${esc(best.p.provider)} <span>· ${esc(best.p.plan)}</span></h3><p>${state.newCard ? 'Стоимость выпуска включена' : 'Для уже оформленной карты'}</p></div><div class="recommended-price"><strong>${rub(state.sort === 'cash' ? best.r.cashTotalKop : best.r.economicCostKop)}</strong><small>${state.sort === 'cash' ? 'всего новых денег' : 'расход с учётом остатков'}</small></div></div><div class="funding-list">${shown.map((x, i) => fundingRow(x, i + 1)).join('')}</div>${pinned.length ? `<div class="pinned-heading">${icon('pin', 16)} Всегда под рукой · закреплённые</div><div class="funding-list">${pinned.map((x) => fundingRow(x, ranked.findIndex((y) => y.p.id === x.p.id) + 1)).join('')}</div>` : ''}<div class="comparison-foot"><span>Закрепление не меняет место в рейтинге.</span><div class="segmented compact"><button data-action="top-n" data-value="5" class="${state.topN === 5 ? 'active' : ''}">Топ-5</button><button data-action="top-n" data-value="10" class="${state.topN === 10 ? 'active' : ''}">Топ-10</button></div></div><div class="flow-preview panel"><div class="section-head"><h3>Куда пойдут деньги</h3><button class="text-button" data-action="topup-details" data-id="${best.p.id}">Полный расчёт</button></div><div class="money-flow"><div><span class="flow-symbol">${icon('bank', 21)}</span><small>Из вашего банка</small><strong>${rub(best.r.bankTotalKop)}</strong></div><span class="flow-connector"></span><div><span class="flow-symbol">${icon('wallet', 21)}</span><small>На карту</small><strong>${usd(best.r.cardCreditCents)}</strong></div><span class="flow-connector"></span><div><span class="flow-symbol green">${icon('check', 21)}</span><small>Оплата сервиса</small><strong>${usd(best.r.invoiceCents)}</strong></div></div>${best.r.issueSeparateRubKop > 0 ? `<p class="field-hint">Выпуск оплачивается отдельно: ${rub(best.r.issueSeparateRubKop)}.</p>` : ''}</div>`;
}
function fundingRow({ p, r, filtered }, rank) {
    const tax = r.estimatedTax?.region;
    const taxLabel = r.estimatedTax?.label ?? (tax ? `${tax.name} · налог ${fmt(tax.rate)}%` : 'До налога · ставка неизвестна');
    const fx = r.conversion;
    const conversion = fx ? `<span>${fx.kind === 'estimate' ? 'Эквивалент ≈ ' : ''}${esc(localMoney(fx.gross, fx.currency))} → ≈ ${usd(r.invoiceCents)}</span>` : '';
    if (r.status === 'unavailable' || filtered)
        return `<article class="funding-row panel unavailable">${badge(p)}<div class="funding-name"><strong>${esc(p.provider)}</strong><p>${esc(filtered ? 'Поддержка оплаты телефоном не подтверждена' : r.failureReason)}</p></div><button class="icon-btn pinned" data-action="pin" data-id="${p.id}" aria-label="Открепить ${esc(p.provider)}">${icon('pin')}</button></article>`;
    return `<article class="funding-row panel"><div class="funding-provider">${badge(p)}<div><h3>${esc(p.provider)} <small>#${rank}</small></h3><span>${esc(p.plan)}</span>${r.estimatedTax ? `<span>${esc(taxLabel)}</span>` : ''}${conversion}${r.minApplied ? '<small class="min-label">Применён минимум</small>' : ''}</div></div><div class="funding-number"><small>Спишется из банка</small><strong>${rub(r.bankTotalKop)}</strong>${r.issueSeparateRubKop > 0 ? `<span>+ ${rub(r.issueSeparateRubKop)} выпуск</span>` : `<span>все комиссии пополнения</span>`}</div><div class="funding-number field-value"><small>Введите в форме</small><strong>${rub(r.fieldRubKop)}</strong><span>остаток карты ${usd(r.cardRemainderCents)}</span></div><div class="funding-actions"><button class="icon-btn ${state.pins.includes(p.id) ? 'pinned' : ''}" data-action="pin" data-id="${p.id}" aria-label="${state.pins.includes(p.id) ? 'Открепить' : 'Закрепить'} ${esc(p.provider)}">${icon('pin', 17)}</button><button class="text-button" data-action="topup-details" data-id="${p.id}">Как рассчитано</button></div></article>`;
}
function subscriptions() {
    return `${pageHeading('КАЛЬКУЛЯТОР ПОДПИСОК', 'Все подписки. Один понятный бюджет.', 'Добавьте сервисы и посмотрите, как меняется стоимость карты со временем.', `<button class="btn btn-secondary" data-action="save">${icon('save', 18)} Сохранить</button>`)}<div class="basket-layout"><aside><div class="panel basket-panel"><div class="section-head"><h2>Мой набор</h2><span class="count-tag">${state.basket.length}</span></div><div class="basket-items">${state.basket.map((s, i) => `<div class="basket-item"><div class="basket-item-head"><span class="service-avatar service-${i % 4}">${esc(s.name.slice(0, 1).toUpperCase())}</span><input data-basket="${esc(s.id)}" name="name" value="${esc(s.name)}" aria-label="Название подписки ${i + 1}"><button class="icon-btn" data-action="remove-sub" data-id="${esc(s.id)}" aria-label="Удалить ${esc(s.name)}">${icon('close', 16)}</button></div><div class="basket-item-fields"><label class="field"><span>Сумма, $</span><input class="field-input" data-basket="${esc(s.id)}" name="amount" type="number" min="0" step="0.01" value="${esc(s.amount)}"></label><label class="field"><span>Период</span><select class="select" data-basket="${esc(s.id)}" name="period"><option value="monthly" ${s.period === 'monthly' ? 'selected' : ''}>Месяц</option><option value="yearly" ${s.period === 'yearly' ? 'selected' : ''}>Год</option></select></label></div><label class="basket-count">Платежей на эту сумму <input type="number" min="1" max="1000" data-basket="${esc(s.id)}" name="count" value="${s.count}"></label></div>`).join('')}</div><button class="btn btn-dashed btn-full" data-action="add-sub">${icon('plus', 17)} Добавить подписку</button><div class="basket-total"><span>В среднем в месяц</span><strong>${usd(basketMonthly())}</strong></div><label class="check-line"><input type="checkbox" name="basketNew" ${state.basketNew ? 'checked' : ''}> Учесть выпуск новой карты</label><label class="check-line"><input type="checkbox" name="usePromo" ${state.usePromo ? 'checked' : ''}> Применить промокод Алтын</label><details class="advanced"><summary>Допущения и начало ${icon('chevron', 15)}</summary><label class="field"><span>Дата начала</span><input class="field-input" name="startDate" type="date" value="${esc(state.startDate)}"></label><label class="check-line"><input type="checkbox" name="renewalAssumption" ${state.renewalAssumption ? 'checked' : ''}> Перевыпуск по цене выпуска</label><p class="field-hint">Для карт с известным сроком. Будущая цена — допущение.</p></details></div><div class="basket-presets"><span>Попробовать сценарий</span>${[25, 100, 200, 500].map((v) => `<button class="chip" data-action="basket-preset" data-value="${v}">$${v}</button>`).join('')}</div></aside><section id="subscription-results">${subscriptionResults()}</section></div>`;
}
function basketMonthly() {
    return Math.round(
        state.basket.reduce((sum, s) => sum + number(s.amount) * (s.period === 'yearly' ? 1 / 12 : 1), 0) *
            100,
    );
}
function getHorizons() {
    return PROVIDERS.map((p) => ({
        p,
        r: simulateHorizon(p, {
            subscriptions: state.basket,
            months: Number(state.years) * 12,
            startDate: state.startDate,
            newCard: state.basketNew,
            method: 'sbp',
            renewalAssumption: state.renewalAssumption,
            issueRubOverride: issueOverride(p),
        }),
    }));
}
function subscriptionResults() {
    const models = getHorizons();
    lastHorizons = models;
    if (!models.length) return '<div class="empty-state panel">Нет доступных карт для расчёта.</div>';
    const selected = models.find((x) => x.p.id === state.selectedHorizon) || models[0],
        { p, r } = selected;
    const valid = models
        .filter((x) => x.r.status !== 'unavailable')
        .sort((a, b) => {
            const ac = a.r.coverageMonths === a.r.requestedMonths,
                bc = b.r.coverageMonths === b.r.requestedMonths;
            return bc - ac || a.r.averageCashKop - b.r.averageCashKop;
        });
    return `<div class="result-toolbar horizon-toolbar"><div class="segmented"><button data-action="years" data-value="1" class="${state.years === 1 ? 'active' : ''}">1 год</button><button data-action="years" data-value="3" class="${state.years === 3 ? 'active' : ''}">3 года</button><button data-action="years" data-value="5" class="${state.years === 5 ? 'active' : ''}">5 лет</button></div><span class="muted small">Курс зафиксирован для сравнения</span></div><div class="horizon-selected"><span>Расчёт для карты</span><select class="select" name="selectedHorizon">${PROVIDERS.map((c) => `<option value="${c.id}" ${p.id === c.id ? 'selected' : ''}>${esc(c.provider)} · ${esc(c.plan)}</option>`).join('')}</select></div>${r.status === 'unavailable' ? `<div class="empty-state panel"><h3>Проверьте параметры</h3><p>${esc(r.failureReason)}</p></div>` : `<div class="stat-grid"><article class="stat-card"><span>Первый месяц</span><strong>${rub(r.firstMonthKop)}</strong><small>${state.basketNew ? 'Включая выпуск карты' : 'Карта уже оформлена'}</small></article><article class="stat-card"><span>Второй месяц</span><strong>${rub(r.secondMonthKop)}</strong><small>Платежи и обслуживание</small></article><article class="stat-card stat-blue"><span>В среднем / месяц</span><strong>${rub(r.averageCashKop)}</strong><small>За ${r.coverageMonths} рассчитанных мес.</small></article></div>${r.status === 'incomplete' ? `<div class="notice amber">${icon('info', 21)}<div><strong>Рассчитана часть горизонта: ${r.coverageMonths} из ${r.requestedMonths} месяцев</strong><p>Нужно уточнить срок карты или стоимость перевыпуска. Неполная сумма не считается итогом за ${state.years} ${state.years === 1 ? 'год' : 'лет'}.</p></div></div>` : ''}<div class="panel timeline-panel"><div class="section-head"><div><div class="eyebrow">ВАША КАРТА ВО ВРЕМЕНИ</div><h2>Что и когда оплачиваем</h2></div><span class="total-chip">${r.status === 'incomplete' ? 'Известная часть' : 'Всего'} <b>${rub(r.totalCashKop)}</b></span></div>${timeline(p, r)}<div class="timeline-month-detail" id="timeline-month-detail">${monthDetail(r)}</div></div>`}<div class="section-head compare-heading"><h2>А если выбрать другую карту?</h2><span class="muted small">${valid.length} тарифов</span></div><div class="horizon-list panel">${valid.map((x) => `<button class="horizon-row ${p.id === x.p.id ? 'active' : ''}" data-action="select-horizon" data-id="${x.p.id}">${badge(x.p)}<span class="horizon-provider"><strong>${esc(x.p.provider)}</strong><small>${esc(x.p.plan)}</small></span><span class="horizon-coverage ${x.r.status === 'incomplete' ? 'partial' : ''}">${x.r.coverageMonths} из ${x.r.requestedMonths} мес.</span><span class="horizon-cost"><strong>${rub(x.r.averageCashKop)}</strong><small>в среднем / месяц</small></span><span class="radio-indicator"></span></button>`).join('')}</div><p class="comparison-foot">Неполные горизонты показываем отдельно. Будущие курсы и тарифы не прогнозируем.</p>`;
}
function timeline(p, r) {
    const maxValue = Math.max(1, ...r.months.map((m) => m.cashKop));
    const cols = Number(state.years) * 12;
    const barCount = Math.min(cols, 60);
    const labelsCount = state.years === 1 ? 6 : state.years * 2;
    const relevant = r.events.filter((e) =>
        ['issue', 'renewal', 'expiry', 'unknown', 'maintenance'].includes(e.type),
    );
    return `<div class="timeline-chart" style="--columns:${barCount}">${Array.from(
        { length: barCount },
        (_, i) => {
            const row = r.months[i];
            return `<button class="timeline-bar ${i === Number(state.timelineIndex) ? 'selected' : ''} ${!row ? 'unknown' : ''}" data-action="timeline" data-value="${i}" aria-label="Месяц ${i + 1}: ${row ? rub(row.cashKop) : 'нет данных'}" style="--height:${row ? Math.max(12, Math.round((row.cashKop / maxValue) * 100)) : 30}%"><span>${i === 0 ? 'Выпуск' : relevant.some((e) => e.month === i && e.type === 'renewal') ? 'Перевыпуск' : ''}</span><i></i></button>`;
        },
    ).join('')}</div><div class="timeline-dates">${Array.from({ length: labelsCount }, (_, i) => {
        const m = Math.floor((i * (cols - 1)) / (labelsCount - 1));
        const d = new Date(`${state.startDate}T12:00:00Z`);
        d.setUTCMonth(d.getUTCMonth() + m);
        return `<span>${new Intl.DateTimeFormat('ru-RU', { month: 'short', year: state.years > 1 ? '2-digit' : undefined, timeZone: 'UTC' }).format(d)}</span>`;
    }).join('')}</div><div class="timeline-events">${relevant
        .slice(0, 5)
        .map(
            (e) =>
                `<button class="event-pill ${e.type === 'unknown' || e.type === 'expiry' ? 'event-unknown' : ''}" data-action="event" data-id="${p.id}" data-value="${e.month}" data-type="${e.type}">${icon(e.type === 'issue' ? 'card' : e.type === 'renewal' ? 'calendar' : 'info', 15)}<span>${esc(e.label)}</span><small>${e.month + 1}-й мес.</small></button>`,
        )
        .join('')}</div>`;
}
function monthDetail(r) {
    const i = Math.min(Number(state.timelineIndex) || 0, r.requestedMonths - 1),
        m = r.months[i];
    if (!m)
        return `<span>${icon('info', 17)} Месяц ${i + 1}: нет данных о сроке карты или перевыпуске.</span>`;
    return `<div><strong>Месяц ${i + 1}</strong><span>${m.purchaseCount} ${plural(m.purchaseCount, 'платёж', 'платежа', 'платежей')}</span></div><div><small>Подписки</small><strong>${usd(m.purchaseCents)}</strong></div><div><small>Комиссии карты</small><strong>${usd(m.purchaseFeeCents + m.maintenanceCents)}</strong></div><div><small>Нужно внести</small><strong>${rub(m.cashKop)}</strong></div>`;
}
function openModal(title, html) {
    const d = document.getElementById('detail-dialog');
    d.innerHTML = `<div class="dialog-header"><div><span class="eyebrow">ВСЕ РАСХОДЫ НА ВИДУ</span><h2 id="dialog-title">${esc(title)}</h2></div><button class="icon-btn" data-action="close-modal" aria-label="Закрыть">${icon('close', 22)}</button></div><div class="dialog-body">${html}</div>`;
    if (!d.open) d.showModal();
    d.scrollTop = 0;
}
function details(p, r) {
    openModal(
        `${p.provider} · ${p.plan}`,
        `<div class="detail-card-heading">${cardArt(p)}<div><span class="tag">Расчётный сценарий</span><p>${esc(r.rateTitle)} ${fmt(r.nominalRate || p.rate)} ₽/$</p><button class="text-button" data-action="provider" data-id="${p.id}">Условия карты</button></div></div><div class="detail-total"><span>Всего новых денег</span><strong>${rub(r.cashTotalKop)}</strong><small>${r.newCard ? 'Выпуск карты включён' : 'Для уже выпущенной карты'}</small></div><div class="detail-entry"><div><span>Введите в форме</span><strong>${rub(r.fieldRubKop)}</strong></div><button class="icon-btn" data-action="copy" data-value="${r.fieldRubKop / 100}" aria-label="Скопировать сумму">${icon('copy', 18)}</button></div><div class="calculation-steps">${r.steps.map((s, i) => `<div class="calculation-step ${s.label === 'Спишется из банка' ? 'important' : ''}"><span class="step-dot"></span><div><strong>${esc(s.label)}</strong><p>${esc(s.detail)}</p></div><b>${esc(s.value)}</b></div>`).join('')}</div><div class="notice blue">${icon('wallet', 21)}<div><strong>После оплаты останется</strong><p>${usd(r.cardRemainderCents)} на карте · ${usd(r.walletRemainderCents)} на счёте. Эти деньги не считаются комиссией.</p></div></div><details class="source-details"><summary>Источники и допущения ${icon('chevron', 16)}</summary><ul>${r.notes.map((n) => `<li>${esc(n)}</li>`).join('')}</ul><a href="${esc(p.sourceUrl)}" target="_blank" rel="noopener noreferrer">${esc(p.sourceLabel)} · ${esc(p.dateLabel)}</a></details><button class="btn btn-primary btn-full" data-action="affiliate" data-id="${p.id}">Перейти к оформлению</button><p class="field-hint center">Партнёрская ссылка не влияет на позицию в сравнении</p>`,
    );
}
function showProvider(id) {
    const p = PROVIDERS.find((p) => p.id === id);
    if (!p) return;
    openModal(
        `${p.provider} · ${p.plan}`,
        `<div class="provider-detail-art">${cardArt(p)}</div><div class="provider-facts">${[
            ['Выпуск', p.issueRub ? `${fmt(p.issueRub)} ₽` : usd(p.issueUsd * 100)],
            [
                'Обслуживание',
                p.maintenanceRub ? `${fmt(p.maintenanceRub)} ₽` : p.freeActiveFirstYear
                    ? 'Первый активный год бесплатно'
                    : p.monthlyUsd
                      ? `${usd(p.monthlyUsd * 100)} / месяц`
                      : 'Без ежемесячной платы',
            ],
            ['За покупку', p.purchasePercent ? `${fmt(p.purchasePercent)}%` : usd(p.purchaseFeeUsd * 100)],
            ['Курс сценария', `${fmt(p.rate)} ₽/$${p.rateLabel ? ` · ${esc(p.rateLabel)}` : ''}`],
            [
                'Оплата телефоном',
                p.walletSupport === true
                    ? 'Apple Pay / Google Pay'
                    : p.walletSupport === false
                      ? 'Не предусмотрена'
                      : 'Не подтверждена',
            ],
            ['Срок карты', p.lifeMonths ? `${p.lifeMonths} месяцев` : 'Требует уточнения'],
            ['Страна выпуска', p.country || 'Требует уточнения'],
            ['Минимум перевода', p.minTransferUsd ? usd(p.minTransferUsd * 100) : 'Требует уточнения'],
        ]
            .map(([k, v]) => `<div><span>${k}</span><strong>${v}</strong></div>`)
            .join(
                '',
            )}</div>${p.promoIssueRub ? `<div class="notice blue">${icon('receipt', 20)}<div><strong>${esc(p.promoCode)} · выпуск ${fmt(p.promoIssueRub)} ₽</strong><p>Применён на скриншоте от 03.12.2026. Доступность промокода сейчас не подтверждена.</p></div></div>` : ''}<h3>Что учтено в модели</h3><ul class="notes-list">${p.notes.map((n) => `<li>${esc(n)}</li>`).join('')}</ul><a class="source-link" href="${esc(p.sourceUrl)}" target="_blank" rel="noopener noreferrer">Открыть источник условий</a><button class="btn btn-primary btn-full" data-action="use-card" data-id="${p.id}">Рассчитать мой платёж</button>`,
    );
}
function methodology() {
    openModal(
        'Как устроено сравнение',
        `<div class="method-grid"><section><span>${icon('calculator', 24)}</span><h3>Считаем весь путь денег</h3><p>Итог счёта, комиссия покупки, обслуживание, перевод на карту, конвертация и пополнение. Выпуск добавляем один раз.</p></section><section><span>${icon('wallet', 24)}</span><h3>Разделяем взнос и расходы</h3><p>Минимальное пополнение может оставить деньги на карте. Остаток остаётся вашим и переносится на следующий месяц.</p></section><section><span>${icon('calendar', 24)}</span><h3>Учитываем время</h3><p>На горизонте 1, 3 и 5 лет учитываем известный срок карты, обслуживание и перевыпуск. Неизвестные периоды помечаем отдельно.</p></section><section><span>${icon('shield', 24)}</span><h3>Показываем границы данных</h3><p>Это интерактивный макет на ваших исторических тарифах. Курс на дату будущей оплаты неизвестен. Отсутствие комиссии в источнике не означает нулевую комиссию.</p></section></div><div class="notice blue">${icon('info', 21)}<div><strong>Сервис помогает сравнить, но не принимает платежи</strong><p>Реальные условия проверяются у провайдера. Расчёт не гарантирует приём карты конкретным магазином.</p></div></div><h3>Партнёрские переходы</h3><p>В рабочей версии переходы будут выполняться по реферальным ссылкам владельца. Вознаграждение не меняет сортировку и расчёты. В макете ссылки для покупки ещё не подключены.</p>`,
    );
}
function sources() {
    openModal(
        'Откуда взяты данные',
        `<p class="dialog-intro">Для каждой карты указаны источник и дата проверки. Для ряда карт используются исторические курсы. Фактический курс уточните перед оплатой.</p><div class="source-provider-list">${PROVIDERS.map((p) => `<div class="source-provider">${badge(p)}<div><h3>${esc(p.provider)} · ${esc(p.plan)}</h3><p>${esc(p.dateLabel)} · ${esc(p.sourceLabel)}</p><ul>${p.notes.map((n) => `<li>${esc(n)}</li>`).join('')}</ul><a href="${esc(p.sourceUrl)}" target="_blank" rel="noopener noreferrer">Проверить условия у провайдера</a>${p.referenceUrl ? ` · <a href="${esc(p.referenceUrl)}" target="_blank" rel="noopener noreferrer">Комиссии в FAQ</a>` : ''}${p.rulesUrl ? ` · <a href="${esc(p.rulesUrl)}" target="_blank" rel="noopener noreferrer">Правила подписок</a>` : ''}${p.rateSourceUrl ? ` · <a href="${esc(p.rateSourceUrl)}" target="_blank" rel="noopener noreferrer">Курс ЦБ</a>` : ''}</div></div>`).join('')}</div><p class="field-hint">Совместимость входящих выплат раскрыта отдельно в разделе «Получать деньги».</p>`,
    );
}
function affiliate(id) {
    const p = PROVIDERS.find((x) => x.id === id),
        link = AFFILIATE_LINKS[id]?.issue_card;
    if (link && /^https:\/\//.test(link)) {
        window.open(link, '_blank', 'noopener,noreferrer');
        return;
    }
    openModal(
        'Переход к оформлению',
        `<div class="choice-confirmation">${icon('check', 38)}<h3>${esc(p?.provider || 'Сервис')} · ${esc(p?.plan || '')}</h3><p>Вы можете изучить расчёт и сохранить сценарий. Переход к покупке появится после подключения партнёрской ссылки владельца.</p><button class="btn btn-primary" data-action="save-close">Сохранить мой выбор</button></div>`,
    );
}
function snapshot() {
    return {
        ...state,
        savedAt: new Date().toISOString(),
        title:
            state.page === 'subscriptions'
                ? `Подписки ${usd(basketMonthly())} / мес.`
                : state.page === 'topup'
                  ? `Оплата ${usd(Math.round(number(state.amount) * 100))}`
                  : `Бюджет ${usd(Math.round(number(state.quickAmount) * 100))} / мес.`,
    };
}
function saveScenario() {
    let list = [];
    try {
        list = JSON.parse(localStorage.getItem('payment-scenarios') || '[]');
    } catch {}
    list.unshift(snapshot());
    try {
        localStorage.setItem('payment-scenarios', JSON.stringify(list.slice(0, 12)));
        toast('Сценарий сохранён в этом браузере');
    } catch {
        toast('В браузере недоступно сохранение');
    }
}
function saved() {
    let list = [];
    try {
        list = JSON.parse(localStorage.getItem('payment-scenarios') || '[]');
    } catch {}
    openModal(
        'Мои сценарии',
        list.length
            ? `<div class="saved-list">${list.map((s, i) => `<button class="saved-scenario" data-action="restore" data-value="${i}">${icon('save', 22)}<span><strong>${esc(s.title)}</strong><small>${new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long' }).format(new Date(s.savedAt))} · ${esc(labels[s.page] || 'Обзор')}</small></span></button>`).join('')}</div>`
            : `<div class="empty-state">${icon('save', 35)}<h3>Здесь будут ваши расчёты</h3><p>Сохраните текущий сценарий, чтобы вернуться к нему позже.</p><button class="btn btn-primary" data-action="save-close">Сохранить текущий</button></div>`,
    );
}
const ui = { icon, esc, rub, usd, navigate, toast, openModal, showProvider, save, render };
function render() {
    shell();
    const main = document.getElementById('main');
    main.className = `app-container page-${state.page}`;
    main.innerHTML =
        state.page === 'home'
            ? home()
            : state.page === 'topup'
              ? topup()
              : state.page === 'subscriptions'
                ? subscriptions()
                : renderExplore(state.page, state, ui);
    if (['receive', 'travel', 'cards', 'shops'].includes(state.page)) bindExplore(state.page, state, ui);
}
document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-action]');
    if (!el) return;
    const a = el.dataset.action,
        id = el.dataset.id,
        v = el.dataset.value;
    if (a === 'navigate') navigate(el.dataset.page);
    else if (a === 'menu') document.body.classList.toggle('nav-open');
    else if (a === 'methodology') methodology();
    else if (a === 'sources') sources();
    else if (a === 'provider') showProvider(id);
    else if (a === 'close-modal') document.getElementById('detail-dialog').close();
    else if (a === 'pin') {
        state.pins = state.pins.includes(id) ? state.pins.filter((x) => x !== id) : [...state.pins, id];
        save();
        render();
    } else if (a === 'save') saveScenario();
    else if (a === 'saved') saved();
    else if (a === 'save-close') {
        saveScenario();
        document.getElementById('detail-dialog').close();
    } else if (a === 'quick-preset') {
        state.quickAmount = Number(v);
        save();
        render();
    } else if (a === 'many-payments') {
        state.quickCount = Number(state.quickCount) === 100 ? 3 : 100;
        save();
        render();
    } else if (a === 'quick-sbp') {
        state.quickMethod = 'sbp';
        save();
        render();
    } else if (a === 'quick-details') {
        const x = quickModels().find((x) => x.p.id === id);
        if (x) details(x.p, x.r.months[0].result);
    } else if (a === 'topup-details') {
        const x = lastResults.find((x) => x.p.id === id);
        if (x) details(x.p, x.r);
    } else if (a === 'amount') {
        state.productSlug = null;
        state.amount = v;
        state.currency = 'USD';
        save();
        render();
    } else if (a === 'devin') {
        state.productSlug = null;
        state.amount = '20';
        state.currency = 'USD';
        state.taxMode = 'add';
        state.taxRegion = '';
        state.taxPercent = '9';
        state.purchaseCount = 1;
        save();
        render();
    } else if (a === 'tax-mode') {
        if (state.taxMode !== v) {
            if (state.currency !== 'USD') state.amount = '';
            state.currency = 'USD';
            state.taxRegion = '';
            state.taxPercent = '';
        }
        state.taxMode = v;
        save();
        render();
    } else if (a === 'new-card') {
        state.newCard = v === 'true';
        save();
        render();
    } else if (a === 'top-n') {
        state.topN = Number(v);
        save();
        render();
    } else if (a === 'add-sub') {
        state.basket.push({
            id: `s${Date.now()}`,
            name: 'Новый сервис',
            amount: '10',
            period: 'monthly',
            count: 1,
        });
        save();
        render();
    } else if (a === 'remove-sub') {
        state.basket = state.basket.filter((s) => s.id !== id);
        save();
        render();
    } else if (a === 'basket-preset') {
        state.basket = [{ id: 's1', name: 'Мои подписки', amount: v, period: 'monthly', count: 1 }];
        save();
        render();
    } else if (a === 'years') {
        state.years = Number(v);
        state.timelineIndex = 0;
        save();
        render();
    } else if (a === 'select-horizon') {
        state.selectedHorizon = id;
        state.timelineIndex = 0;
        save();
        render();
    } else if (a === 'timeline') {
        state.timelineIndex = Number(v);
        save();
        const x = lastHorizons.find((x) => x.p.id === state.selectedHorizon) || lastHorizons[0];
        document.getElementById('timeline-month-detail').innerHTML = monthDetail(x.r);
        document
            .querySelectorAll('.timeline-bar')
            .forEach((b) => b.classList.toggle('selected', Number(b.dataset.value) === Number(v)));
    } else if (a === 'event') {
        const x = lastHorizons.find((x) => x.p.id === id),
            ev = x?.r.events.find((t) => t.month === Number(v) && t.type === el.dataset.type);
        if (ev)
            openModal(
                ev.label,
                `<p class="dialog-intro">${esc(ev.detail)}</p><div class="detail-total"><span>Месяц ${ev.month + 1}</span><strong>${ev.amountKop == null ? 'Нужно уточнить' : rub(ev.amountKop)}</strong></div>`,
            );
    } else if (a === 'affiliate') affiliate(id);
    else if (a === 'copy') {
        navigator.clipboard
            ?.writeText(v)
            .then(() => toast('Сумма скопирована'))
            .catch(() => toast(`Сумма для ввода: ${v}`));
    } else if (a === 'use-card') {
        if (!state.pins.includes(id)) state.pins.push(id);
        state.balanceCard = id;
        document.getElementById('detail-dialog').close();
        navigate('topup');
    } else if (a === 'restore') {
        let list = [];
        try {
            list = JSON.parse(localStorage.getItem('payment-scenarios') || '[]');
        } catch {}
        if (list[Number(v)]) {
            Object.assign(state, { productSlug: null }, list[Number(v)]);
            document.getElementById('detail-dialog').close();
            navigate(state.page);
            toast('Сценарий восстановлен');
        }
    } else if (a === 'feedback')
        openModal(
            'Какой сервис добавить?',
            `<form id="suggest-form"><label class="field"><span>Название сервиса</span><input class="field-input" name="suggestName" required placeholder="Например, ваша зарубежная карта"></label><label class="field"><span>Ссылка на условия</span><input class="field-input" name="suggestUrl" type="url" placeholder="https://"></label><button class="btn btn-primary btn-full" type="submit">Сохранить предложение</button><p class="field-hint">В макете предложение сохраняется только в этом браузере.</p></form>`,
        );
});
document.addEventListener('change', (e) => {
    const el = e.target;
    if (el.closest('[data-explore-page]') || el.dataset.exploreField || el.closest('[data-explore-form]'))
        return;
    if (el.dataset.basket) {
        const s = state.basket.find((s) => s.id === el.dataset.basket);
        if (s) {
            s[el.name] = el.name === 'count' ? Math.max(1, Math.floor(number(el.value))) : el.value;
            save();
            render();
        }
        return;
    }
    const key = el.name;
    if (!key) return;
    if (key === 'amount' || key === 'currency') state.productSlug = null;
    if (key === 'currency') {
        state.currency = el.value;
        state.amount = '';
    } else if (key === 'taxRegion') {
        state.taxRegion = el.value;
        state.taxPercent = '';
    } else if (key === 'cardBalance' || key === 'walletBalance') {
        state.balances[state.balanceCard] ??= {};
        state.balances[state.balanceCard][key === 'cardBalance' ? 'card' : 'wallet'] = el.value;
    } else if (Object.hasOwn(state, key)) {
        state[key] =
            el.type === 'checkbox'
                ? el.checked
                : ['quickAmount', 'quickCount', 'purchaseCount'].includes(key)
                  ? number(el.value)
                  : el.value;
    } else return;
    save();
    render();
});
document.addEventListener('submit', (e) => {
    if (['quick-form', 'topup-form'].includes(e.target.id)) {
        e.preventDefault();
        save();
        render();
        document
            .getElementById(e.target.id === 'quick-form' ? 'home-results' : 'topup-results')
            ?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    if (e.target.id === 'suggest-form') {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(e.target));
        try {
            const list = JSON.parse(localStorage.getItem('payment-suggestions') || '[]');
            list.push(data);
            localStorage.setItem('payment-suggestions', JSON.stringify(list));
            toast('Предложение сохранено в этом браузере');
        } catch {
            toast('Не удалось сохранить предложение');
        }
        document.getElementById('detail-dialog').close();
    }
});
document.getElementById('detail-dialog').addEventListener('click', (e) => {
    if (e.target === e.currentTarget) e.currentTarget.close();
});
window.addEventListener('hashchange', () => {
    const p = location.hash.slice(1);
    if (Object.hasOwn(labels, p)) {
        state.page = p;
        render();
    }
});
render();
