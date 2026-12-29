@php
    $brand = config('profiles.brands.'.$slug);
    $copy = isset($card) ? config('profiles.cards.'.$card['id']) : $brand;
    $label = isset($card) ? $name.' · '.$card['name'] : $name;
    $title = $label.' — '.match (true) {
        isset($product) => 'возможности и выбор подписки',
        isset($card) => 'выпуск, обслуживание и лимиты',
        isset($shop) => 'как заказать и оплатить подписку',
        default => 'как выбрать и пополнить карту',
    };
    $lead = $copy['lead'] ?? 'Узнайте, как оплатить '.$label.' и какие расходы учесть при расчёте.';
    $parents = match (true) {
        isset($product) => [route('profiles.services') => 'Обзоры сервисов'],
        isset($card) => [route('cards.index') => 'Карты', route('cards.show', $slug) => $name],
        default => [route('profiles.providers') => 'Поставщики'],
    };
    $art = isset($card) && $slug === 'altyn' ? 'altyn-detail.webp' : ($brand['art'] ?? $brand['logo'] ?? null);
    $preview = $brand['preview'] ?? $art;
@endphp
<x-layout :seo="$seo" :title="$title" :description="$lead" :parents="$parents" :crumb="$card['name'] ?? $name"
          :image="$preview && !str_ends_with($preview, '.svg') ? asset('brands/'.$preview) : null" entry="resources/css/profiles.css">
    <main id="main" class="profile is-{{ $slug }}" tabindex="-1">
        <div class="profile-hero">
            <div class="wrap profile-split">
                <div class="profile-intro">
                    <div class="profile-kicker">
                        @if ($brand && $art !== $brand['logo'])
                            <img class="profile-mark" src="{{ asset('brands/'.$brand['logo']) }}" alt="">
                        @endif
                        {{ $category }}@if (!isset($card) && $brand) · {{ $brand['label'] }}@endif
                    </div>
                    <h1>{{ $seo->heading ?? $label }}</h1>
                    <p>{{ $lead }}</p>
                    <div class="profile-actions">
                        <a class="profile-cta" href="{{ $link }}">{{ $action }} <span aria-hidden="true">→</span></a>
                        @if (isset($card))
                            <a href="{{ route('profiles.provider', $slug) }}">О провайдере {{ $name }}</a>
                        @elseif (isset($brand['url']))
                            <a href="{{ $brand['url'] }}" target="_blank" rel="noopener noreferrer">{{ $slug === 'boloto' ? 'Бот в Telegram' : 'Сайт '.$name }} ↗</a>
                        @endif
                    </div>
                </div>
                @if ($art)
                    <div class="profile-art" aria-hidden="true">
                        @if (in_array($slug, ['kartli', 'zarub'], true))
                            <div class="profile-card-face {{ isset($card) ? 'variant-'.$card['id'] : '' }}">
                                @if ($slug === 'zarub' && (!isset($card) || $card['id'] === 'zarub'))
                                    <img class="profile-stamp" src="{{ asset('brands/'.$art) }}" alt="">
                                @else
                                    <img src="{{ asset('brands/'.$brand['logo']) }}" alt="">
                                    <span>{{ $card['name'] ?? $name }}</span>
                                @endif
                            </div>
                        @else
                            <img class="profile-visual" src="{{ asset('brands/'.$art) }}" alt="" fetchpriority="high">
                            @if ($slug === 'chatgpt')
                                <img class="profile-shape" src="{{ asset('brands/chatgpt-shape.svg') }}" alt="">
                                <img class="profile-detail" src="{{ asset('brands/chatgpt-detail.webp') }}" alt="">
                            @elseif ($slug === 'kling' || $slug === 'opencode')
                                <img class="profile-detail" src="{{ asset('brands/'.$slug.'-detail.'.($slug === 'kling' ? 'png' : 'webp')) }}" alt="">
                            @elseif ($slug === 'pipl')
                                <img class="profile-detail" src="{{ asset('brands/pipl-detail.webp') }}" alt="">
                            @endif
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="wrap profile-body">
            <div>
                <h2>{{ $copy['heading'] ?? 'Что проверить до оплаты' }}</h2>
                <p>{{ $copy['text'] ?? 'Уточните сумму, валюту и период оплаты. Сверьте расчёт с итоговой суммой на странице заказа.' }}</p>
                @isset($card)
                    <a class="profile-link" href="{{ route('cards.show', $slug) }}#{{ $card['id'] }}">Все условия {{ $name }} →</a>
                @endisset
                @if (isset($company) || isset($shop))
                    <x-affiliate-link :slug="$slug" class="profile-link">Перейти в {{ $name }}</x-affiliate-link>
                @endif
            </div>
            <section class="profile-facts">
                @if (isset($product))
                    <h2>Подписки {{ $name }}</h2>
                    @if ($slug === 'kling')<p>Показана стоимость продления.</p>@endif
                    @forelse ($product->plans as $plan)
                        <a href="{{ route('catalog.plan', [$slug, $plan->slug]) }}">
                            <span>{{ str($plan->name)->chopEnd(' ('.$plan->period.')') }} · {{ $plan->period }}
                                @if ($verified = $plan->usdPrice()?->verified_on)
                                    <small>Проверено {{ $verified->format('d.m.Y') }}</small>
                                @endif
                            </span>
                            <b>{{ App\Http\Controllers\PlanOptions::price($plan) }} →</b>
                        </a>
                    @empty
                        <p>Опубликованных цен пока нет. Для расчёта укажите сумму своего счёта.</p>
                        <a href="{{ route('catalog.plan', ['service' => $slug, 'invoice' => 1]) }}">Рассчитать по счёту →</a>
                    @endforelse
                @elseif (isset($shop))
                    <h2>В витрине «{{ $name }}»</h2>
                    @if ($shop['date'])<p>Данные на {{ $shop['date'] }}</p>@endif
                    @forelse (collect($shop['items'])->groupBy('category') as $group => $offers)
                        <a href="{{ $link }}#{{ str($group)->slug() }}"><span>{{ $group }}</span><b>{{ $offers->count() }} →</b></a>
                    @empty
                        <p>Пока нет доступных предложений.</p>
                    @endforelse
                @elseif (isset($card))
                    <h2>Условия карты</h2>
                    <dl>
                        @foreach (['Выпуск' => $card['issue']] + $card['rows'] as $term => $value)
                            <div><dt>{{ $term }}</dt><dd>{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                    <p>Данные на {{ $card['checked'] }}</p>
                    @if (str_starts_with($card['source'], 'https://'))
                        <a href="{{ $card['source'] }}" rel="noopener noreferrer" target="_blank">Источник условий ↗</a>
                    @endif
                @else
                    <h2>Карты {{ $name }}</h2>
                    @foreach ($company['plans'] as $plan)
                        <a href="{{ App\Domains\Seo\PublicPages::cardPath($slug, $plan['id']) }}"><span>{{ $plan['name'] }}</span><b>Выпуск {{ $plan['issue'] }} →</b></a>
                    @endforeach
                    <p>{{ $company['checked'] }}</p>
                @endif
            </section>
        </div>
    </main>
</x-layout>
