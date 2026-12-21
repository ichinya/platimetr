<x-find-layout
    :title="($periods->isEmpty() ? 'Предложения ' : 'Тарифы ').$product->name.' — Сравни оплату'"
    :description="'Сравните варианты оплаты '.$product->name.' и итоговую стоимость в рублях.'"
    entry="resources/css/find.css"
>
    <main id="main" @class(['plan-picker', 'two-periods' => $periods->has(['месяц', 'год'])]) tabindex="-1">
        <a class="back-link" href="{{ route('find') }}">← Все сервисы</a>
        <h1>
            <span class="product-mark {{ $product->slug }}" aria-hidden="true">{{ $product->mark }}</span>
            {{ $periods->isEmpty() ? $product->name : 'Тарифы '.$product->name }}
        </h1>
        @if ($periods->isNotEmpty())
            @if ($product->slug === 'kimi')
                <p class="lead">Цены новых подписок в USD. Выберите тариф для расчёта в рублях.</p>
                <p class="shop-note">У прежних тарифов сохраняется недельный лимит Kimi Code.
                    <a href="https://www.kimi.ai/help/membership/membership-pricing" target="_blank" rel="noopener noreferrer">Условия Kimi ↗</a>
                </p>
            @else
                <p class="lead">Официальные цены в USD. Выберите тариф, чтобы сравнить способы оплаты в рублях.</p>
            @endif
            <div class="plan-groups">
                @foreach ($periods as $period => $plans)
                    <section @class(['plan-group', 'other-period' => ! in_array($period, ['месяц', 'год'], true)])>
                        <h2>{{ match ($period) {
                            'месяц' => $product->slug === 'kling' ? 'Продление на месяц' : 'На месяц',
                            'год' => 'На год',
                            default => str($period)->ucfirst(),
                        } }}</h2>
                        <div class="plan-options">
                            @foreach ($plans as $plan)
                                <a class="plan-option" href="{{ route('catalog.plan', ['service' => $product->slug, 'tariff' => $plan->slug]) }}">
                                <span>{{ str($plan->name)->chopEnd(' ('.$period.')') }}
                                    @if ($legacyName = $plan->legacyName($product->slug))
                                        <small class="shop-note">Ранее Kimi {{ $legacyName }}</small>
                                    @endif
                                    @if ($product->slug === 'kling' && $plan->note)
                                        <small class="shop-note">{{ str($plan->note)->chopStart('Показана стоимость продления. ') }}</small>
                                    @endif
                                </span>
                                    <strong>
                                        @if ($plan->price_cents === null)
                                            Своя сумма
                                        @elseif ($plan->price_cents === 0)
                                            Бесплатно
                                        @else
                                            ${{ number_format($plan->price_cents / 100, $plan->price_cents % 100 ? 2 : 0, ',', ' ') }}
                                        @endif
                                    </strong>
                                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="m9 6 6 6-6 6"/>
                                    </svg>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        @if ($services->isNotEmpty())
            <x-service-offers :services="$services" :product="$product" />
        @endif
        <div class="shop-actions">
            <a class="secondary" href="{{ route('catalog.plan', ['service' => $product->slug, 'invoice' => 1]) }}">Рассчитать оплату по своему счёту</a>
        </div>
    </main>
</x-find-layout>
