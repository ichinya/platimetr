@props(['services', 'product'])

<section class="service-offers">
    <h2>Услуги посредников</h2>
    <p>Минимальные цены при оплате через СБП с учётом комиссии.</p>
    <div class="plan-options">
        @foreach ($services as ['kind' => $kind, 'minimum' => $minimum])
            <a class="plan-option" href="{{ route('catalog.service', ['service' => $product->slug, 'kind' => $kind->value]) }}">
                <span>{{ $kind->label() }}</span>
                <strong>от {{ number_format($minimum / 100, $minimum % 100 ? 2 : 0, ',', ' ') }} ₽</strong>
                <span class="shop-arrow" aria-hidden="true">→</span>
            </a>
        @endforeach
    </div>
</section>
