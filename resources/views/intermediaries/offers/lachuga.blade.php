<x-find-layout
    :title="$item['label'].' в «Лачуге» — цена и условия · Сравни оплату'"
    :description="'Стоимость и доступность '.$item['title'].' в «Лачуге». Срок, формат доступа и способы оплаты.'"
    entry="resources/css/find.css"
>
    <main id="main" class="shop-offer" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.store', 'lachuga') }}#{{ str($item['category'])->slug() }}">← Витрина «Лачуги» · {{ $item['category'] }}</a>
        <h1>{{ $item['label'] }}</h1>
        @include('intermediaries.catalog-links')
        @if (count($variants) > 1)
            <nav class="shop-nav" aria-label="Варианты ChatGPT Pro">
                @foreach ($variants as $variant)
                    <a href="{{ $variant['path'] }}" @if ($variant['slug'] === $item['slug']) aria-current="page" @endif>{{ $variant['plan'] }}</a>
                @endforeach
            </nav>
        @endif

        <section class="shop-sheet" aria-label="Предложение Лачуги">
            <div class="shop-meta">
                <div>
                    <h2>Лачуга · lachuga.shop</h2>
                    <span>Проверено {{ $date }} (Екатеринбург)</span>
                </div>
                @if ($item['available'])
                    <span class="shop-stock">В наличии</span>
                @else
                    <span class="shop-unavailable">Нет в наличии</span>
                @endif
            </div>
            @include('intermediaries.format')
            @if ($quote = $item['quote'])
                <div class="shop-price"><span>По СБП</span><strong>{{ $rub($quote['sbp']) }}</strong></div>
                @if ($quote['crypto'] !== null)
                    <dl class="shop-methods">
                        <div>
                            <dt>Криптовалюта <small>Без комиссии сети</small></dt>
                            <dd>{{ $rub($quote['crypto']) }}
                                @if ($quote['sbp'] > $quote['crypto'])
                                    <small>На {{ $rub($quote['sbp'] - $quote['crypto']) }} дешевле</small>
                                @endif
                            </dd>
                        </div>
                    </dl>
                @endif
                <p class="shop-note">Проверьте сумму и условия при оформлении заказа в «Лачуге».</p>
            @else
                <p class="shop-note">При последней проверке товар был недоступен.</p>
            @endif
        </section>

        <div class="shop-actions">
            @if ($comparison)
                <a class="primary" href="{{ $comparison }}">{{ $quote ? 'Сравнить способы оплаты' : 'Другие способы оплаты' }}</a>
            @elseif ($serviceKind)
                <a class="secondary" href="{{ route('catalog.service', ['service' => $product->slug, 'kind' => $serviceKind->value]) }}">Сравнить предложения посредников</a>
            @elseif ($product)
                <a class="secondary" href="{{ route('catalog.plan', ['service' => $product->slug]) }}">Все предложения {{ $product->name }}</a>
            @endif
            @if ($quote)
                <a class="{{ $comparison ? 'secondary' : 'primary' }}" href="{{ $item['source'] }}" target="_blank" rel="noopener noreferrer">Условия в «Лачуге» ↗</a>
            @endif
        </div>
    </main>
</x-find-layout>
