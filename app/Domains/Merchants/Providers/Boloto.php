<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Providers;

use App\Domains\Merchants\MerchantProvider;
use App\Domains\Merchants\OfferType;
use App\Parsers\Merchants\BolotoStore;
use Illuminate\Support\Str;

final class Boloto extends MerchantProvider
{
    private const array RECEIPT = ['title' => 'ChatGPT Pro 200/X20', 'priceKop' => 1570000, 'paidKop' => 1664200];

    private const array CHECKOUT = ['title' => 'Gemini Pro', 'priceKop' => 199000, 'sbpKop' => 210940, 'cardKop' => 212930];

    private const array FEES = [
        'sbp' => (self::RECEIPT['paidKop'] - self::RECEIPT['priceKop']) * 100 / self::RECEIPT['priceKop'],
        'card' => (self::CHECKOUT['cardKop'] - self::CHECKOUT['priceKop']) * 100 / self::CHECKOUT['priceKop'],
        'crypto' => 3,
    ];

    private const array PLANS = [
        'chatgpt' => [
            'ChatGPT Plus' => 'Plus', 'ChatGPT Go' => 'Go', 'ChatGPT Pro 100/X10' => 'Pro 100',
            'ChatGPT Pro 200/X20' => 'Pro 200', 'ChatGPT Pro 500/X50' => 'Pro 500',
        ],
        'suno' => ['Suno Pro' => 'Pro', 'Suno Premier' => 'Premier', 'Suno Platinum' => 'Platinum'],
        'claude' => ['Claude Pro' => 'Pro', 'Claude Max 5x' => 'Max', 'Claude Max 20x' => 'Ultra'],
        'gemini' => ['Gemini Pro' => 'Pro', 'Gemini Plus' => 'Plus'],
        'grok' => ['Grok Plus' => 'Plus', 'Grok Premium' => 'Premium', 'Grok Super' => 'Super', 'Grok Ultra' => 'Ultra'],
        'cursor' => ['Cursor Plus' => 'Plus', 'Cursor Premium' => 'Premium', 'Cursor Super' => 'Super', 'Cursor Ultra' => 'Ultra'],
        'kimi' => ['Kimi Plus' => 'Plus', 'Kimi Pro' => 'Pro', 'Kimi Max' => 'Max', 'Kimi Ultra' => 'Ultra'],
        'opencode' => ['OpenCode Go' => 'Go', 'OpenCode Go Plus' => 'Go Plus'],
        'perplexity' => ['Perplexity Pro' => 'Pro', 'Perplexity Max' => 'Max'],
    ];

    public function __construct(private readonly BolotoStore $store) {}

    public function name(bool $genitive = false): string
    {
        return $genitive ? 'Болота' : 'Болото';
    }

    public function metadata(): array
    {
        return ['fees' => self::FEES, 'receipt' => self::RECEIPT];
    }

    public function prices(array $item): array
    {
        $prices = ['base' => $item['priceKop']];
        $quote = $item['quote'];
        if ($quote['checkout'] ?? false) {
            $prices['card'] = $quote['card'];
        }
        if (($quote['receipt'] ?? false) || ($quote['checkout'] ?? false)) {
            $prices['sbp'] = $quote['sbp'];
        }

        return array_filter($prices);
    }

    /** @return array{date: string, items: list<array<string, mixed>>, source: string} */
    public function snapshot(): array
    {
        $catalog = $this->store->catalog();
        $catalog['items'] = array_map($this->offer(...), $catalog['items']);

        return $catalog + ['source' => $this->store->sourceUrl()];
    }

    /** @return array{string, ?int} */
    private function splitTerm(string $title): array
    {
        if (! preg_match('/^(.+?)\s+(?:на\s+)?(?:(\d+)\s*(мес(?:яц(?:а|ев)?)?\.?|год(?:а)?|лет)|((?:полтора|1[.,]5)\s+года|год))$/iuD', $title, $parts)) {
            return [$title, null];
        }
        if (isset($parts[4])) {
            return [$parts[1], mb_strtolower($parts[4]) === 'год' ? 12 : 18];
        }

        $months = (int) $parts[2] * (str_starts_with(mb_strtolower($parts[3]), 'мес') ? 1 : 12);

        return is_int($months) && $months > 0 ? [$parts[1], $months] : [$title, null];
    }

    /**
     * @param  array{category: string, title: string, priceKop: ?int, stock: int}  $item
     * @return array<string, mixed>
     */
    private function offer(array $item): array
    {
        $service = Str::slug($item['category']);
        $slug = BolotoStore::offerSlug($item['category'], $item['title']);
        $pro = $service === 'chatgpt' && $item['title'] === self::RECEIPT['title'];
        $gemini = $service === 'gemini' && $item['title'] === self::CHECKOUT['title'];
        [$base, $months] = $this->splitTerm($item['title']);
        $knownOwn = ($service === 'gemini' && $base === self::CHECKOUT['title']) || $pro;
        $type = OfferType::classify($item['title'], $knownOwn ? OfferType::Own : OfferType::Unknown);
        $plan = in_array($type, [OfferType::Own, OfferType::Unknown], true)
            ? (self::PLANS[$service][$base] ?? null) : null;
        $months = $plan === null ? null : ($months ?? ($knownOwn ? 1 : null));
        $price = $item['priceKop'];

        return $item + [
            'slug' => $slug,
            'service' => $service,
            'plan' => $plan,
            'months' => $months,
            'baseTitle' => $months === null ? $item['title'] : $base,
            'own' => $type === OfferType::Own,
            'monthly' => $knownOwn && $months === 1,
            'access' => $type->value,
            'format' => $type->label(),
            'kycIncluded' => $type->includesKyc($item['title']),
            'quote' => $price === null || $item['stock'] < 1 ? null : $this->quote(
                $price, $pro && $price === self::RECEIPT['priceKop'], $gemini && $price === self::CHECKOUT['priceKop'],
            ),
        ];
    }

    /** @return array{sbpFee: int, cardFee: int, receipt: bool, checkout: bool, sbp: int, card: int, crypto: int} */
    private function quote(int $price, bool $receipt, bool $checkout): array
    {
        $charge = static fn (string $method): int => intdiv($price * self::FEES[$method] + 50, 100);
        $sbp = match (true) {
            $receipt => self::RECEIPT['paidKop'],
            $checkout => self::CHECKOUT['sbpKop'],
            default => $price + $charge('sbp'),
        };
        $card = $checkout ? self::CHECKOUT['cardKop'] : $price + $charge('card');

        return [
            'sbpFee' => $sbp - $price, 'cardFee' => $card - $price,
            'receipt' => $receipt, 'checkout' => $checkout,
            'sbp' => $sbp, 'card' => $card, 'crypto' => $price - $charge('crypto'),
        ];
    }
}
