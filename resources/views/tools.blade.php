@php
    $shopsPage = $shopsPage ?? false;
    $heading = $shopsPage ? 'Посредники для оплаты подписок' : 'Калькуляторы зарубежных платежей';
    $description = $shopsPage
        ? 'Сравните цены посредников на подписки, готовые аккаунты и верификацию. В витринах указаны наличие, срок и условия оплаты.'
        : 'Рассчитайте стоимость пополнения карты, оплаты подписок и поездки за границу. Сравните комиссии за один платёж и расходы за год.';
@endphp
<x-layout :seo="$seo"
    :title="$heading" :description="$description" :crumb="$shopsPage ? 'Посредники' : 'Калькуляторы'"
    entry="resources/js/pages/tools.js"
>
    <div class="tool-bar wrap" id="tool-bar"></div>
    <main id="main" class="app-container" tabindex="-1"
          data-page="{{ $shopsPage ? 'shops' : 'home' }}" data-heading="{{ $seo->heading }}"
          data-shops-url="{{ route('intermediaries.index', [], false) }}"
          data-providers-url="{{ route('profiles.providers', [], false) }}"
          data-tools-url="{{ route('tools', [], false) }}"
          data-affiliates="{{ json_encode(config('affiliates'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
          data-offer-types="{{ json_encode($offerTypes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-merchants="{{ json_encode($merchants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-cards-url="{{ route('cards.index', [], false) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-tax-regions="{{ json_encode($taxRegions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-boloto-url="{{ route('catalog.plan', ['service' => 'chatgpt', 'tariff' => 'pro-200', 'example' => 'boloto'], false) }}">
        <div class="initial-loading wrap">
            <h1>{{ $seo->heading ?? $heading }}</h1>
            <p>{{ $description }}</p>
            @if ($shopsPage)
                <a class="profile-link" href="{{ route('profiles.providers') }}">Обзоры поставщиков →</a>
                @forelse ($merchants as $merchant)
                    <p><a href="{{ $merchant['storeUrl'] }}">Витрина «{{ $merchant['storeName'] }}»</a>
                        · Предложений в наличии — {{ count($merchant['items']) }}</p>
                @empty
                    <p>Пока нет доступных витрин.</p>
                @endforelse
            @else
                <p id="topup"><a href="{{ route('cards.index') }}">Сравнить карты и способы пополнения</a></p>
                <p id="subscriptions"><a href="{{ route('find') }}">Выбрать сервис и тариф</a></p>
                <p id="travel">Для расчёта бюджета поездки учитываются валюта и комиссии карты.</p>
            @endif
            <noscript>Для интерактивного расчёта включите JavaScript.</noscript>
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
