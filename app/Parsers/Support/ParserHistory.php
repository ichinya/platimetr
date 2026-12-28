<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasHtmlFallback;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Contracts\Parser;
use App\Parsers\Rates\CbrUsdRate;
use App\Parsers\SyncMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** @phpstan-type Run object{id:int,checked_at:string,snapshot_on:?string,source_url:?string,reference_url:?string,record_count:int,snapshot:?string} */
final class ParserHistory
{
    private static function history(Parser $parser, string $origin, ?string $url): Builder
    {
        if ($url !== null) {
            return self::onlineRuns($parser);
        }

        $runs = DB::table('parser_runs')->where('parser_key', $parser->key())
            ->where('product_slug', $parser->productSlug())->whereNull('source_url');
        if ($parser instanceof LocalParser) {
            $runs->whereIn('origin', $parser instanceof CatalogParser && $origin !== 'cli' ? ['admin', 'schedule'] : [$origin]);
        }

        return $runs;
    }

    /**
     * @param  array{parser_key:string,product_slug:string,origin:string}  $context
     * @param  array{source_url:?string,reference_url:?string,fallback_reason:?string}  $source
     * @param  array<string,array<string,mixed>>  $records
     */
    public function save(Parser $parser, array $context, array $source, array $records, string $json, SyncMode $mode, ?string $snapshotOn = null): string
    {
        $origin = $context['origin'];
        $history = self::history($parser, $origin, $source['source_url']);
        /** @var object{snapshot:string,snapshot_on:?string}|null $previous */
        $previous = $history->whereNotNull('snapshot')->latest('id')->first(['snapshot', 'snapshot_on']);

        $before = json_decode($previous->snapshot ?? '{}', true);
        if (! is_array($before)) {
            $previous = null;
            $before = [];
        }
        $changed = array_keys(array_filter(
            $records + $before,
            static fn (string|int $key): bool => ($records[$key] ?? null) !== ($before[$key] ?? null),
            ARRAY_FILTER_USE_KEY,
        ));

        $status = match (true) {
            $previous === null => 'baseline',
            $changed === [] => 'unchanged',
            default => 'changed',
        };
        $run = $context + $source + [
            'checked_at' => now(),
            'snapshot_on' => $snapshotOn,
            'status' => $status,
            'record_count' => count($records),
            'snapshot' => self::needsSnapshot($parser, $status, $previous?->snapshot_on, $snapshotOn) ? $json : null,
            'changed_keys' => $status === 'changed' ? json_encode($changed, JSON_THROW_ON_ERROR) : null,
        ];
        DB::transaction(static function () use ($run, $parser, $origin, $source, $mode): void {
            DB::table('parser_runs')->insert($run);
            if ($parser instanceof MerchantParser && $parser->shouldSync($origin, $source['source_url'])) {
                app(MerchantSynchronizer::class)->sync($parser->productSlug());
            }
            if ($mode === SyncMode::Immediate && $source['source_url'] !== null && ! $parser instanceof CatalogParser && ! $parser instanceof MerchantParser) {
                app(CardSynchronizer::class)->sync($parser);
            }
        });

        return $status;
    }

    private static function needsSnapshot(Parser $parser, string $status, ?string $previous, ?string $current): bool
    {
        return $status !== 'unchanged' || ($parser instanceof LocalParser && $previous !== $current);
    }

    /**
     * An unchanged check keeps its date and reuses the most recent successful payload in the same scope.
     *
     * @return Run|null
     */
    public static function latestSuccessful(Builder $scope, ?Builder $checks = null): ?object
    {
        $statuses = ['baseline', 'changed', 'unchanged'];
        /** @var Run|null $run */
        $run = (clone ($checks ?? $scope))->whereIn('status', $statuses)->latest('id')
            ->first(['id', 'checked_at', 'snapshot_on', 'source_url', 'reference_url', 'record_count', 'snapshot']);
        if ($run !== null && $run->snapshot === null) {
            /** @var string|null $snapshot */
            $snapshot = (clone $scope)->whereIn('status', $statuses)->where('id', '<', $run->id)
                ->whereNotNull('snapshot')->latest('id')->value('snapshot');

            /** @var Run */
            return (object) (['snapshot' => $snapshot] + (array) $run);
        }

        return $run;
    }

    public static function onlineRuns(Parser $parser): Builder
    {
        $runs = DB::table('parser_runs')->where('parser_key', $parser->key())
            ->where('product_slug', $parser->productSlug());
        if ($parser instanceof CbrUsdRate) {
            return $runs->where('source_url', 'like', CbrUsdRate::SOURCE.'?date_req=%')->whereNull('reference_url');
        }
        $sources = $parser instanceof HasSourceComparison
            ? $parser->sourcePairs()
            : [$parser->sourceUrl() => $parser instanceof HasPricingReference ? $parser->referenceUrl() : null];
        if ($parser instanceof HasHtmlFallback) {
            $sources[$parser->fallbackUrl()] = null;
        }

        return $runs->where(static function (Builder $query) use ($sources): void {
            foreach ($sources as $source => $reference) {
                $query->orWhere(static function (Builder $pair) use ($source, $reference): void {
                    $pair->where('source_url', $source)->where('reference_url', $reference);
                });
            }
        });
    }

    /** @return array{checked_on:string,source_url:string,reference_url:?string,terms:array<string,array<string,mixed>>}|null */
    public static function latestSnapshot(Parser $parser): ?array
    {
        $run = self::latestSuccessful(self::onlineRuns($parser));
        if ($run === null || $run->source_url === null || $run->snapshot === null) {
            return null;
        }
        /** @var array<string,array<string,mixed>> $terms */
        $terms = json_decode($run->snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'checked_on' => Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y'),
            'source_url' => $run->source_url, 'reference_url' => $run->reference_url,
            'terms' => $terms,
        ];
    }
}
