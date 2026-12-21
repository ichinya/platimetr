<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Domains\Services\ServiceSynchronizer;
use App\Models\ProductPlan;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasHtmlFallback;
use App\Parsers\Contracts\HasJsonRequest;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Contracts\Parser;
use App\Parsers\Support\SourceDownloader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;
use UnexpectedValueException;

final class ParserRunner
{
    public function __construct(
        private readonly SourceDownloader $downloader,
        private readonly ServiceSynchronizer $services,
    ) {}

    /** @return array{message: string, error: bool} */
    public function sync(CatalogParser $parser): array
    {
        return Cache::lock('parser:'.$parser->key(), 60)->get(
            fn (): array => $this->services->syncLatest($parser)
        ) ?: ['message' => 'Этот парсер уже выполняет проверку.', 'error' => true];
    }

    /**
     * @return array{status: string, records: array<string, array<string, mixed>>, error: ?string, source_url: ?string, reference_url: ?string, fallback_reason: ?string, sync?: array{message: string, error: bool}}
     */
    public function check(Parser $parser, string $origin, ?string $snapshot = null, ?string $reference = null, bool $batch = false): array
    {
        $result = Cache::lock('parser:'.$parser->key(), $parser instanceof HasSourceComparison ? 100 : 60)->get(
            fn (): array => $this->run($parser, $origin, $snapshot, $reference, $batch)
        );

        return $result === false
            ? ['status' => 'busy', 'records' => [], 'error' => 'Этот парсер уже выполняет проверку.', 'source_url' => null, 'reference_url' => null, 'fallback_reason' => null]
            : $result;
    }

    /**
     * @return array{status: string, records: array<string, array<string, mixed>>, error: ?string, source_url: ?string, reference_url: ?string, fallback_reason: ?string, sync?: array{message: string, error: bool}}
     */
    private function run(Parser $parser, string $origin, ?string $snapshot, ?string $reference, bool $batch): array
    {
        $context = [
            'parser_key' => $parser->key(),
            'product_slug' => $parser->productSlug(),
            'origin' => $origin,
        ];

        $source = [
            'source_url' => $snapshot === null && ! $parser instanceof LocalParser ? $parser->sourceUrl() : null,
            'reference_url' => null,
            'fallback_reason' => null,
        ];

        try {
            if ($source['source_url'] !== null) {
                try {
                    $snapshot = $this->downloader->download(
                        $parser->sourceUrl(),
                        $parser::ACCEPT,
                        $parser instanceof HasJsonRequest ? $parser->jsonRequest() : null,
                    );
                } catch (UnexpectedValueException $exception) {
                    if (! $parser instanceof HasHtmlFallback) {
                        throw $exception;
                    }

                    $source['source_url'] = $parser->fallbackUrl();
                    $source['fallback_reason'] = $exception->getMessage();
                    $snapshot = $this->downloader->download($parser->fallbackUrl(), 'text/html');
                }
            }

            $records = match (true) {
                $parser instanceof LocalParser => $parser->parseLocal($snapshot, $origin),
                $parser instanceof HasHtmlFallback && $source['fallback_reason'] !== null => $parser->parseFallback($snapshot),
                default => $parser->parse($snapshot),
            };
            if ($parser instanceof HasPricingReference) {
                if ($source['source_url'] !== null) {
                    $source['reference_url'] = $parser->referenceUrl();
                    try {
                        $reference = $this->downloader->download($parser->referenceUrl(), $parser::REFERENCE_ACCEPT);
                    } catch (UnexpectedValueException $exception) {
                        throw new UnexpectedValueException('Не удалось сверить тарифы. '.$exception->getMessage(), previous: $exception);
                    }
                }
                if ($reference === null) {
                    throw new UnexpectedValueException('Для локальной проверки нужен второй файл для сверки с источником.');
                }
                $records = $parser->applyReference($records, $reference);
            }
            if ($source['source_url'] !== null && $parser instanceof HasSourceComparison) {
                $records = $parser->compareSources($records, $this->downloader);
            }

            if ($records === []) {
                throw new UnexpectedValueException('Парсер вернул пустой набор данных.');
            }
            ksort($records);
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
                $records[$key] = $this->normalize($record);
            }
            $json = json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        } catch (Throwable $exception) {
            $error = match (true) {
                $exception instanceof JsonException => 'Некорректный JSON. Проверка не завершена.',
                $exception instanceof UnexpectedValueException => $exception->getMessage(),
                default => 'Ошибка парсера. Подробности в журнале приложения.',
            };
            if (! ($exception instanceof JsonException || $exception instanceof UnexpectedValueException)) {
                report($exception);
            }

            DB::table('parser_runs')->insert($context + $source + [
                'checked_at' => now(),
                'status' => 'failed',
                'error' => $error,
            ]);

            return $source + ['status' => 'failed', 'records' => [], 'error' => $error];
        }

        $history = DB::table('parser_runs')->where('parser_key', $context['parser_key']);
        if ($parser instanceof LocalParser) {
            $history->whereIn('origin', $parser instanceof CatalogParser && $origin !== 'cli' ? ['admin', 'schedule'] : [$origin]);
        }
        if ($source['source_url'] === null) {
            $history->whereNull('source_url');
        } else {
            $history->whereNotNull('source_url');
        }
        $previous = $history->whereNotNull('snapshot')->latest('id')->value('snapshot');

        $before = $previous === null ? [] : json_decode($previous, true, flags: JSON_THROW_ON_ERROR);
        $changed = [];
        foreach (array_keys($records + $before) as $key) {
            if (($records[$key] ?? null) !== ($before[$key] ?? null)) {
                $changed[] = $key;
            }
        }

        $status = $previous === null ? 'baseline' : ($changed === [] ? 'unchanged' : 'changed');
        $run = $context + $source + [
            'checked_at' => now(),
            'status' => $status,
            'record_count' => count($records),
            'snapshot' => $status === 'unchanged' ? null : $json,
            'changed_keys' => $status === 'changed' ? json_encode($changed, JSON_THROW_ON_ERROR) : null,
        ];
        DB::transaction(static function () use ($run, $parser, $origin, $source, $batch): void {
            DB::table('parser_runs')->insert($run);
            if ($parser instanceof MerchantParser && $parser->shouldSync($origin, $source['source_url'])) {
                app(MerchantSynchronizer::class)->sync($parser->productSlug());
            }
            if (! $batch && $source['source_url'] !== null && ! $parser instanceof CatalogParser && ! $parser instanceof MerchantParser) {
                app(CardSynchronizer::class)->sync($parser);
            }
        });

        $result = $source + ['status' => $status, 'records' => $records, 'error' => null];
        if ($parser instanceof CatalogParser && ($source['source_url'] !== null || $parser instanceof LocalParser)
            && in_array($origin, ['admin', 'schedule'], true)) {
            $result['sync'] = $this->services->syncLatest($parser, relink: ! $batch);
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @return array<array-key, mixed>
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
