<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Providers;

use App\Domains\Merchants\BolotoQuote;
use App\Domains\Merchants\BolotoTerms;
use App\Domains\Merchants\Data\OfferData;
use App\Domains\Merchants\Data\OfferTermsData;
use App\Domains\Merchants\MerchantProvider;
use App\Domains\Merchants\OfferType;
use App\Parsers\Merchants\BolotoStore;
use Illuminate\Support\Str;

final class Boloto extends MerchantProvider
{
    public function __construct(private readonly BolotoStore $store) {}

    public function name(): string
    {
        return 'Болото';
    }

    public function genitiveName(): string
    {
        return 'Болота';
    }

    public function metadata(): array
    {
        return ['receipt' => BolotoQuote::RECEIPT];
    }

    public function paymentMethods(): array
    {
        return BolotoQuote::METHODS;
    }

    public function prices(OfferData $item): array
    {
        $quote = $item->terms->quote;
        if ($quote === null) {
            return [];
        }

        $prices = ['base' => $item->terms->priceKop];
        if ($quote['checkout'] ?? false) {
            $prices['card'] = $quote['card'];
        }
        if (($quote['receipt'] ?? false) || ($quote['checkout'] ?? false)) {
            $prices['sbp'] = $quote['sbp'];
        }

        return array_filter($prices);
    }

    /** @return array{date: string, items: list<OfferData>, source: string} */
    public function snapshot(): array
    {
        $catalog = $this->store->catalog();
        $catalog['items'] = array_map($this->offer(...), $catalog['items']);

        return $catalog + ['source' => $this->store->sourceUrl()];
    }

    /**
     * @param  array{category: string, title: string, priceKop: ?int, stock: int}  $item
     */
    private function offer(array $item): OfferData
    {
        $service = Str::slug($item['category']);
        $slug = BolotoStore::offerSlug($item['category'], $item['title']);
        [$base,$months,$plan,$type,$knownOwn] = BolotoTerms::resolve($service, $item['title']);
        $details = [
            'baseTitle' => $months === null ? $item['title'] : $base,
            'own' => $type === OfferType::Own,
            'monthly' => $knownOwn && $months === 1,
        ];
        if ($service === 'gemini' && $plan === 'Pro' && $months === 3) {
            $details['activationCode'] = true;
            $details['warning'] = 'Для активации нужен аккаунт Gmail возрастом от месяца с включённой двухэтапной аутентификацией (2FA). Не должно быть действующих или пробных подписок Google One или Gemini. Гарантия распространяется только на активацию кода.';
        }

        return new OfferData(
            slug: $slug,
            title: $item['title'],
            service: $service,
            category: $item['category'],
            plan: $plan,
            access: $type,
            terms: new OfferTermsData(
                priceKop: $item['priceKop'],
                quote: BolotoQuote::forOffer($service, $item['title'], $item['priceKop'], $item['stock']),
                kycIncluded: $type->includesKyc($item['title']),
                stock: $item['stock'],
                months: $months,
            ),
            details: $details,
        );
    }
}
