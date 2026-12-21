/**
 * @typedef {{service:string, access:string, months:number, stock:number, path:string, activationCode?:boolean,
 *   quote:{sbp:number,card:number,crypto:number,checkout?:boolean,receipt?:boolean}}} Renewal
 * @typedef {'sbp'|'card'|'crypto'} Method
 * @typedef {{planId:number,months:number}} PlanPeriod
 */
/** @param {number} kop */
const rub = (kop) => new Intl.NumberFormat('ru-RU', {
    minimumFractionDigits: kop % 100 ? 2 : 0,
    maximumFractionDigits: 2,
}).format(kop / 100) + ' ₽';

/** @param {number} value */
const validMonths = (value) => Number.isSafeInteger(value) && value > 0;
/** @param {Renewal} item */
const monthlyOnly = (item) => item.service === 'chatgpt';

/** @template {PlanPeriod} T @param {T[]} plans @param {T|null} selected */
export function planPeriods(plans, selected) {
    if (!selected?.planId || ![1, 12].includes(selected.months)) return [];
    return plans.filter((plan) => plan.planId === selected.planId && [1, 12].includes(plan.months))
        .sort((a, b) => a.months - b.months);
}

/** @param {Renewal[]} packages @param {number} months @param {Method} [method] */
export function renewalOptions(packages, months, method = 'sbp') {
    if (!validMonths(months)) return [];
    const offers = packages
        .filter((item) => !monthlyOnly(item) || (months === 1 && item.months === 1))
        .filter((item) => validMonths(item.months) && item.stock > 0 && item.quote?.[method] > 0)
        .sort((a, b) => b.months - a.months);

    return offers.map((item) => {
        const parts = [{ item, count: Math.max(1, Math.floor(months / item.months)) }];
        const remaining = months - parts[0].count * item.months;
        if (remaining > 0) {
            const supplement = offers.find((other) => other.access === item.access
                && remaining % other.months === 0);
            if (supplement) parts.push({ item: supplement, count: remaining / supplement.months });
            else parts[0].count++;
        }

        const covered = parts.reduce((sum, part) => sum + part.count * part.item.months, 0);
        const payments = parts.reduce((sum, part) => sum + part.count, 0);
        const total = parts.reduce((sum, part) => sum + part.count * part.item.quote[method], 0);
        const perMonth = Math.round(total / covered);
        return { item, parts, covered, payments, total, perMonth };
    }).sort((a, b) => a.covered - b.covered || a.payments - b.payments);
}

/** @param {ReturnType<typeof renewalOptions>[number]} option @param {number} months @param {Method} method @param {boolean} fixedPeriod */
function packageRow(option, months, method, fixedPeriod) {
    const { item, parts, total, perMonth, covered, payments } = option;
    const formula = monthlyOnly(item) ? 'На 1 месяц' : payments === 1 ? `За ${covered} мес.`
        : parts.map((part) => `${part.count} × ${part.item.months} мес.`).join(' + ');
    const extra = covered > months ? `<small>Оплата за все ${covered} мес.</small>` : '';
    const estimated = payments > 1 || method === 'crypto' || !(item.quote?.checkout || (method === 'sbp' && item.quote?.receipt));
    const monthly = covered > 1 ? `<small>≈ ${rub(perMonth)}/мес.</small>` : '';
    const price = `<span class="renewal-price"><strong>${estimated ? '≈ ' : ''}${rub(total)}</strong>${monthly}</span>`;
    const detail = payments > 1
        ? `<small>${parts.map((part) => `${part.count} × ${rub(part.item.quote[method])}`).join(' + ')}</small>` : '';
    const activation = item.activationCode
        ? `<small>CDK-код · ${payments > 1 ? 'возможность повторной активации уточните у продавца' : 'гарантия только на активацию'}</small>`
        : item.access === 'unknown' ? '<small>Формат активации не уточнён</small>' : '';
    const params = new URLSearchParams();
    if (!fixedPeriod) params.set('months', String(months));
    if (method !== 'sbp') params.set('pay', method);
    const href = `${item.path}${params.size ? '?' + params.toString().replaceAll('&', '&amp;') : ''}#package`;
    return `<a class="renewal-option" href="${href}">
        <span><b>${formula}</b>${extra}${detail}${activation}</span>${price}
    </a>`;
}

/** @param {HTMLElement} container @param {Renewal[]} packages @param {number} initial @param {string} date */
export function mountRenewals(container, packages, initial, date) {
    if (!container || !packages?.length) return;
    const url = new URL(location.href);
    const fixedMonth = monthlyOnly(packages[0]);
    const fixedPeriod = fixedMonth || packages[0].service === 'gemini';
    const requested = Number(url.searchParams.get('months'));
    const months = fixedMonth ? 1 : !fixedPeriod && validMonths(requested) ? requested : initial;
    const presets = [[1, '1 мес.'], [3, '3 мес.'], [6, '6 мес.'], [9, '9 мес.'], [12, 'Год'], [18, '1,5 года']];
    container.innerHTML = `<div class="renewal-heading">
            <h2>${fixedPeriod && months === 12 ? 'Расчёт на год' : 'Оплата'} через «Болото»</h2>
            <select aria-label="Способ оплаты продления">
                <option value="sbp">СБП</option>
                <option value="card">Карта / SberPay</option>
                <option value="crypto">Криптовалюта</option>
            </select>
        </div>
        ${fixedPeriod ? '' : `<div class="renewal-controls">
            <label>Срок продления, мес.
                <input type="number" min="1" step="1" value="${months}" inputmode="numeric" required>
            </label>
            <div class="renewal-presets">${presets.map(([count, label]) =>
                `<button type="button" data-months="${count}">${label}</button>`).join('')}</div>
        </div>`}
        <div class="renewal-results" aria-live="polite"></div>`;
    const input = container.querySelector('input');
    const method = container.querySelector('select');
    const savedMethod = url.searchParams.get('pay');

    const results = container.querySelector('.renewal-results');
    if (!method || !results) return;
    if (savedMethod === 'card' || savedMethod === 'crypto') method.value = savedMethod;
    const comparison = document.querySelector('a[data-monthly]');
    /** @param {URL} link @param {number} target */
    const setParams = (link, target) => {
        if (fixedPeriod) link.searchParams.delete('months');
        else link.searchParams.set('months', String(target));
        if (method.value === 'sbp') link.searchParams.delete('pay');
        else link.searchParams.set('pay', method.value);
    };
    /** @param {boolean} persist */
    const update = (persist) => {
        const target = input ? input.valueAsNumber : months;
        const payment = method.value;
        if (payment !== 'card' && payment !== 'crypto' && payment !== 'sbp') return;
        const options = renewalOptions(packages, target, payment);
        for (const button of container.querySelectorAll('button[data-months]')) {
            if (!(button instanceof HTMLButtonElement)) continue;
            button.setAttribute('aria-pressed', String(Number(button.dataset.months) === target));
        }
        if (!options.length) {
            results.textContent = validMonths(target) ? 'Для этого способа оплаты нет предложений.' : 'Введите целое число месяцев от 1.';
            return;
        }
        if (options.some(({ total, covered }) => !validMonths(covered) || !Number.isSafeInteger(total))) {
            results.textContent = 'Сумма за такой срок слишком велика для расчёта.';
            return;
        }
        if (persist) {
            const current = new URL(location.href);
            setParams(current, target);
            history.replaceState(null, '', current);
        }
        if (comparison instanceof HTMLAnchorElement) {
            const path = target === 12 && comparison.dataset.annual ? comparison.dataset.annual : comparison.dataset.monthly;
            if (path) {
                const link = new URL(path, location.href);
                setParams(link, target);
                comparison.href = link.href;
            }
        }
        const basis = method.value === 'crypto' ? 'Скидка учтена. Комиссия сети оплачивается отдельно.' : 'Комиссия за оплату включена.';
        const warning = options.some((option) => option.payments > 1)
            ? '<p class="renewal-warning">Сумма за несколько платежей рассчитана по текущей цене. При продлении цена и наличие могут измениться.</p>' : '';
        results.innerHTML = `${fixedMonth ? '' : '<div class="renewal-caption"><span>Платежи</span><span>Итого за весь срок</span></div>'}
            ${options.map((option) => packageRow(option, target, payment, fixedPeriod)).join('')}
            ${warning}<p class="shop-note">${basis} Данные на <span></span>.</p>`;
        const stamp = results.querySelector('.shop-note span');
        if (stamp) stamp.textContent = date;
    };
    if (input) {
        container.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return;
            const button = event.target.closest('button[data-months]');
            if (!(button instanceof HTMLButtonElement) || !button.dataset.months) return;
            input.value = button.dataset.months;
            update(true);
        });
        input.addEventListener('input', () => update(true));
    }
    method.addEventListener('change', () => update(true));
    update(fixedPeriod && url.searchParams.has('months'));
}

const panel = globalThis.document?.querySelector('#renewals[data-packages]');
if (panel && panel instanceof HTMLElement && panel.dataset.packages) {
    mountRenewals(panel, JSON.parse(panel.dataset.packages), Number(panel.dataset.months), panel.dataset.date ?? '');
}
