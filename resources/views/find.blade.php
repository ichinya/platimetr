<x-find-layout
    title="Подобрать оплату — Сравни оплату"
    description="Выберите подписку, укажите сумму — и сравните способы оплаты с учётом выпуска карты и комиссий."
    entry="resources/js/pages/find.js"
>
    <main id="main" tabindex="-1" data-catalog="{{ $products->toJson() }}"
          data-merchants="{{ json_encode($merchants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
          data-related="{{ json_encode($related, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-altyn="{{ json_encode($altynCard, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-altyn-rules="{{ json_encode($altynRules, JSON_THROW_ON_ERROR) }}"
          data-altyn-rate="{{ json_encode($altynRate, JSON_THROW_ON_ERROR) }}"
          data-service="{{ $service }}" data-plan="{{ $selectedPlan }}"
          data-tax="{{ $tax['mode'] ?? '' }}" data-tax-value="{{ $tax['value'] ?? '' }}"
          data-home-url="{{ route('home', [], false) }}" data-find-url="{{ route('find', [], false) }}"
          data-cards-url="{{ route('cards.index', [], false) }}" data-tools-url="{{ route('tools', [], false) }}">
        <noscript>
            Для расчёта включите JavaScript.
            <a href="{{ route('home') }}">Вернуться на главную</a>.
        </noscript>
    </main>

    <dialog id="calculation-dialog" aria-labelledby="dialog-title"></dialog>
</x-find-layout>
