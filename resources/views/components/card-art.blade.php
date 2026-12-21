@props(['service'])

<div class="card-art card-art-{{ $service['slug'] }}" aria-hidden="true">
    <strong>{{ $service['name'] }}</strong>
    @if (in_array(true, array_column($service['plans'], 'wallet'), true))
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <path d="M5 9q2 3 0 6M9 6q4 6 0 12M13 4q5 8 0 16M17 2q6 10 0 20"/>
        </svg>
    @endif
    <i></i>
    <span>USD</span>
</div>
