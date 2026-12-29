@php
    $title = $services ? 'Обзоры зарубежных сервисов' : 'Поставщики карт и посредники по оплате';
    $lead = $services
        ? 'Узнайте, что входит в подписку, как выбрать тариф и сколько стоит оплата в рублях.'
        : 'Сравните два способа оплаты. Посредник оформляет заказ, а с картой вы платите сервису самостоятельно.';
@endphp
<x-layout :seo="$seo" :title="$title" :description="$lead" :crumb="$services ? 'Сервисы' : 'Поставщики'" entry="resources/css/profiles.css">
    <main id="main" class="profile-index wrap" tabindex="-1">
        <h1>{{ $seo->heading ?? $title }}</h1>
        <p>{{ $lead }}</p>
        @foreach ($groups as $group => $items)
            @unless ($services)<h2>{{ $group }}</h2>@endunless
            <div class="profile-grid">
                @forelse ($items as $slug => $name)
                    @php($brand = config('profiles.brands.'.$slug))
                    <a class="profile-tile is-{{ $slug }}" href="{{ route($services ? 'profiles.service' : 'profiles.provider', $slug) }}">
                        @if ($brand)
                            <img class="profile-mark" src="{{ asset('brands/'.$brand['logo']) }}" alt="">
                        @endif
                        <strong>{{ $name }} <span aria-hidden="true">↗</span></strong>
                        <span>{{ $brand['label'] ?? 'Тарифы и способы оплаты' }}</span>
                    </a>
                @empty
                    <p>Пока нет опубликованных страниц.</p>
                @endforelse
            </div>
        @endforeach
        <a class="profile-link" href="{{ route($services ? 'find' : 'cards.index') }}">{{ $services ? 'Все тарифы подписок' : 'Сравнить карты' }} →</a>
    </main>
</x-layout>
