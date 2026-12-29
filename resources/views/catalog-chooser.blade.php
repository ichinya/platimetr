<section class="chooser">
    <h1>{{ $seo->heading ?? 'Все сервисы' }}</h1>
    <p class="lead">Выберите сервис, чтобы посмотреть тарифы и способы оплаты.
        <a class="profile-link" href="{{ route('profiles.services') }}">Обзоры сервисов →</a>
    </p>
    <form class="catalog-search" id="choose-product" role="search" method="get" action="{{ route('find') }}" hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>
        </svg>
        <input name="q" required maxlength="100" aria-label="Название сервиса" placeholder="Поиск по сервисам" autocomplete="off">
        <button class="button button-primary" type="submit">Найти</button>
    </form>
    <div class="product-choices" aria-live="polite">
        @foreach ($products as $item)
            <a href="{{ $item['path'] }}" data-slug="{{ $item['slug'] }}">
                <x-service-icon :slug="$item['slug']" :mark="$item['mark'] ?: mb_substr($item['name'], 0, 1)" />
                {{ $item['name'] }}<span aria-hidden="true">↗</span>
            </a>
        @endforeach
    </div>
    <a class="own-invoice" href="{{ route('find', ['product' => 'custom']) }}">Рассчитать оплату по своему счёту →</a>
</section>
