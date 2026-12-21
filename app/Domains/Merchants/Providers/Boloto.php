<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Providers;

use App\Domains\Merchants\BolotoQuote;
use App\Domains\Merchants\BolotoTerms;
use App\Domains\Merchants\MerchantProvider;
use App\Domains\Merchants\OfferType;
use App\Parsers\Merchants\BolotoStore;
use Illuminate\Support\Str;

/** @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract */
final class Boloto extends MerchantProvider
{
    public function __construct(private readonly BolotoStore $store) {}

    public function name(bool $genitive = false): string
    {
        return $genitive ? 'Болота' : 'Болото';
    }

    public function metadata(): array
    {
        return ['fees' => BolotoQuote::FEES, 'receipt' => BolotoQuote::RECEIPT];
    }

    public function prices(array $item): array
    {
        $quote = $item['quote'];
        if ($quote === null) {
            return [];
        }

        $prices = ['base' => $item['priceKop']];
        if ($quote['checkout'] ?? false) {
            $prices['card'] = $quote['card'];
        }
        if (($quote['receipt'] ?? false) || ($quote['checkout'] ?? false)) {
            $prices['sbp'] = $quote['sbp'];
        }

        return array_filter($prices);
    }

    /** @return array{date: string, items: list<Offer>, source: string} */
    public function snapshot(): array
    {
        $catalog = $this->store->catalog();
        $catalog['items'] = array_map($this->offer(...), $catalog['items']);

        return $catalog + ['source' => $this->store->sourceUrl()];
    }

    /**
     * @param  array{category: string, title: string, priceKop: ?int, stock: int}  $item
     * @return Offer
     */
    private function offer(array $item): array
    {
        $service = Str::slug($item['category']);
        $slug = BolotoStore::offerSlug($item['category'], $item['title']);
        [$base,$months,$plan,$type,$knownOwn] = BolotoTerms::resolve($service, $item['title']);
        if ($service === 'gemini' && $plan === 'Pro' && $months === 3) {
            $item['activationCode'] = true;
            $item['warning'] = 'Для активации нужен аккаунт Gmail возрастом от месяца с включённой двухэтапной аутентификацией (2FA). Не должно быть действующих или пробных подписок Google One или Gemini. Гарантия распространяется только на активацию кода.';
        }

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
            'quote' => BolotoQuote::forOffer($service, $item['title'], $item['priceKop'], $item['stock']),
        ];
    }
}
