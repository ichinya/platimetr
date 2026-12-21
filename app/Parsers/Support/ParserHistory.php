<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Contracts\Parser;
use App\Parsers\SyncMode;
use Illuminate\Support\Facades\DB;

final class ParserHistory
{
    /**
     * @param  array{parser_key:string,product_slug:string,origin:string}  $context
     * @param  array{source_url:?string,reference_url:?string,fallback_reason:?string}  $source
     * @param  array<string,array<string,mixed>>  $records
     */
    public function save(Parser $parser, array $context, array $source, array $records, string $json, SyncMode $mode): string
    {
        $origin = $context['origin'];
        $history = DB::table('parser_runs')->where('parser_key', $context['parser_key']);
        if ($parser instanceof LocalParser) {
            $history->whereIn('origin', $parser instanceof CatalogParser && $origin !== 'cli' ? ['admin', 'schedule'] : [$origin]);
        }
        $history = $source['source_url'] === null ? $history->whereNull('source_url') : $history->whereNotNull('source_url');
        /** @var string|null $previous */
        $previous = $history->whereNotNull('snapshot')->latest('id')->value('snapshot');

        /** @var array<string,mixed> $before */
        $before = json_decode($previous ?? '{}', true, flags: JSON_THROW_ON_ERROR);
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
            'status' => $status,
            'record_count' => count($records),
            'snapshot' => $status === 'unchanged' ? null : $json,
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
}
