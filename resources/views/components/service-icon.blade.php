@props(['slug', 'mark' => ''])

<span class="service-icon" data-icon="{{ $slug }}" aria-hidden="true">
    <svg focusable="false"><use href="{{ asset('services.svg') }}#{{ $slug }}"/></svg>
    <span>{{ $mark }}</span>
</span>
