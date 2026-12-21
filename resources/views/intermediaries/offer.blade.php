<x-find-layout
    :title="$item['title'].' · '.$name.' — Сравни оплату'"
    :description="'Условия предложения '.$item['title'].' в магазине «'.$name.'».'"
    entry="resources/css/find.css"
>
    <main id="main" class="shop-offer" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.store', $shop) }}">← {{ $name }}</a>
        <h1>{{ $item['title'] }}</h1>
        @include('intermediaries.catalog-links')
        @include('intermediaries.format')
        @if ($item['quote'])
            <h2>По СБП — {{ $rub($item['quote']['sbp']) }}</h2>
            <p>Цена на {{ $date }}. Проверьте сумму перед оплатой.</p>
            <a href="{{ $item['source'] ?? $source }}" target="_blank" rel="noopener noreferrer">Открыть предложение ↗</a>
        @else
            <p>Нет в наличии</p>
        @endif
    </main>
</x-find-layout>
