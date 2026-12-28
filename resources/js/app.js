import '../css/app.css';
import { suggestServices } from './catalog.js';
import { esc } from './escape.js';
import { calculateTopup } from './pricing/engine.js';
import { PROVIDERS, exchangeRates } from './cards/providers.js';

suggestServices(document.getElementById('search-form'));

const featured = document.querySelector('.example-card[data-amount]');
if (featured) {
    const options = {
        amount: featured.dataset.amount,
        regionalPrices: JSON.parse(featured.dataset.prices),
        rates: exchangeRates,
        taxMode: 'estimate',
        newCard: true,
        method: 'sbp',
    };
    const rows = PROVIDERS.filter((card) => card.compareSubscriptions && card.featured)
        .map((card) => ({ card, quote: calculateTopup(card, options) }))
        .filter(({ quote }) => quote.status !== 'unavailable')
        .sort((a, b) => a.quote.cashTotalKop - b.quote.cashTotalKop);
    featured.querySelector('.example-rows').innerHTML = rows.map(({ card, quote }, index) => {
        const region = quote.estimatedTax.region;
        const label = region ? `${region.name} · налог ${region.rate}%` : 'До налога';
        const amount = (quote.cashTotalKop / 100).toLocaleString('ru-RU', { maximumFractionDigits: 2 });
        return `<div class="example-row ${index === 0 ? 'example-row-first' : ''}">
            <span class="provider-mark ${esc(card.service)}" aria-hidden="true">${esc(card.provider[0])}</span>
            <div><strong>Через ${esc(card.provider)}</strong><span>${esc(label)} ${esc(card.taxEstimateNote ?? '')}</span></div>
            <b>≈ ${amount} ₽</b>
        </div>`;
    }).join('') || '<p>Нет доступных карт для расчёта.</p>';
}

const calculatorSections = new Set(['topup', 'subscriptions', 'receive', 'travel', 'cards', 'shops']);

function openCalculator() {
    if (calculatorSections.has(location.hash.slice(1))) {
        const url = new URL(document.querySelector('.nav-tools').href);
        url.hash = location.hash;
        location.replace(url);
    }
}

window.addEventListener('hashchange', openCalculator);
openCalculator();
