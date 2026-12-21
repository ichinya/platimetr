<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Data;

use App\Domains\Merchants\MerchantContract;
use App\Domains\Merchants\OfferType;
use UnexpectedValueException;

/**
 * @phpstan-import-type Offer from MerchantContract
 */
final readonly class OfferData
{
    /**
     * @param  array{
     *     baseTitle?: string, own?: bool, monthly?: bool, activationCode?: bool,
     *     sourceSlug?: string, available?: bool, cryptoKop?: ?int, warning?: ?string
     * }  $details
     */
    public function __construct(
        public string $slug,
        public string $title,
        public string $service,
        public string $category,
        public ?string $plan,
        public OfferType $access,
        public OfferTermsData $terms,
        public ?string $variant = null,
        public ?string $label = null,
        public array $details = [],
    ) {
        $key = $this->key();
        $months = $terms->months;
        $days = $terms->days;
        if (($months !== null && $months <= 0) || ($days !== null && $days <= 0) || ($months !== null && $days !== null)) {
            throw new UnexpectedValueException("Проверьте срок предложения {$key}.");
        }
        if ($terms->stock !== null && ($terms->stock > 0) !== ($terms->quote !== null)) {
            throw new UnexpectedValueException("Остаток и доступность предложения {$key} не совпадают.");
        }
        if ($terms->kycIncluded && ! in_array($access, [OfferType::Account, OfferType::AccountWithSubscription], true)) {
            throw new UnexpectedValueException("KYC можно включить только в предложение с аккаунтом ({$key}).");
        }
    }

    public function key(): string
    {
        return $this->variant ?? $this->slug;
    }

    public function asSeparateVariant(): self
    {
        if ($this->variant === null) {
            throw new UnexpectedValueException("Не указан вариант предложения {$this->slug}.");
        }

        return clone($this, ['slug' => $this->slug.'-'.$this->variant, 'plan' => null]);
    }

    /** @return Offer */
    public function toArray(): array
    {
        $terms = $this->terms;
        $item = [
            'slug' => $this->slug, 'title' => $this->title, 'service' => $this->service, 'category' => $this->category,
            'plan' => $this->plan, 'access' => $this->access->value, 'format' => $this->access->label(),
            'kycIncluded' => $terms->kycIncluded, 'priceKop' => $terms->priceKop, 'quote' => $terms->quote,
            'months' => $terms->months, 'days' => $terms->days, 'requirement' => $terms->requirement,
        ];
        if ($terms->stock !== null) {
            $item['stock'] = $terms->stock;
        }
        if ($terms->source !== null) {
            $item['source'] = $terms->source;
        }
        if ($this->variant !== null) {
            $item['variant'] = $this->variant;
        }
        if ($this->label !== null) {
            $item['label'] = $this->label;
        }

        return $item + $this->details;
    }
}
