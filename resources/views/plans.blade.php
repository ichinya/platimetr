<x-layout
    :title="($periods ? 'Тарифы ' : 'Предложения ').$product->name"
    :description="'Сравните варианты оплаты '.$product->name.' и итоговую стоимость в рублях.'"
    entry="resources/css/find.css"
>
    <main id="main" @class(['plan-picker', 'two-periods' => $hasPairs]) tabindex="-1">
        <a class="back-link" href="{{ route('find') }}">← Все сервисы</a>
        <h1>
            <x-service-icon :slug="$product->slug" :mark="$product->mark" />
            {{ $periods ? 'Тарифы '.$product->name : $product->name }}
        </h1>
        @if ($periods)
            @if ($product->slug === 'kimi')
                <p class="lead">Цены новых подписок в USD. Выберите тариф для расчёта в рублях.</p>
                <p class="shop-note">У прежних тарифов сохраняется недельный лимит Kimi Code.
                    <a href="https://www.kimi.ai/help/membership/membership-pricing" target="_blank" rel="noopener noreferrer">Условия Kimi ↗</a>
                </p>
            @else
                <p class="lead">Официальные цены в USD. Выберите тариф, чтобы сравнить способы оплаты в рублях.</p>
            @endif
            <div class="plan-groups">
                @foreach ($periods as $period => $rows)
                    @php($compare = $hasPairs && $period === 'месяц')
                    <section class="plan-group">
                        @unless ($compare)
                            <h2>{{ match ($period) {
                                'месяц' => $product->slug === 'kling' ? 'Продление на месяц' : 'На месяц',
                                'год' => 'На год',
                                default => str($period)->ucfirst(),
                            } }}</h2>
                        @endunless
                        <div @class(['plan-options', 'compare-terms' => $compare])>
                            @foreach ($rows as ['plan' => $plan, 'annual' => $annual, 'savings' => $savings])
                                @php($name = str($plan->name)->chopEnd(' ('.$plan->period.')'))
                                <div @class(['plan-row', 'paired' => $annual !== null])>
                                    <a class="plan-option" href="{{ route('catalog.plan', ['service' => $product->slug, 'tariff' => $plan->slug]) }}">
                                        <span>{{ $name }}
                                            @if ($verified = $plan->usdPrice()?->verified_on)
                                                <small class="shop-note">Проверено {{ $verified->format('d.m.Y') }}</small>
                                            @endif
                                            @if ($legacyName = $plan->legacy_name)
                                                <small class="shop-note">Ранее Kimi {{ $legacyName }}</small>
                                            @endif
                                            @if ($product->slug === 'kling' && $plan->note)
                                                <small class="shop-note">{{ str($plan->note)->chopStart('Показана стоимость продления. ') }}</small>
                                            @endif
                                        </span>
                                        <strong>
                                            @if ($compare)
                                                <small class="term-label">{{ $product->slug === 'kling' ? 'Продление на месяц' : 'На месяц' }}</small>
                                            @endif
                                            @if ($plan->price_cents === null)
                                                Своя сумма
                                            @elseif ($plan->price_cents === 0)
                                                Бесплатно
                                            @else
                                                ${{ number_format($plan->price_cents / 100, $plan->price_cents % 100 ? 2 : 0, ',', ' ') }}
                                            @endif
                                        </strong>
                                        <span class="shop-arrow" aria-hidden="true">→</span>
                                    </a>
                                    @if ($annual)
                                        <a class="plan-option annual-option" href="{{ route('catalog.plan', ['service' => $product->slug, 'tariff' => $annual->slug]) }}">
                                            <span>
                                                @if ($savings)
                                                    <small class="plan-discount">{{ $savings }}</small>
                                                @endif
                                            </span>
                                            <strong>
                                                <small class="term-label">На год<span class="visually-hidden"> · {{ $name }}</span></small>
                                                @if (($annualVerified = $annual->usdPrice()?->verified_on) && $annualVerified->toDateString() !== $verified?->toDateString())
                                                    <small class="shop-note">Проверено {{ $annualVerified->format('d.m.Y') }}</small>
                                                @endif
                                                ${{ number_format($annual->price_cents / 100, $annual->price_cents % 100 ? 2 : 0, ',', ' ') }}
                                            </strong>
                                            <span class="shop-arrow" aria-hidden="true">→</span>
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @if ($compare)
                            <p class="shop-note">Скидку за год считаем от суммы 12 ежемесячных платежей.</p>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif

        @if ($services->isNotEmpty())
            <x-service-offers :services="$services" :product="$product" />
        @endif
        <div class="shop-actions">
            <x-affiliate-link :slug="$product->slug" class="primary">Открыть {{ $product->name }}</x-affiliate-link>
            <a class="secondary" href="{{ route('catalog.plan', ['service' => $product->slug, 'invoice' => 1]) }}">Рассчитать оплату по своему счёту</a>
        </div>
    </main>
</x-layout>
