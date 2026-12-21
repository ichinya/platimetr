@php($type = \App\Domains\Merchants\OfferType::from($item['access']))
<p>
    <strong>{{ $item['format'] }}</strong>
    @if ($item['days'] ?? null) · {{ $item['days'] }} дн. @endif
    @if (($item['months'] ?? 0) > 1) · {{ $item['months'] }} мес. @endif
    @if ($item['kycIncluded']) · KYC включена @endif
    @if (isset($item['label']) && $item['label'] !== $item['title'])
        <small class="shop-note">В магазине — {{ $item['title'] }}</small>
    @endif
</p>
@if ($item['activationCode'] ?? false)
    <p>Продавец выдаёт CDK-код для самостоятельной активации.</p>
@elseif ($item['monthly'] ?? false)
    <p>Подписка на месяц на вашем аккаунте.</p>
@elseif ($type !== \App\Domains\Merchants\OfferType::Own || ! ($item['days'] ?? null))
    <p>{{ $type->description() }}</p>
@endif
@if ($item['warning'] ?? null)
    <p>{{ $item['warning'] }}</p>
@endif
