@php
    $page = $selectedPlan === null ? null : $planPages[$selectedPlan];
    $calculatorProducts = $catalogProduct ? $products->whereStrict('slug', $service)->values() : $products;
    $custom = request()->query('product') === 'custom';
    $chooser = !$catalogProduct && !$custom;
    $heading = $page['heading'] ?? ($chooser ? 'Подписки' : trim('Оплата по счёту '.$catalogProduct?->name));
    $title = $page['title'] ?? ($chooser ? 'Зарубежные подписки — сервисы и тарифы' : $heading);
    $description = $page['description'] ?? ($chooser
        ? 'Выберите зарубежный сервис, сравните месячные и годовые тарифы и рассчитайте стоимость подписки в рублях с учётом комиссий.'
        : $heading.'. Введите сумму и валюту платежа, чтобы сравнить стоимость оплаты разными картами.');
    $parents = $chooser ? [] : [route('find') => 'Подписки'];
    if ($plan) {
        $parents[route('catalog.plan', $service)] = $catalogProduct->name;
    }
@endphp
<x-layout :seo="$seo"
    :title="$title" :description="$description" :parents="$parents" :crumb="$heading"
    :canonical-path="$page['path'] ?? null"
    :indexable="!$custom && !request()->boolean('invoice') && !($chooser && request()->filled('q'))"
    entry="resources/js/pages/find.js"
>
    <main id="main" tabindex="-1" data-catalog="{{ $calculatorProducts->toJson() }}" data-heading="{{ $seo->heading }}"
          data-plan-pages="{{ json_encode($planPages, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
          data-affiliates="{{ json_encode(config('affiliates'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) }}"
          data-merchants="{{ json_encode($merchants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
          data-related="{{ json_encode($related, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-exchange-rates="{{ json_encode($exchangeRates, JSON_THROW_ON_ERROR) }}"
          data-card-plans="{{ json_encode($cardPlans, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-tax-regions="{{ json_encode($taxRegions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
          data-service="{{ $service }}" data-plan="{{ $selectedPlan }}"
          data-tax="{{ $tax['mode'] ?? '' }}" data-tax-value="{{ $tax['value'] ?? '' }}"
          data-home-url="{{ route('home', [], false) }}" data-find-url="{{ route('find', [], false) }}"
          data-cards-url="{{ route('cards.index', [], false) }}" data-tools-url="{{ route('tools', [], false) }}">
        @if ($chooser)
            @include('catalog-chooser')
        @else
            <section class="plan-picker">
                <a class="back-link" href="{{ route('find') }}">← Все сервисы</a>
                <h1>{{ $seo->heading ?? $heading }}</h1>
                <p class="lead">{{ $description }}</p>
                @if ($plan && ($price = $plan->usdPrice()))
                    <p class="source-line">
                        @if (preg_match('~^https?://~i', $price->source->url ?? ''))
                            <a href="{{ $price->source->url }}" rel="noopener noreferrer" target="_blank">{{ $price->source->name }} ↗</a>
                        @else
                            {{ $price->source->name }}
                        @endif
                        @if ($price->verified_on)
                            · Проверено <time datetime="{{ $price->verified_on->toDateString() }}">{{ $price->verified_on->format('d.m.Y') }}</time>
                        @endif
                    </p>
                @endif
                @if ($plan?->note)
                    <p class="shop-note">{{ $plan->note }}</p>
                @endif
                <div class="shop-actions">
                    @if ($catalogProduct && ($plan || request()->boolean('invoice')))
                        <a class="secondary" href="{{ route('catalog.plan', $service) }}">Все тарифы {{ $catalogProduct->name }}</a>
                    @endif
                    <a class="secondary" href="{{ route('cards.index') }}">Подобрать оплату картой</a>
                    <a class="secondary" href="{{ route('intermediaries.index') }}">Сравнить посредников</a>
                </div>
                <noscript>Для расчёта с учётом налогов и комиссий включите JavaScript.</noscript>
            </section>
        @endif
    </main>

    <dialog id="calculation-dialog" aria-labelledby="dialog-title"></dialog>
    @foreach ($planContent ?? [] as $path => $content)
        @if ($content->hasSections() && $content !== $seo)
            <template data-plan-path="{{ $path }}"><x-page-content :content="$content" /></template>
        @endif
    @endforeach
</x-layout>
