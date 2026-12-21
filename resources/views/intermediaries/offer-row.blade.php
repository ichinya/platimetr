<a class="plan-option" href="{{ $item['path'] }}">
    @if ($grouped)
        <span>Оплата за {{ $item['months'] }} мес.</span>
    @else
        <span>{{ $item['label'] ?? $item['baseTitle'] ?? $item['title'] }}
            <small class="shop-note">
                {{ $item['merchant'] ?? $item['format'] }}
                @if ($item['kycIncluded'] && ! isset($item['merchant'])) · KYC включена @endif
                @if ($item['days'] ?? null) · {{ $item['days'] }} дн. @endif
                @if (isset($item['months'])) · {{ $item['months'] }} мес. @endif
                @if (isset($item['checked'])) · {{ $item['checked'] }} @endif
            </small>
        </span>
    @endif
    @php($quote = $item['quote'])
    @php($sbp = $quote['sbp'])
    @php($estimatedSbp = isset($quote['sbpFee']) && ! ($quote['receipt'] ?? false) && ! ($quote['checkout'] ?? false))
    <strong>{{ $estimatedSbp ? '≈ ' : '' }}{{ number_format($sbp / 100, $sbp % 100 ? 2 : 0, ',', ' ') }} ₽
        @if (($item['months'] ?? 0) > 1)
            @php($perMonth = (int) round($sbp / $item['months']))
            <small class="shop-note">≈ {{ number_format($perMonth / 100, $perMonth % 100 ? 2 : 0, ',', ' ') }} ₽/мес.</small>
        @endif
    </strong>
    <span class="shop-arrow" aria-hidden="true">→</span>
</a>
