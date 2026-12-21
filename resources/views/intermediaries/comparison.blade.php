<x-find-layout
    :title="$kind->label().' для '.$product->name.' — цены посредников · Сравни оплату'"
    :description="$kind->description().' Сравните цены, наличие и условия у посредников для '.$product->name.'.'"
    entry="resources/css/find.css"
>
    <main id="main" class="plan-picker" tabindex="-1">
        <a class="back-link" href="{{ route('catalog.plan', ['service' => $product->slug]) }}">← {{ $product->name }}</a>
        <h1>
            <span class="product-mark {{ $product->slug }}" aria-hidden="true">{{ $product->mark }}</span>
            {{ $kind->label() }} для {{ $product->name }}
        </h1>
        <p class="lead">{{ $kind->description() }}</p>
        <section class="service-offers">
            <h2>Предложения посредников</h2>
            <p>Цены по СБП с учётом комиссии. Знак ≈ означает примерную сумму.</p>
            @include('intermediaries.offer-list')
        </section>
    </main>
</x-find-layout>
