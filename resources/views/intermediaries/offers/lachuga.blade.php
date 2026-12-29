<x-layout :seo="$seo"
    :parents="[route('intermediaries.index') => 'Посредники', route('intermediaries.store', $shop) => $name]"
    :crumb="$item['title']"
    :title="$item['label'].' в «Лачуге» — цена и условия'"
    :description="'Стоимость и доступность '.$item['title'].' в «Лачуге». Срок, формат доступа и способы оплаты.'"
    entry="resources/css/find.css"
>
    <main id="main" class="shop-offer" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.store', 'lachuga') }}#{{ str($item['category'])->slug() }}">← Витрина «Лачуги» · {{ $item['category'] }}</a>
        <h1>{{ $seo->heading ?? $item['label'].' в «Лачуге»' }}</h1>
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
                <div class="shop-price"><span>Карта или СБП</span><strong>≈ {{ $rub($quote['sbp']) }}</strong></div>
                <dl class="shop-methods">
                    <div>
                        <dt>Цена в магазине</dt>
                        <dd>{{ $rub($item['priceKop']) }}</dd>
                    </div>
                    <div>
                        <dt>Комиссия за оплату <small>≈ {{ number_format($fees['sbp'], 4, ',', ' ') }}% от цены</small></dt>
                        <dd>+{{ $rub($quote['sbpFee']) }}</dd>
                    </div>
                    @if ($quote['crypto'] !== null)
                        <div>
                            <dt>Криптовалюта <small>Без комиссии сети</small></dt>
                            <dd>{{ $rub($quote['crypto']) }}
                                @if ($quote['sbp'] > $quote['crypto'])
                                    <small>На {{ $rub($quote['sbp'] - $quote['crypto']) }} дешевле</small>
                                @endif
                            </dd>
                        </div>
                    @endif
                </dl>
                <p class="shop-note">Комиссию оценили по двум расчётам «Лачуги». Точную сумму проверьте в Cashera перед оплатой.</p>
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
                <x-affiliate-link :slug="$shop" :class="$comparison ? 'secondary' : 'primary'">Перейти в «Лачугу»</x-affiliate-link>
            @endif
        </div>
    </main>
</x-layout>
