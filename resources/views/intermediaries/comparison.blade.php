<x-layout :seo="$seo"
    :parents="[route('find') => 'Подписки', route('catalog.plan', $product->slug) => $product->name]" :crumb="$kind->label()"
    :title="$kind->label().' для '.$product->name.' — цены посредников'"
    :description="$kind->description().' Сравните цены, наличие и условия у посредников для '.$product->name.'.'"
    entry="resources/css/find.css"
>
    <main id="main" class="plan-picker" tabindex="-1">
        <a class="back-link" href="{{ route('catalog.plan', ['service' => $product->slug]) }}">← {{ $product->name }}</a>
        <h1>
            <x-service-icon :slug="$product->slug" :mark="$product->mark" />
            {{ $seo->heading ?? $kind->label().' для '.$product->name }}
        </h1>
        <p class="lead">{{ $kind->description() }}</p>
        <section class="service-offers">
            <h2>Предложения посредников</h2>
            <p>Цены по СБП с учётом комиссии. Знак ≈ означает примерную сумму.</p>
            @include('intermediaries.offer-list')
        </section>
    </main>
</x-layout>
