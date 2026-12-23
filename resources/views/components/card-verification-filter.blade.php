@props(['verification', 'service' => null])

<nav class="verification-filter" aria-label="Верификация при оформлении карты">
    @foreach (['' => 'Все карты', 'without' => 'Без верификации', 'with' => 'С верификацией'] as $value => $title)
        <a href="{{ route($service ? 'cards.show' : 'cards.index', array_filter(['service' => $service, 'verification' => $value])) }}"
            @if (($verification ?? '') === $value) aria-current="page" @endif
        >{{ $title }}</a>
    @endforeach
</nav>
