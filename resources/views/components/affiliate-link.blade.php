@props(['slug'])

@if ($url = config('affiliates.'.$slug))
    <a {{ $attributes }} href="{{ $url }}" target="_blank" rel="sponsored noopener noreferrer">{{ $slot }} ↗</a>
@endif
