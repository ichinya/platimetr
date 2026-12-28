<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Domains\Services\Data\PlanData;
use App\Domains\Services\ServiceSynchronizer;
use App\Domains\SnapshotData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\Parser;
use App\Parsers\Support\ParserHistory;
use App\Parsers\Support\ParserInput;
use App\Parsers\Support\ParserResultData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;
use UnexpectedValueException;

/** @phpstan-type CheckResult array{status:string,records:array<string,array<string,mixed>>,error:?string,source_url:?string,reference_url:?string,fallback_reason:?string,snapshot_on?:?string,sync?:array{message:string,error:bool}} */
final class ParserRunner
{
    public function __construct(
        private readonly ParserInput $input,
        private readonly ParserHistory $history,
        private readonly ServiceSynchronizer $services,
    ) {}

    /** @return array{message: string, error: bool} */
    public function sync(CatalogParser $parser): array
    {
        /** @var array{message:string,error:bool}|false $result */
        $result = Cache::lock('parser:'.$parser->key(), 60)->get(
            fn (): array => $this->services->syncLatest($parser)
        );

        return $result ?: ['message' => 'Этот парсер уже выполняет проверку.', 'error' => true];
    }

    /** @return CheckResult */
    public function check(Parser $parser, string $origin, ?string $snapshot = null, ?string $reference = null, SyncMode $mode = SyncMode::Immediate): array
    {
        /** @var CheckResult|false $result */
        $result = Cache::lock('parser:'.$parser->key(), $parser instanceof HasSourceComparison ? 100 : 60)->get(
            fn (): array => $this->run($parser, $origin, $snapshot, $reference, $mode)
        );

        return $result === false
            ? ['status' => 'busy', 'records' => [], 'error' => 'Этот парсер уже выполняет проверку.', 'source_url' => null, 'reference_url' => null, 'fallback_reason' => null]
            : $result;
    }

    /** @return CheckResult */
    private function run(Parser $parser, string $origin, ?string $snapshot, ?string $reference, SyncMode $mode): array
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
            $result = $this->input->read($parser, $origin, $snapshot, $reference, $source);
            $records = $this->toSnapshot($parser, $result);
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

        $snapshotOn = $result instanceof ParserResultData ? $result->snapshotOn : null;
        $status = $this->history->save($parser, $context, $source, $records, $json, $mode, $snapshotOn);
        $result = $source + ['status' => $status, 'records' => $records, 'error' => null, 'snapshot_on' => $snapshotOn];
        if ($parser instanceof CatalogParser && ($source['source_url'] !== null || $parser instanceof LocalParser)
            && in_array($origin, ['admin', 'schedule'], true)) {
            $result['sync'] = $this->services->syncLatest($parser, $mode);
        }

        return $result;
    }

    /**
     * @param  SnapshotData<array<array-key,array<string,mixed>|PlanData>>  $result
     * @return array<string,array<string,mixed>>
     */
    private function toSnapshot(Parser $parser, SnapshotData $result): array
    {
        $records = $result->toRecords();
        if ($records === []) {
            throw new UnexpectedValueException('Парсер вернул пустой набор данных.');
        }
        ksort($records);
        $prepared = [];
        foreach ($records as $key => $record) {
            if ($parser instanceof CatalogParser) {
                if (! $record instanceof PlanData) {
                    throw new UnexpectedValueException('Парсер тарифов должен вернуть PlanData.');
                }
                $record = $record->toRecord();
            }
            if (! is_string($key) || $key === '' || ! is_array($record) || $record === []) {
                throw new UnexpectedValueException('Результат не соответствует формату записей парсера.');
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
            if (! is_array($value)) {
                continue;
            }

            $record[$key] = $this->normalize($value);
        }

        return $record;
    }
}
