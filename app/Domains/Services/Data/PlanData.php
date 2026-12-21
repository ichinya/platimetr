<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Domains\Services\PlanSlug;
use UnexpectedValueException;

final readonly class PlanData
{
    public string $slug;

    /**
     * @param  array{source_key?:string,tax_behavior?:string,page_price?:?array<string,mixed>}  $metadata
     */
    public function __construct(
        public string $name,
        public PlanPriceData $price,
        ?string $slug = null,
        public ?ManualPlanData $manual = null,
        public bool $fromReference = false,
        public array $metadata = [],
    ) {
        $this->slug = $slug ?? implode('', PlanSlug::slugParts($name, $price->period));
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $this->slug)) {
            throw new UnexpectedValueException("Проверьте слаг тарифа {$name}.");
        }
    }

    /** @param array<string,mixed> $record */
    public static function fromRecord(string $name, array $record, ?ManualPlanData $manual = null): self
    {
        if (isset($record['slug']) && ! is_string($record['slug'])) {
            throw new UnexpectedValueException("Проверьте слаг тарифа {$name}.");
        }

        /** @var array{source_key?:string,tax_behavior?:string,page_price?:?array<string,mixed>} $metadata */
        $metadata = array_intersect_key($record, array_flip(['source_key', 'tax_behavior', 'page_price']));

        return new self(
            name: $name,
            price: PlanPriceData::fromRecord($record, $name),
            slug: $record['slug'] ?? null,
            manual: $manual,
            fromReference: ($record['from_reference'] ?? false) === true,
            metadata: $metadata,
        );
    }

    /** @return array<string,mixed> */
    public function toRecord(): array
    {
        $record = [
            'slug' => $this->slug,
            'amount_minor' => $this->price->cents,
            'currency' => 'USD',
            'period' => $this->price->interval,
        ];
        if ($this->price->hasRegionalField) {
            $record['regional_prices'] = $this->price->regionalPrices;
        }
        if ($this->manual !== null) {
            $record['input_hash'] = $this->manual->hash;
            $record['verified_on'] = $this->manual->verifiedOn;
            $record['note'] = $this->manual->note;
        }
        if ($this->fromReference) {
            $record['from_reference'] = true;
        }

        return $record + $this->metadata;
    }
}
