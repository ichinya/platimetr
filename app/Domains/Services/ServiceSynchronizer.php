<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Domains\Services\Data\ManualPlanData;
use App\Domains\Services\Data\PlanData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Support\ManualPricing;
use App\Parsers\Support\ParserHistory;
use App\Parsers\SyncMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnexpectedValueException;

final class ServiceSynchronizer
{
    public function __construct(private readonly MerchantOfferLinks $links, private readonly PlanPublication $publication) {}

    /**
     * Called under the same per-parser lock as collection.
     *
     * @return array{message: string, error: bool}
     */
    public function syncLatest(CatalogParser $parser, SyncMode $mode = SyncMode::Immediate): array
    {
        $runs = $parser instanceof ManualPricing
            ? DB::table('parser_runs')->where('parser_key', $parser->key())->where('product_slug', $parser->productSlug())
                ->whereNull('source_url')->whereIn('origin', ['admin', 'schedule'])
            : ParserHistory::onlineRuns($parser);

        $run = ParserHistory::latestSuccessful($runs);

        if ($run === null) {
            return ['message' => $parser instanceof ManualPricing
                ? 'Сначала проверьте встроенные тарифы.'
                : 'Нет успешной проверки сайта для синхронизации.', 'error' => true];
        }

        try {
            return DB::transaction(function () use ($parser, $run, $mode): array {
                $snapshot = $run->snapshot;
                if (! is_string($snapshot)) {
                    throw new UnexpectedValueException('Снимок тарифов не найден.');
                }

                $records = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($records) || $records === [] || count($records) !== $run->record_count) {
                    throw new UnexpectedValueException('Снимок не соответствует результату проверки.');
                }

                $plans = [];
                foreach ($records as $key => $record) {
                    if (! is_string($key) || ! is_array($record)) {
                        throw new UnexpectedValueException('Некорректная запись в снимке тарифов.');
                    }
                    $name = $parser->catalogPlanName($key);
                    /** @var array<string,mixed> $record */
                    $manual = $parser instanceof ManualPricing ? ManualPlanData::fromRecord($record, $name) : null;
                    $plans[] = PlanData::fromRecord($name, $record, $manual);
                }
                $verifiedOn = self::verifiedOn($run->snapshot_on, $run->checked_at);
                $result = $this->publication->apply($parser, $plans, $verifiedOn);
                if ($mode === SyncMode::Immediate) {
                    $this->links->relink();
                }
                $this->saveResult($run->id, $result);

                return $result;
            });
        } catch (Throwable $exception) {
            if (! $exception instanceof UnexpectedValueException) {
                report($exception);
            }

            $result = [
                'error' => true,
                'message' => $exception instanceof UnexpectedValueException
                    ? $exception->getMessage()
                    : 'Не удалось сохранить тарифы. Изменения каталога отменены.',
            ];
            $this->saveResult($run->id, $result);

            return $result;
        }
    }

    private static function verifiedOn(?string $snapshotOn, string $checkedAt): string
    {
        return $snapshotOn ?? Carbon::parse($checkedAt, 'UTC')->timezone('Asia/Yekaterinburg')->toDateString();
    }

    /** @param  array{message: string, error: bool}  $result */
    private function saveResult(int $id, array $result): void
    {
        DB::table('parser_runs')->where('id', $id)->update([
            'catalog_sync' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
