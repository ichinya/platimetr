<x-layout :seo="$seo"
    :parents="[route('intermediaries.index') => 'Посредники', route('intermediaries.store', $shop) => $name]"
    :crumb="$item['title']"
    :title="$item['title'].' в «Болоте» — цена и способы оплаты'"
    :description="'Цена и наличие '.$item['title'].' в Boloto Store'.($date ? ' на '.$date : '').'. Итог при оплате через СБП, картой, SberPay или криптовалютой.'"
    :entry="$terms->isEmpty() ? 'resources/css/find.css' : ['resources/css/find.css', 'resources/js/pricing/renewals.js']"
>
    <main id="main" class="shop-offer" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.store', 'boloto') }}#{{ str($item['category'])->slug() }}">← Витрина «Болота» · {{ $item['category'] }}</a>
        <h1>{{ $seo->heading ?? $item['title'].' в «Болоте»' }}</h1>
        @include('intermediaries.catalog-links')
        @if ($terms->isNotEmpty())
            <section id="renewals" class="renewals" data-packages="{{ $terms->toJson() }}"
                     data-months="{{ $item['months'] }}" data-date="{{ $date }}"></section>
        @endif
        @if (count($variants) > 1)
            <nav class="shop-nav" aria-label="Варианты ChatGPT Pro">
                @foreach ($variants as $variant)
                    <a href="{{ $variant['path'] }}" @if ($variant['slug'] === $item['slug']) aria-current="page" @endif>
                        {{ str($variant['title'])->after('ChatGPT Pro ') }}
                    </a>
                @endforeach
            </nav>
        @endif

        <section id="package" class="shop-sheet" aria-label="Предложение Boloto Store">
            <div class="shop-meta">
                <div>
                    <h2>Болото · {{ $item['months'] ? $item['title'] : 'Boloto Store' }}</h2>
                    <span>Снимок витрины от {{ $date }}</span>
                </div>
                @if ($item['stock'] > 0)
                    <span class="shop-stock">В наличии {{ $item['stock'] }} шт.</span>
                @else
                    <span class="shop-unavailable">Нет в наличии</span>
                @endif
            </div>
            @include('intermediaries.format')
            @if ($quote = $item['quote'])
                <div class="shop-price"><span>Цена витрины</span><strong>{{ $rub($item['priceKop']) }}</strong></div>
                <h2>Сколько к оплате{{ $item['months'] ? ' за '.$item['months'].' мес.' : '' }}</h2>
                <dl class="shop-methods">
                    <div>
                        <dt>СБП <small>Комиссия {{ $fees['sbp'] }}% <span>+{{ $rub($quote['sbpFee']) }}</span></small></dt>
                        <dd>{{ $quote['receipt'] || $quote['checkout'] ? '' : '≈ ' }}{{ $rub($quote['sbp']) }}
                            @if ($quote['receipt'])
                                <small>По чеку</small>
                            @elseif ($quote['checkout'])
                                <small>По счёту</small>
                            @elseif ($item['months'] > 1)
                                <small>≈ {{ $rub((int) round($quote['sbp'] / $item['months'])) }}/мес.</small>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Карта или SberPay <small>Комиссия {{ $fees['card'] }}% <span>+{{ $rub($quote['cardFee']) }}</span></small></dt>
                        <dd>{{ $quote['checkout'] ? '' : '≈ ' }}{{ $rub($quote['card']) }}
                            @if ($quote['checkout'])
                                <small>По счёту</small>
                            @elseif ($item['months'] > 1)
                                <small>≈ {{ $rub((int) round($quote['card'] / $item['months'])) }}/мес.</small>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>Криптовалюта <small>Скидка {{ $fees['crypto'] }}% <span>−{{ $rub($item['priceKop'] - $quote['crypto']) }}</span></small></dt>
                        <dd>≈ {{ $rub($quote['crypto']) }}
                            @if ($item['months'] > 1)
                                <small>≈ {{ $rub((int) round($quote['crypto'] / $item['months'])) }}/мес.</small>
                            @endif
                        </dd>
                    </div>
                </dl>
                <p class="shop-note">Знаком ≈ отмечены примерные суммы. Для криптовалюты указан эквивалент в рублях без комиссии сети. Проверьте наличие и итог в боте перед оплатой.</p>
            @elseif ($item['priceKop'] !== null)
                <p class="shop-note">Последняя цена до комиссии — {{ $rub($item['priceKop']) }} за весь срок. При поступлении цена может измениться.</p>
            @else
                <p class="shop-note">На дату проверки товар был недоступен. Цена и сумма с комиссией неизвестны.</p>
            @endif
        </section>

        <div class="shop-actions">
            @if ($comparison)
                <a class="primary" href="{{ $comparison }}" data-monthly="{{ $monthly }}" data-annual="{{ $annual }}">{{ $quote ? 'Сравнить способы оплаты' : 'Другие способы оплаты' }}</a>
            @elseif ($serviceKind)
                <a class="secondary" href="{{ route('catalog.service', ['service' => $product->slug, 'kind' => $serviceKind->value]) }}">Сравнить предложения посредников</a>
            @elseif ($product)
                <a class="secondary" href="{{ route('catalog.plan', ['service' => $product->slug]) }}">Все предложения {{ $product->name }}</a>
            @endif
            @if ($quote)
                <x-affiliate-link :slug="$shop" :class="$comparison ? 'secondary' : 'primary'">Открыть бота в Telegram</x-affiliate-link>
            @endif
        </div>
    </main>
</x-layout>
