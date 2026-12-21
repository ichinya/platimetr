@if ($item['links'])
    <nav class="catalog-links" aria-label="Связи с каталогом">
        @foreach ($item['links'] as $link)
            <div>
                <a href="{{ $link['productPath'] }}">{{ $link['product'] }}</a>
                @if ($link['planPath'])
                    <span aria-hidden="true"> / </span>
                    <a href="{{ $link['planPath'] }}">{{ $link['plan'] }}@if ($link['legacyName']) ({{ $link['legacyName'] }})@endif</a>
                @endif
            </div>
        @endforeach
    </nav>
@endif
