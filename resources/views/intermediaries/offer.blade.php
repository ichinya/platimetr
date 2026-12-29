<x-layout :seo="$seo"
    :parents="[route('intermediaries.index') => 'Посредники', route('intermediaries.store', $shop) => $name]"
    :crumb="$item['title']"
    :title="$item['title'].' · '.$name"
    :description="'Условия предложения '.$item['title'].' в магазине «'.$name.'».'"
    entry="resources/css/find.css"
>
    <main id="main" class="shop-offer" tabindex="-1">
        <a class="back-link" href="{{ route('intermediaries.store', $shop) }}">← {{ $name }}</a>
        <h1>{{ $seo->heading ?? $item['title'].' · '.$name }}</h1>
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
</x-layout>
