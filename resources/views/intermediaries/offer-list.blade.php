<div class="plan-options">
    @foreach ($items->groupBy(static fn (array $offer): string => isset($offer['months'])
        ? $offer['access'].'|'.$offer['baseTitle'] : $offer['path']) as $variants)
        @if ($variants->count() > 1)
            @php($terms = $variants->sortBy('months'))
            @php($first = $terms->first())
            <div class="offer-terms">
                <h4><a href="{{ $first['path'] }}">{{ $first['baseTitle'] }}</a>
                    <small class="shop-note">
                        {{ $first['merchant'] ?? $first['format'] }}
                        @if (isset($first['checked'])) · {{ $first['checked'] }} @endif
                    </small>
                </h4>
                @foreach ($terms as $item)
                    @include('intermediaries.offer-row', ['grouped' => true])
                @endforeach
            </div>
        @else
            @include('intermediaries.offer-row', ['item' => $variants->first(), 'grouped' => false])
        @endif
    @endforeach
</div>
