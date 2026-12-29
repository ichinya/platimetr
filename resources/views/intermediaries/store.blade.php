<x-layout :seo="$seo"
    :parents="[route('intermediaries.index') => 'Посредники']" :crumb="'Витрина «'.$name.'»'" :indexable="$activeType === null"
    :title="'Витрина «'.$name.'» — цены и наличие'"
    :description="'Предложения «'.$name.'» по категориям. Подписки, аккаунты и услуги верификации.'"
    entry="resources/css/find.css"
>
    <main id="main" class="shop-index" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.index') }}">← Посредники</a>
        <h1>{{ $seo->heading ?? 'Витрина «'.$name.'»' }}</h1>
        <a class="profile-link" href="{{ route('profiles.provider', $shop) }}">Как работает магазин →</a>
        @if ($counts->isEmpty())
            <p class="lead">{{ $date ? 'Сейчас нет доступных предложений.' : 'Пока нет проверенных данных о предложениях.' }}</p>
        @elseif (! $estimated)
            <p class="lead">Цены по СБП на {{ $date }} (Екатеринбург). Условия и другие способы оплаты указаны в карточках.</p>
        @else
            <p class="lead">Цены с комиссией СБП по данным на {{ $date }}. Выберите товар, чтобы посмотреть другие способы оплаты.</p>
        @endif
        @if ($counts->isNotEmpty())
            <x-affiliate-link :slug="$shop" class="affiliate-link">Открыть магазин</x-affiliate-link>
            <nav class="shop-nav shop-filters" aria-label="Тип предложения">
                <a href="{{ route('intermediaries.store', $shop) }}" @if ($activeType === null) aria-current="page" @endif>
                    Все <span>{{ $counts->sum() }}</span>
                </a>
                @foreach ($types as $type)
                    @if ($counts->has($type->value))
                        <a href="{{ route('intermediaries.store', ['shop' => $shop, 'type' => $type->value]) }}"
                            @if ($activeType === $type->value) aria-current="page" @endif>
                            {{ $type->label() }} <span>{{ $counts->get($type->value) }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
            @if ($groups->isEmpty())
                <p class="lead">У этого магазина пока нет предложений выбранного типа.</p>
            @endif
        @endif
        <div class="shop-directory">
            <nav class="shop-nav" aria-label="Категории товаров">
                @foreach ($groups as $category => $items)
                    <a href="#{{ str($category)->slug() }}">{{ $category }} <span>{{ $items->count() }}</span></a>
                @endforeach
            </nav>
            <div class="plan-groups">
                @foreach ($groups as $category => $items)
                    <section class="plan-group" id="{{ str($category)->slug() }}">
                        <h2>{{ $category }}</h2>
                        @include('intermediaries.offer-list')
                    </section>
                @endforeach
            </div>
        </div>
    </main>
</x-layout>
