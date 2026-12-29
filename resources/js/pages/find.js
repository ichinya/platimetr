import '../../css/find.css';
import { matches, serviceIcon } from '../catalog.js';
import { readScenarios, scenarioKey } from '../scenarios.js';
import { esc } from '../escape.js';
import { affiliateLink, cardLinks, sourceLink } from './affiliate-links.js';
import { rub, usd } from '../pricing/money.js';
import { billingInvoice, invoiceCents, localMoney } from '../pricing/engine.js';
import {
    cardOffers, cardsByVerification, cardUrl, exchangeRates, invoiceCurrencies, nextPayment, updateVerificationQuery, verificationOptions,
} from '../cards/providers.js';
import { mountRenewals, planPeriods } from '../pricing/renewals.js';
import {
    taxFields as taxControls,
    taxHint,
    taxRegionByCode,
    taxPathSegment,
} from '../pricing/taxes.js';
import {
    storeListing,
    merchantOffers,
    matchesPlanAmount,
    bolotoDate,
    bolotoRenewals,
    cardFeePercent,
    cryptoDiscountPercent,
    serviceFeePercent,
} from '../merchants/offers.js';

const main = document.getElementById('main');
const dialog = document.getElementById('calculation-dialog');
const catalog = JSON.parse(main.dataset.catalog);
const planPages = JSON.parse(main.dataset.planPages);
const extras = document.getElementById('page-extras');
const planSections = new Map([...document.querySelectorAll('template[data-plan-path]')].map(t => [t.dataset.planPath, t.content]));
if (planPages[main.dataset.plan] && extras.firstElementChild) {
    planSections.set(planPages[main.dataset.plan].path, extras.firstElementChild.cloneNode(true));
}
const relatedOffers = JSON.parse(main.dataset.related ?? '{}');
const query = new URLSearchParams(location.search);
const custom = { slug: 'custom', name: 'Ваш сервис', mark: '+', plans: [] };
const products = new Map(catalog.map((item) => [item.slug, item]));
products.set('custom', custom);
const key = main.dataset.service || (query.get('product') === 'custom' ? 'custom' : null);
const state = {
    product: products.get(key),
    plan: null,
    amount: '',
    currency: 'USD',
    excludeIssue: false,
    verification: ['with', 'without'].includes(query.get('verification')) ? query.get('verification') : 'all',
    tax: 'included',
    taxValue: '',
    customName: (query.get('q') || '').trim().slice(0, 100),
    screen: 'amount',
};

function selectPlan(id, tax = '', taxValue = '') {
    state.plan = state.product?.plans.find((plan) => String(plan.id) === id) ?? null;
    state.currency = 'USD';
    state.amount = state.plan?.amount ?? '';
    if (tax && state.amount !== '0.00') {
        state.tax = tax;
        state.taxValue = taxValue;
    } else {
        state.tax = state.amount ? 'estimate' : 'included';
        state.taxValue = '';
    }
}

function initialScreen() {
    if (!state.amount || (state.tax === 'US' && !state.taxValue)) return 'amount';
    try {
        return payment().total > 0 ? 'results' : 'amount';
    } catch {
        return 'amount';
    }
}

selectPlan(main.dataset.plan, main.dataset.tax, main.dataset.taxValue);
state.screen = initialScreen();

function updatePlanUrl() {
    if (!state.plan?.path) return;
    const segment = taxPathSegment(state.tax, state.taxValue);
    const url = new URL(location.href);
    url.pathname = state.plan.path + (segment ? '/' + segment : '');
    for (const param of ['example', 'product', 'tariff', 'plan', 'q', 'tax']) url.searchParams.delete(param);
    if (url.href !== location.href) history.replaceState(null, '', url);
}

function product() {
    const name = state.product === custom && state.customName ? state.customName : state.product.name;
    return {
        name,
        mark: state.product.mark,
        plan: state.plan?.name ?? '',
        period: state.plan?.period ?? 'период счёта',
        note: state.tax === 'included'
            ? 'Выберите валюту и введите итоговую сумму с налогом.'
            : state.plan?.note || 'Укажите цену тарифа в USD до налога.',
    };
}

function sourceLine() {
    const plan = state.plan;
    if (!plan) return '';
    const link = sourceLink(plan.url, plan.source) || esc(plan.source);

    return `<p class="field-note source-line">Источник — ${link}${plan.verified ? ' · Проверено ' + esc(plan.verified) : ''}</p>`;
}

function planSelector() {
    if (!state.plan || state.product.plans.length < 2) return '';
    const options = state.product.plans.map((plan) => {
        const suffix = ` (${plan.period})`;
        const name = plan.name.endsWith(suffix) ? plan.name.slice(0, -suffix.length) : plan.name;
        const label = plan.legacyName ? `${name} (${plan.legacyName})` : name;
        return `<option value="${plan.id}" ${plan === state.plan ? 'selected' : ''}>${esc(label)} · ${esc(plan.period)}</option>`;
    });
    return `<label class="field-label" for="plan">Тариф</label><select id="plan">${options.join('')}</select>`;
}

const stepLine = () =>
    `<div class="step-line" aria-label="Этапы подбора"><a href="${esc(main.dataset.findUrl)}">Сервис</a>${state.product?.path ? `<span class="line" aria-hidden="true"></span><a href="${esc(state.product.path)}">${esc(state.product.name)}</a>` : ''}<span class="line" aria-hidden="true"></span><${state.screen === 'amount' ? 'b' : 'span'}>Сумма</${state.screen === 'amount' ? 'b' : 'span'}><span class="line" aria-hidden="true"></span><${state.screen === 'results' ? 'b' : 'span'}>Варианты</${state.screen === 'results' ? 'b' : 'span'}></div>`;

function chooseProduct(value) {
    const q = value.trim().slice(0, 100);
    if (!q) return;
    const [item] = matches(catalog, q);
    const path = item?.path ?? `${main.dataset.findUrl}?${new URLSearchParams({ product: 'custom', q })}`;
    location.replace(path);
}

function bindChooser() {
    const form = main.querySelector('#choose-product');
    const list = main.querySelector('.product-choices');
    const links = new Map([...list.children].map(link => [link.dataset.slug, link]));
    form.hidden = false;
    form.elements.q.addEventListener('input', event => {
        const items = matches(catalog, event.target.value);
        list.replaceChildren(...items.map(item => links.get(item.slug)));
        if (!items.length) list.textContent = 'Нет совпадений. Можно рассчитать оплату по своему счёту.';
    });
}

function taxFields() {
    const tax = state.tax;
    const { manual, options, unit, hint } = taxControls(tax, 'find');
    return `
        <label for="tax" class="field-label">Налог по адресу выставления счёта</label>
        <select id="tax">${options}</select>
        ${manual ? `<label class="field-label" for="tax-value">${tax === 'fixed' ? 'Налог из счёта' : 'Ставка из счёта'}</label><div class="amount-field"><input id="tax-value" inputmode="decimal" maxlength="12" value="${esc(state.taxValue)}" placeholder="Введите значение"><span>${unit}</span></div>` : ''}
        <p class="field-note">${hint}</p>
        <div class="tax-preview" aria-live="polite" id="tax-preview"></div>`;
}

function payment() {
    const region = taxRegionByCode(state.tax);
    const mode = ['included', 'estimate'].includes(state.tax)
        ? 'included'
        : state.tax === 'fixed' ? 'fixed' : 'add';
    const options = {
        amount: state.amount,
        currency: state.currency,
        taxMode: state.tax === 'estimate' ? 'estimate' : mode,
        taxPercent: state.taxValue,
        region,
        rates: exchangeRates,
        regionalPrices: matchesPlanAmount(state.plan, state.amount, state.currency)
            ? state.plan.regionalPrices : null,
    };
    const { total, base, gross, billed, conversion } = billingInvoice(options);
    if (total > 100000000) throw new Error('Итог должен быть не больше 1 000 000 USD.');
    let note = 'По вашим данным';
    if (state.tax === 'estimate') note = 'Цена тарифа до налога';
    else if (state.tax === 'included') note = 'Итог из счёта';
    else if (region) note = `${region.name} · ${region.rate.toLocaleString('ru-RU', { maximumFractionDigits: 4 })}%`;
    else if (mode === 'add') note = `По вашей ставке · ${state.taxValue.trim().replace('.', ',')}%`;
    const money = (value) => billed === 'USD' ? usd(value) : localMoney(value, billed);
    let breakdown = mode === 'included' ? note : `${note} · ${money(base)} + ${money(gross - base)} налога`;
    if (conversion?.kind === 'catalog') breakdown = `Местная цена · ${breakdown}`;
    if (conversion) {
        const label = conversion.kind === 'estimate' ? 'эквивалент ≈ ' : '';
        breakdown += ` · ${label}${localMoney(conversion.gross, conversion.currency)}`;
    }
    const summary = `${breakdown}${conversion ? ' → ≈ ' : ' · '}${usd(total)}`;
    return { total, options, summary, conversion };
}

function updatePreview() {
    const preview = document.getElementById('tax-preview');
    if (!preview) return;
    if (!state.amount || (document.getElementById('tax-value') && !state.taxValue.trim())) {
        preview.textContent = '';
        return;
    }
    try {
        const { total, summary } = payment();
        preview.textContent = total > 0 ? summary : '';
    } catch (error) {
        preview.textContent = error.message;
    }
}

function renderAmount() {
    const p = product();
    main.innerHTML = `
        <div class="question-panel">
            ${stepLine()}
            <div class="product-label">
                ${serviceIcon(state.product)}${esc(p.name)} ${esc(p.plan)}
            </div>
            ${amountContent(p)}
            <a class="back-link" style="margin:24px 12px 0" href="${esc(main.dataset.findUrl)}">Выбрать другой сервис</a>
        </div>`;
    updatePreview();
}

function amountContent(p) {
    if (state.plan?.amount === '0.00') {
        return `
            <h1>${esc(main.dataset.heading || `${p.name} ${p.plan} — оплата не требуется`)}</h1>
            <p class="lead">Этот тариф бесплатный. Чтобы сравнить способы оплаты, выберите платный тариф.</p>
            <div class="question-card">
                ${planSelector()}
                <strong>Стоимость — 0 USD</strong>
                ${productLink()}
                ${sourceLine()}
            </div>`;
    }

    const listing = storeListing(state.product.slug, state.plan);
    return `
            <h1>${esc(main.dataset.heading || 'Сколько стоит подписка?')}</h1>
            <p class="lead">Укажите цену до налога в USD или выберите «Итог из счёта» и валюту платежа.</p>
            <form id="amount-form" class="question-card" novalidate>
                ${planSelector()}
                <label class="field-label" for="amount">${state.tax === 'included' ? 'Итог из счёта сервиса' : 'Цена до добавления налога'}</label>
                <div class="amount-field">
                    <input id="amount" name="amount" inputmode="decimal" autocomplete="off" maxlength="12"
                           value="${esc(state.amount)}" placeholder="0,00" aria-describedby="amount-note amount-error">
                    ${state.tax === 'included' ? `<select id="currency" aria-label="Валюта счёта">${invoiceCurrencies(state.currency)}</select>` : '<span>USD</span>'}
                </div>
                <p class="field-note" id="amount-note">${esc(p.note)}</p>
                ${productLink()}
                ${sourceLine()}
                ${taxFields()}
                <p class="error" id="amount-error" role="alert"></p>
                <button class="primary full" type="submit">Показать варианты</button>
            </form>
            <p class="simple-note">${listing?.quote.receipt ? 'В сравнении есть чек «Болота» за месяц на своём аккаунте.' : 'Пополнение считаем через СБП. На следующем экране можно исключить стоимость выпуска карты.'}</p>`;
}

function getOffers() {
    const { options } = payment();
    const offers = cardOffers(state.product.slug, options, state.excludeIssue, cardsByVerification(state.verification), state.plan?.months);
    if (matchesPlanAmount(state.plan, state.amount, state.currency))
        offers.push(...merchantOffers(state.product.slug, state.plan));
    return offers.sort((a, b) => a.first - b.first);
}

function offerTax(calc) {
    if (!calc?.estimatedTax) return '';
    const { region, cents, label } = calc.estimatedTax;
    const total = usd(calc.invoiceCents);
    if (label) return `<p class="offer-tax"><strong>${total}</strong> · ${esc(label)}</p>`;
    if (!region) return `<p class="offer-tax unknown"><strong>${total} до налога</strong> · ставка неизвестна</p>`;
    const fx = calc.conversion;
    const amount = fx ? `${localMoney(fx.gross, fx.currency)} → ${total}` : total;
    const tax = fx?.kind === 'catalog' ? localMoney(fx.gross - fx.base, fx.currency) : usd(cents);
    return `<p class="offer-tax"><strong>≈ ${amount}</strong> · ${esc(region.name)} · налог ${region.rate.toLocaleString('ru-RU', { maximumFractionDigits: 4 })}% (+${tax})</p>`;
}

function shopDescription({ shop, listing }) {
    if (listing.access !== 'own') {
        return listing.months === 1
            ? `${listing.title} · 1 месяц. Уточните способ активации у продавца.`
            : `${listing.title}. Срок и способ активации уточните у продавца.`;
    }
    if (shop === 'boloto') return `${listing.title} · месяц на своём аккаунте.`;
    const { days, warning } = listing;
    const activation = days ? `На ваш аккаунт · ${days} дн.` : 'На ваш аккаунт.';
    return warning ? `${activation} ${warning}` : activation;
}

function cardIssueLabel(quote) {
    return quote.newCard ? 'С выпуском карты' : 'Без выпуска карты';
}

function cardIssuePrice({ calc, withIssue }) {
    if (withIssue.issuePriceKop == null) return 'Стоимость выпуска неизвестна';
    if (withIssue.issuePriceKop === 0) return 'Выпуск бесплатный';
    const price = withIssue.issueUsdCents
        ? `≈ ${rub(withIssue.issuePriceKop)} (${usd(withIssue.issueUsdCents)})`
        : rub(withIssue.issuePriceKop);
    return `${calc.newCard ? 'Из них за выпуск' : 'Стоимость выпуска'} <b>${price}</b>`;
}

function cardTotal(offer, beforeTax) {
    const year = offer.calc.annual;
    return `<div class="offer-total card-total">
        <strong>≈ ${rub(offer.first)}</strong>
        ${year ? `<small>За год · первый платёж ≈ ${rub(offer.calc.cashTotalKop)}</small>
            <small>Остаток к концу года ${usd(year.cardRemainderCents + year.walletRemainderCents)}</small>` : ''}
        <small>${cardIssueLabel(offer.calc)}${beforeTax ? ' · до налога' : ''}</small>
        <small class="offer-issue">${cardIssuePrice(offer)}</small>
        <button data-detail="${esc(offer.id)}">Из чего сумма</button>
    </div>`;
}

function productLink() {
    return affiliateLink(state.product.slug, 'Открыть ' + state.product.name);
}

function offerCard(o) {
    const receipt = o.listing?.quote.receipt;
    const estimatedSbp = !receipt && o.listing?.quote.sbpFee != null;
    const card = o.kind === 'card';
    const beforeTax = o.calc?.estimatedTax?.cents === null;
    const remainder = card && !o.calc.annual ? o.calc.cardRemainderCents + o.calc.walletRemainderCents : 0;
    const minimumLabel = o.calc?.minimumTransferAppliedCents
        ? `Минимальное пополнение карты ${usd(o.calc.minimumTransferAppliedCents)}. `
        : o.calc?.minApplied ? 'Учтено минимальное пополнение. ' : '';
    const text = card
        ? `${String(o.provider.rate).replace('.', ',')} ₽/$${o.provider.rateLabel ? ` · ${o.provider.rateLabel}` : ''}. ${minimumLabel}${remainder > 0 ? 'Остаток после оплаты ' + usd(remainder) + '.' : ''}${o.calc.requiresPhone ? ' Нужно подтвердить телефон для пополнения за день.' : ''}`
        : shopDescription(o);
    return `<article class="offer ${esc(o.shop ?? o.provider?.service ?? o.id)}">
        <div><div class="offer-heading"><span class="offer-mark">${esc(o.mark)}</span><div>
            <div class="offer-type">${card ? 'Оплата картой' : o.shop === 'boloto' ? 'Посредник в Telegram' : 'Посредник'}</div>
            <h2><a href="${esc(card ? cardUrl(o.provider, state.verification) : o.listing.path)}">${esc(o.name)} <span aria-hidden="true">→</span></a></h2>
        </div></div>${offerTax(o.calc)}${o.calc?.estimatedTax && o.provider?.taxEstimateNote ? `<p class="offer-copy">${esc(o.provider.taxEstimateNote)}</p>` : ''}<p class="offer-copy">${esc(text)}</p>
        ${o.calc?.conversionFeeCents ? `<p class="offer-copy">Включена комиссия за конвертацию ${usd(o.calc.conversionFeeCents)}.</p>` : ''}
        ${o.provider?.subscriptionWarning ? `<p class="offer-copy"><strong>${esc(o.provider.subscriptionWarning)}</strong></p>` : ''}
        ${o.provider?.verificationLabel ? `<p class="offer-copy">Верификация · ${esc(o.provider.verificationLabel)}</p>` : ''}
        ${card ? cardLinks(o.provider.service, 'Перейти в ' + o.provider.provider)
            : affiliateLink(o.shop, o.shop === 'boloto' ? 'Открыть бота в Telegram' : 'Перейти в магазин')}
        </div>
        ${card ? cardTotal(o, beforeTax) : `<div class="offer-total"><strong>${estimatedSbp ? '≈ ' : ''}${rub(o.first)}</strong>
            <small>${receipt ? 'по чеку СБП' : 'через СБП'}</small>
        </div>
        <div class="offer-bottom">
            <p class="offer-next">${o.next == null ? 'Цена продления неизвестна' : `Следующий период · <b>≈ ${rub(o.next)}</b>`}</p>
            <button data-detail="${esc(o.id)}">Из чего сумма</button>
        </div>`}
    </article>`;
}

function relatedListings() {
    const items = relatedOffers[state.plan?.id] ?? [];
    if (!items.length) return '';
    return `<section class="service-offers related-offers">
        <h2>Другие предложения по тарифу</h2>
        <p>Проверьте, на какой аккаунт оформляется подписка и на какой срок. Цены указаны по СБП.</p>
        <div class="plan-options">${items.map((item) => `<a class="plan-option" href="${esc(item.path)}">
            <span>${esc(item.title)}<small class="shop-note">${esc(item.merchant)} · ${esc(item.format)}</small></span>
            <strong>${item.estimated ? '≈ ' : ''}${rub(item.sbp)}</strong>
            <span class="shop-arrow" aria-hidden="true">→</span>
        </a>`).join('')}</div>
    </section>`;
}

function periodSelector() {
    const periods = planPeriods(state.product.plans, state.plan);
    if (periods.length < 2) return '';
    const tax = taxPathSegment(state.tax, state.taxValue);
    const links = periods.map((plan) => {
        const href = plan.path + (tax ? '/' + tax : '') + (state.verification === 'all' ? '' : '?verification=' + state.verification);
        return `<a href="${esc(href)}" ${plan === state.plan ? 'aria-current="page"' : ''}>
            ${plan.months === 12 ? 'На год' : 'На месяц'} · ${usd(invoiceCents(plan.amount))}
        </a>`;
    });
    return `<nav class="shop-nav plan-periods" aria-label="Срок подписки">${links.join('')}</nav>`;
}

function renderResults() {
    const p = product(),
        offers = getOffers(),
        { total, summary } = payment();
    const annual = state.plan?.months === 12;
    const catalogPrice = matchesPlanAmount(state.plan, state.amount, state.currency);
    const terms = catalogPrice ? bolotoRenewals[state.plan.id] : null;
    const price = state.tax === 'estimate'
        ? `${usd(total)} за ${esc(p.period)} до налога`
        : esc(summary);
    const conversions = offers.map((offer) => offer.calc?.conversion).filter(Boolean);
    const notes = [];
    if (annual) notes.push('Считаем одну покупку в первом месяце и пополнения на обслуживание за 12 календарных месяцев. Выпуск учитываем только для новой карты. Неиспользованные деньги остаются на балансе.');
    if (state.plan?.legacyName) {
        notes.push(`Прежний тариф — ${p.name} ${state.plan.legacyName}. У него сохраняется недельный лимит Kimi Code.`);
    }
    if (state.product.slug === 'kling' && state.plan?.note && state.amount === state.plan.amount && state.currency === 'USD') {
        notes.push(state.plan.note);
    }
    if (state.tax === 'estimate') {
        const exception = offers.find((offer) => offer.calc?.estimatedTax?.label);
        notes.push(exception
            ? `${exception.calc.estimatedTax.label}. Для остальных карт налог указан примерно.`
            : 'Налог оценили по сервису и карте.');
    }
    if (conversions.some((fx) => fx.kind === 'estimate'))
        notes.push('Местная сумма — эквивалент цены в USD. В счёте она может отличаться.');
    if (conversions.length) notes.push(`Курсы ЦБ на ${exchangeRates.USD.effective_on}.`);
    if (conversions.some((fx) => fx.kind !== 'estimate'))
        notes.push('Банк может применить свой курс и наценку за обмен.');
    if (offers.some(o => o.shop === 'boloto' && o.listing.quote.receipt)) notes.push('Сумму по СБП у «Болота» взяли из чека.');
    main.innerHTML = `${stepLine()}
    <div class="result-header">
        ${serviceIcon(state.product)}
        <div><h1>${esc(main.dataset.heading || `${p.name} ${p.plan}`)}</h1>
            <p class="scenario">${price}${terms?.length ? '' : ' · СБП'}</p>
            ${productLink()}
            ${catalogPrice ? sourceLine() : state.plan ? '<p class="field-note">Сумма отличается от тарифа. Предложения магазинов скрыты.</p>' : ''}
        </div>
        <button class="text-button" data-action="edit">Изменить сумму и налог</button>
    </div>
    <div class="calculation-options">
        ${periodSelector()}
        <label class="verification-select">Верификация карты
            <select id="card-verification">${verificationOptions(state.verification)}</select>
        </label>
        <label class="check-label"><input id="existing-card" type="checkbox" ${state.excludeIssue ? 'checked' : ''}>Не учитывать выпуск карты</label>
    </div>
    ${terms?.length ? `<section id="renewals" class="renewals"></section>
        <h2 class="comparison-title">Сравнение за ${annual ? 'год' : 'месяц'} при оплате через СБП</h2>` : ''}
    <div class="offers">${offers.map(offerCard).join('') || `<div class="options-content">Подходящих способов оплаты пока нет. <button class="text-button" data-action="edit">Уточнить сумму</button></div>`}</div>
    <details class="options"><summary>Как рассчитана стоимость</summary><div class="options-content">
        ${notes.length ? `<p>${esc(notes.join(' '))}</p>` : ''}
        ${!annual && offers.some(offer => offer.provider?.service === 'kartli') ? '<p>Для Kartli «Для путешествий» считаем первый год активного использования. Остатки от первого пополнения учитываем в следующем платеже.</p>' : ''}
        <p>Перед оплатой проверьте цены, приём карты и условия продления. Дополнительная проверка карты при привязке может стоить отдельно.</p>
        <button class="text-button sources-button" data-action="sources">Посмотреть источники</button>
    </div></details>
    ${catalogPrice ? relatedListings() : ''}
    <p class="more-tools">Есть остатки на счёте или несколько платежей? <button class="text-button" data-action="advanced">Открыть подробный калькулятор</button></p>`;
    mountRenewals(document.getElementById('renewals'), terms, annual ? 12 : 1, bolotoDate);
}

function render() {
    if (state.screen === 'results') renderResults();
    else renderAmount();
}

function updatePlanMetadata() {
    const page = planPages[state.plan?.id];
    if (!page) return;
    main.dataset.heading = page.customHeading ?? '';
    const section = planSections.get(page.path);
    extras.replaceChildren(...(section ? [section.cloneNode(true)] : []));
    const canonical = document.querySelector('link[rel="canonical"]');
    const ogUrl = document.querySelector('meta[property="og:url"]');
    const title = page.title + ' — ' + document.querySelector('meta[property="og:site_name"]').content;
    document.title = title;
    document.querySelector('meta[property="og:title"]').content = title;
    document.querySelector('meta[name="description"]').content = page.description;
    document.querySelector('meta[property="og:description"]').content = page.description;
    ogUrl.content = new URL(page.path, ogUrl.content).href;
    if (canonical) canonical.href = ogUrl.content;
    document.querySelector('.breadcrumbs [aria-current="page"] [itemprop="name"]').textContent = page.heading;
}

function openDialog(title, content) {
    dialog.innerHTML = `<div class="dialog-head"><h2 id="dialog-title">${esc(title)}</h2><button class="close-button" data-action="close" aria-label="Закрыть">×</button></div>${content}`;
    if (!dialog.open) dialog.showModal();
}

function cryptoStep(amount, discount) {
    if (amount == null) return '';
    return `<div class="calc-step"><span>Криптовалюта${discount ? ` −${discount}%` : ''}<small>Без учёта комиссии сети</small></span><strong>${rub(amount)}</strong></div>`;
}

function details(id, newCard = !state.excludeIssue) {
    const o = getOffers().find((o) => o.id === id);
    if (!o) return;
    if (o.kind === 'shop' && o.shop !== 'boloto') {
        const { label, title, quote, priceKop, path } = o.listing;
        const paymentMethod = quote.card === quote.sbp ? 'Карта или СБП' : 'СБП';
        openDialog(
            o.name + ' · ' + (label ?? title),
            `<div class="dialog-total"><span>${paymentMethod}</span><strong>${quote.sbpFee == null ? '' : '≈ '}${rub(quote.sbp)}</strong></div>
            ${quote.sbpFee == null ? '' : `<div class="calc-step"><span>Цена в магазине</span><strong>${rub(priceKop)}</strong></div>
            <div class="calc-step"><span>Комиссия за оплату<small>${paymentMethod} · по расчёту магазина</small></span><strong>+ ${rub(quote.sbpFee)}</strong></div>`}
            ${cryptoStep(quote.crypto)}
            <p class="notice">${esc(shopDescription(o))}</p>
            <p class="source-note">Цены магазина «${esc(o.name)}» на ${esc(o.date)}. Проверьте сумму при оформлении заказа.</p>
            <a class="secondary full" href="${esc(path)}">Подробнее о предложении</a>`,
        );
        return;
    }
    if (o.shop === 'boloto') {
        const { title, quote, priceKop } = o.listing;
        openDialog(
            'Болото · ' + title,
            `<div class="dialog-total"><span>${quote.receipt ? 'Оплачено через СБП' : 'Итого через СБП'}</span><strong>${quote.receipt ? '' : '≈ '}${rub(quote.sbp)}</strong></div>
        <div class="steps">
          <div class="calc-step"><span>Цена витрины</span><strong>${rub(priceKop)}</strong></div>
          <div class="calc-step"><span>Доплата за СБП · ${serviceFeePercent}%</span><strong>+ ${rub(quote.sbpFee)}</strong></div>
          <div class="calc-step"><span>При оплате картой или SberPay<small>Комиссия ${cardFeePercent}% (+${rub(quote.cardFee)}) вместо СБП</small></span><strong>≈ ${rub(quote.card)}</strong></div>
          ${cryptoStep(quote.crypto, cryptoDiscountPercent)}
        </div><div class="notice">${esc(shopDescription(o))} Налог и комиссии зарубежных карт не прибавляем. Проверьте сумму в форме оплаты.</div>
        <p class="source-note">Витрина «Болота» от ${esc(bolotoDate)}. ${quote.receipt ? 'Сумма по СБП подтверждена чеком.' : quote.checkout ? 'Суммы указаны на экране выбора оплаты.' : 'Суммы рассчитаны по ставкам других заказов.'} Цена продления неизвестна.</p>
        <a class="secondary full" href="${esc(o.listing.path)}">Подробнее о предложении</a>`,
        );
        return;
    }
    const quotes = [o.withoutIssue, o.withIssue].filter((quote) => quote.status !== 'unavailable');
    const calc = quotes.find((quote) => quote.newCard === newCard) ?? o.calc;
    const { options, summary } = payment();
    const next = nextPayment(o.provider, { ...options, productSlug: state.product.slug }, calc, state.plan?.months ?? 1);
    const totals = quotes.length > 1
        ? `<div class="card-scenarios" role="group" aria-label="Вариант расчёта">
            ${quotes.map((quote) => `
                <button data-detail="${esc(id)}" data-issue="${quote.newCard}" aria-pressed="${quote === calc}">
                    ${cardIssueLabel(quote)}
                    <strong>≈ ${rub(quote.annual?.totalCashKop ?? quote.cashTotalKop)}${quote.annual ? ' за год' : ''}</strong>
                </button>`).join('')}
        </div>`
        : `<div class="dialog-total"><span>${cardIssueLabel(calc)}</span><strong>≈ ${rub(calc.annual?.totalCashKop ?? calc.cashTotalKop)}${calc.annual ? ' за год' : ''}</strong></div>`;
    const year = calc.annual;
    openDialog(
        `Оплата через ${o.name}`,
        `${totals}
        <p class="source-note">${esc(summary)}</p>
        ${year ? `<p class="source-note">Первый платёж ≈ ${rub(calc.cashTotalKop)}. Пополнения за следующие 11 месяцев ≈ ${rub(year.totalCashKop - calc.cashTotalKop)}.
            Обслуживание за год ${usd(year.maintenanceCents)}. Остаток к концу года ${usd(year.cardRemainderCents + year.walletRemainderCents)}.</p>
            <h3>Первый платёж</h3>` : ''}
        <div class="steps">${calc.steps.map((s) => `<div class="calc-step"><span>${esc(s.label)}<small>${esc(s.detail)}</small></span><strong>${esc(s.value)}</strong></div>`).join('')}</div>
        ${next.cashTotalKop != null && (year || next.cashTotalKop !== calc.cashTotalKop)
            ? `<p class="source-note">${year ? 'Платёж при продлении через год' : 'Следующий период'} с учётом остатков · <b>≈ ${rub(next.cashTotalKop)}</b>${calc.estimatedTax?.cents === null ? ' до налога' : ''}</p>` : ''}
        <div class="notice">${esc(o.provider.dateLabel)}.</div>
        <p class="source-note">${esc(calc.notes.join(' '))} ${sourceLink(o.provider.sourceUrl, 'Условия карты')}</p>
        <p class="source-note">Карта должна приниматься выбранным сервисом. Перед оплатой проверьте текущие условия у провайдера. Подробный калькулятор также учтёт ваши сохранённые остатки и настройки.</p>
        <button class="primary full" data-calc="${esc(o.id)}" data-issue="${calc.newCard}">Продолжить в калькуляторе</button>`,
    );
}

function sources() {
    const offers = getOffers();
    const regions = new Set(offers.map((offer) => offer.calc?.estimatedTax?.region).filter(Boolean));
    openDialog(
        'Источники расчёта',
        `<div class="sources-list">
        ${offers
            .filter((o) => o.provider)
            .map(
                ({ provider }) =>
                    `<h3>${sourceLink(provider.sourceUrl, provider.provider + ' · ' + provider.plan)}</h3><p>${esc(provider.dateLabel)}. ${esc(provider.notes.join(' '))} ${sourceLink(provider.referenceUrl, 'Комиссии в FAQ')} ${sourceLink(provider.rulesUrl, 'Правила подписок')} ${sourceLink(provider.rateSourceUrl, 'Курс ЦБ')} </p>`,
            )
            .join('')}
        ${[...regions].map((region) => `<h3>${esc(region.name)} · налог ${region.rate.toLocaleString('ru-RU', { maximumFractionDigits: 4 })}%</h3><p>${taxHint(region.code)}</p>`).join('')}
        ${state.tax !== 'included' && state.tax !== 'estimate' ? `<h3>Налог</h3><p>${taxHint(state.tax)}</p>` : ''}
        ${offers.filter((offer) => offer.kind === 'shop').map(({ shop, name, source, date }) => {
            const title = shop === 'boloto' ? 'Болото' : name;
            const link = affiliateLink(shop, title) || sourceLink(source, title) || esc(title);
            const note = shop === 'boloto'
                ? 'Каталог бота в Telegram. Ставки рассчитаны по экрану оплаты Gemini Pro и чеку СБП за ChatGPT Pro 200.'
                : `Цены по способам оплаты на ${esc(date)}.`;
            return `<h3>${link}</h3><p>${note}</p>`;
        }).join('')}
        ${sourceLine()}</div>`,
    );
}

function advanced(id, newCard = !state.excludeIssue) {
    const fx = id ? getOffers().find((o) => o.id === id)?.calc?.conversion : payment().conversion;
    const localBill = fx && fx.kind !== 'estimate';
    const old = readScenarios();
    try {
        localStorage.setItem(
            scenarioKey,
            JSON.stringify({
                ...old,
                productSlug: state.product.slug,
                verification: state.verification,
                amount: localBill ? (fx.gross / 100).toFixed(2) : state.amount,
                currency: localBill ? fx.currency : 'USD',
                newCard,
                purchaseCount: 1,
                taxMode: localBill || state.tax === 'included' ? 'included' : 'add',
                method: 'sbp',
                taxPercent: state.taxValue,
                taxRegion:
                    !localBill && (['fixed', 'estimate'].includes(state.tax) || taxRegionByCode(state.tax))
                        ? state.tax
                        : '',
                ...(id ? {
                    balanceCard: id,
                    pins: [...new Set([id, ...(Array.isArray(old.pins) ? old.pins : [])])],
                } : {}),
            }),
        );
    } catch {}
    location.href = `${main.dataset.toolsUrl}#topup`;
}

document.addEventListener('submit', (e) => {
    if (e.target.id === 'choose-product') {
        e.preventDefault();
        chooseProduct(new FormData(e.target).get('q') || '');
    }
    if (e.target.id === 'amount-form') {
        e.preventDefault();
        const raw = document.getElementById('amount').value.trim().replace(',', '.');
        if (!/^\d+(\.\d{1,2})?$/.test(raw) || Number(raw) <= 0) {
            document.getElementById('amount-error').textContent =
                'Введите сумму больше нуля, например 21,80.';
            document.getElementById('amount').focus();
            return;
        }
        state.amount = raw;
        try {
            payment();
        } catch (error) {
            document.getElementById('amount-error').textContent = error.message;
            document.getElementById('tax-value')?.focus();
            return;
        }
        state.screen = 'results';
        render();
        main.focus();
        window.scrollTo({ top: 0, behavior: 'instant' });
    }
});
document.addEventListener('click', (e) => {
    const d = e.target.closest('[data-detail]');
    if (d) {
        details(d.dataset.detail, d.dataset.issue === undefined ? undefined : d.dataset.issue === 'true');
        if (d.dataset.issue !== undefined) dialog.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });
        return;
    }
    const c = e.target.closest('[data-calc]');
    if (c) {
        advanced(c.dataset.calc, c.dataset.issue === 'true');
        return;
    }
    const action = e.target.closest('[data-action]')?.dataset.action;
    if (action === 'edit') {
        state.screen = 'amount';
        render();
        document.getElementById('amount').focus();
    }
    if (action === 'close') dialog.close();
    if (action === 'sources') sources();
    if (action === 'advanced') advanced();
});
document.addEventListener('input', (e) => {
    if (e.target.id === 'amount') state.amount = e.target.value.trim().replace(',', '.');
    else if (e.target.id === 'tax-value') {
        state.taxValue = e.target.value;
        updatePlanUrl();
    } else return;
    document.getElementById('amount-error').textContent = '';
    updatePreview();
});
document.addEventListener('change', (e) => {
    if (e.target.id === 'currency') {
        state.currency = e.target.value;
        state.amount = '';
        renderAmount();
        document.getElementById('amount').focus();
    }
    if (e.target.id === 'tax') {
        if (state.currency !== 'USD') {
            state.currency = 'USD';
            state.amount = state.plan?.amount ?? '';
        }
        state.tax = e.target.value;
        state.taxValue = '';
        updatePlanUrl();
        renderAmount();
        (document.getElementById('tax-value') ?? document.getElementById('tax')).focus();
    }
    if (e.target.id === 'plan') {
        const url = new URL(location.href);
        url.searchParams.delete('months');
        url.searchParams.delete('pay');
        history.replaceState(null, '', url);
        const keepTax = taxPathSegment(state.tax, state.taxValue);
        selectPlan(e.target.value, keepTax ? state.tax : '', state.taxValue);
        updatePlanUrl();
        updatePlanMetadata();
        renderAmount();
        document.getElementById('plan').focus();
    }
    if (e.target.id === 'existing-card' || e.target.id === 'card-verification') {
        if (e.target.id === 'card-verification') {
            state.verification = e.target.value;
            updateVerificationQuery(state.verification);
        } else {
            state.excludeIssue = e.target.checked;
        }
        renderResults();
        document.getElementById(e.target.id).focus({ preventScroll: true });
    }
});
dialog.addEventListener('click', (e) => {
    if (e.target === dialog) dialog.close();
});
if (!key && state.customName) {
    chooseProduct(state.customName);
} else if (!key) {
    bindChooser();
} else {
    render();
}
