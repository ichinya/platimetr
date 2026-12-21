<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Models\ProductPlan;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\Parser;
use UnexpectedValueException;

final class ParserRecords
{
    /**
     * @param  array<array-key,mixed>  $records
     * @return array<string,array<string,mixed>>
     */
    public function prepare(Parser $parser, array $records): array
    {
        if ($records === []) {
            throw new UnexpectedValueException('Парсер вернул пустой набор данных.');
        }
        ksort($records);
        $prepared = [];
        foreach ($records as $key => $record) {
            if (! is_string($key) || $key === '' || ! is_array($record) || $record === []) {
                throw new UnexpectedValueException('Результат не соответствует формату записей парсера.');
            }
            if ($parser instanceof CatalogParser) {
                $period = match ($record['period'] ?? null) {
                    'P1Y' => 'год',
                    'P1M' => 'месяц',
                    default => 'бессрочно',
                };
                $record['slug'] ??= ProductPlan::catalogSlug($parser->catalogPlanName($key), $period);
            }
            /** @var array<string,mixed> $record */
            $prepared[$key] = $this->normalize($record);
        }

        return $prepared;
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $record
     * @return array<TKey, mixed>
     */
    private function normalize(array $record): array
    {
        if (! array_is_list($record)) {
            ksort($record);
        }
        foreach ($record as $key => $value) {
            if (is_array($value)) {
                $record[$key] = $this->normalize($value);
            }
        }

        return $record;
    }
}
