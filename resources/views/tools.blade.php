<x-layout
    title="Калькуляторы"
    description="Карты, подписки и зарубежные выплаты — в одном понятном сравнении. Рассчитайте все комиссии, первый месяц и расходы на несколько лет."
    entry="resources/js/pages/tools.js"
>
    <div class="tool-bar wrap" id="tool-bar"></div>
    <main id="main" class="app-container" tabindex="-1"
          data-affiliates="{{ json_encode(config('affiliates'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
          data-offer-types="{{ json_encode($offerTypes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-merchants="{{ json_encode($merchants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-cards-url="{{ route('cards.index', [], false) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-tax-regions="{{ json_encode($taxRegions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-boloto-url="{{ route('catalog.plan', ['service' => 'chatgpt', 'tariff' => 'pro-200', 'example' => 'boloto'], false) }}">
        <div class="initial-loading">
            <img src="{{ asset('favicon.svg') }}" width="48" height="48" alt="">
            <h1>Платиметр</h1>
            <p>Загружаем калькуляторы…</p>
        </div>
    </main>
    <div class="tool-info wrap">
        <button data-action="methodology">Как мы считаем</button>
        <button data-action="sources">Источники данных</button>
        <button data-action="feedback">Предложить сервис</button>
    </div>

    <dialog id="detail-dialog" class="detail-dialog" aria-labelledby="dialog-title"></dialog>
    <div id="toast" class="toast" role="status" aria-live="polite"></div>
</x-layout>
