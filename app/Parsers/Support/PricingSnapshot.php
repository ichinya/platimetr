<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\PlanData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\Parser;
use App\Parsers\Services\CodexPricing;
use App\Parsers\Services\CursorPricing;
use App\Parsers\Services\GrokPricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use JsonException;
use UnexpectedValueException;

final class PricingSnapshot
{
    /** @phpstan-assert-if-true CatalogParser $parser */
    public static function supports(Parser $parser): bool
    {
        return $parser instanceof CodexPricing || $parser instanceof CursorPricing || $parser instanceof GrokPricing;
    }

    /** @return ParserResultData<array<string,PlanData>> */
    public static function load(CatalogParser $parser): ParserResultData
    {
        $file = app_path('Parsers/Services/'.$parser->productSlug().'.json');
        $snapshot = File::json($file, JSON_THROW_ON_ERROR);
        $date = $snapshot['verified_on'] ?? null;
        $reference = $parser instanceof HasPricingReference ? $parser->referenceUrl() : null;
        if (($snapshot['parser_key'] ?? null) !== $parser->key() || ($snapshot['source_url'] ?? null) !== $parser->sourceUrl()
            || ($snapshot['reference_url'] ?? null) !== $reference || ! is_string($date)
            || ! Carbon::hasFormat($date, 'Y-m-d') || Carbon::parse($date)->toDateString() !== $date
            || $date > now('Asia/Yekaterinburg')->toDateString()) {
            throw new UnexpectedValueException('Проверьте источник и дату резервного снимка.');
        }

        $count = $parser instanceof CodexPricing ? 6 : 9;
        $recent = self::latestOnline($parser, $date, $count);
        if ($recent !== null) {
            return $recent;
        }

        return self::restore($parser, $snapshot['records'] ?? null, $date, $count);
    }

    /** @return ParserResultData<array<string,PlanData>>|null */
    private static function latestOnline(CatalogParser $parser, string $date, int $count): ?ParserResultData
    {
        $runs = ParserHistory::onlineRuns($parser);
        $run = ParserHistory::latestSuccessful($runs, (clone $runs)->whereNull('snapshot_on'));
        if ($run === null || $run->snapshot === null || $run->record_count !== $count) {
            return null;
        }
        $verified = Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->toDateString();
        if ($verified < $date) {
            return null;
        }

        try {
            return self::restore($parser, json_decode($run->snapshot, true, flags: JSON_THROW_ON_ERROR), $verified, $count);
        } catch (JsonException|UnexpectedValueException) {
            return null;
        }
    }

    /** @return ParserResultData<array<string,PlanData>> */
    private static function restore(CatalogParser $parser, mixed $records, string $date, int $count): ParserResultData
    {
        if (! is_array($records) || count($records) !== $count) {
            throw new UnexpectedValueException('Неполный резервный снимок тарифов.');
        }
        $plans = [];
        foreach ($records as $key => $record) {
            if (! is_string($key) || ! is_array($record)) {
                throw new UnexpectedValueException('Некорректная запись резервного снимка.');
            }
            /** @var array<string,mixed> $record */
            $plan = PlanData::fromRecord($parser->catalogPlanName($key), $record);
            $period = match ($plan->price->interval) {
                'P1Y' => 'year',
                'P1M' => 'month',
                default => 'free',
            };
            if (! str_ends_with($key, '.'.$period)) {
                throw new UnexpectedValueException('Период тарифа не соответствует резервному снимку.');
            }
            $plans[$key] = $plan;
        }

        return new ParserResultData($plans, $date);
    }
}
