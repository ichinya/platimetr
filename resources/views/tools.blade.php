<x-layout
    title="Калькуляторы — Сравни оплату"
    description="Карты, подписки и зарубежные выплаты — в одном понятном сравнении. Рассчитайте все комиссии, первый месяц и расходы на несколько лет."
    entry="resources/js/pages/tools.js"
>
    <aside id="sidebar" class="sidebar" aria-label="Навигация"></aside>
    <div class="workspace">
        <header id="header" class="topbar"></header>
        <main id="main" class="app-container" tabindex="-1"
              data-offer-types="{{ json_encode($offerTypes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
              data-merchants="{{ json_encode($merchants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
              data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
              data-cards-url="{{ route('cards.index', [], false) }}"
              data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
              data-altyn="{{ json_encode($altynCard, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
              data-altyn-rules="{{ json_encode($altynRules, JSON_THROW_ON_ERROR) }}"
              data-altyn-rate="{{ json_encode($altynRate, JSON_THROW_ON_ERROR) }}"
              data-boloto-url="{{ route('catalog.plan', ['service' => 'chatgpt', 'tariff' => 'pro-200', 'example' => 'boloto'], false) }}">
            <div class="initial-loading">
                <span class="brand-mark"></span>
                <h1>Сравни оплату</h1>
                <p>Собираем возможности для ваших платежей…</p>
            </div>
        </main>
        <footer class="site-footer">
            <span>
                Сравни оплату
                <span class="footer-divider">/</span>
                Все расходы на виду.
            </span>
            <div>
                <a href="{{ route('home') }}">На главную</a>
                <a href="{{ route('cards.index') }}">Карты и тарифы</a>
                <button data-action="methodology">Как мы считаем</button>
                <button data-action="sources">Источники данных</button>
                <span class="tools-foot">Интерактивный макет</span>
            </div>
        </footer>
    </div>

    <dialog id="detail-dialog" class="detail-dialog" aria-labelledby="dialog-title"></dialog>
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
</x-layout>
