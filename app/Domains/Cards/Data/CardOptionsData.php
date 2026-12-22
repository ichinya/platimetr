<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

final readonly class CardOptionsData
{
    /**
     * @param  list<string>  $notes
     */
    public function __construct(
        public ?string $color = null,
        public CardSourceData $source = new CardSourceData,
        public CardTopUpData $topUp = new CardTopUpData,
        public array $notes = [],
        public bool $freeIssueCalendarMonth = false,
        public bool $freeActiveFirstYear = false,
        public int|float|null $renewalRub = null,
        public int|float|null $renewalUsd = null,
        public ?string $affiliateUrl = null,
        public string $status = 'estimate',
    ) {}

    public static function fromJson(?string $json): self
    {
        /** @var array<string,mixed> $values */
        $values = json_decode($json ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        $options = array_intersect_key($values, get_object_vars(new self));
        $options['source'] = new CardSourceData(...array_intersect_key($values, get_object_vars(new CardSourceData)));
        $options['topUp'] = new CardTopUpData(...array_intersect_key($values, get_object_vars(new CardTopUpData)));

        return new self(...$options);
    }

    /** @return array<string,mixed> */
    public function toArray(string $serviceName, ?string $checkedOn = null): array
    {
        $values = get_object_vars($this) + get_object_vars($this->source) + get_object_vars($this->topUp);
        unset($values['source'], $values['topUp'], $values['sourceUrl']);
        $values['sourceDate'] = $checkedOn ?? $this->source->sourceDate;
        $values['sourceLabel'] ??= $serviceName;
        $values['dateLabel'] ??= $values['sourceDate'] ?? 'Дата не указана';

        return $values;
    }
}
