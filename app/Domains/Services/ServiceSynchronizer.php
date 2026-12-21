<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Support\ManualPricing;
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
    public function syncLatest(CatalogParser $parser, bool $relink = true): array
    {
        $runs = DB::table('parser_runs')
            ->where('parser_key', $parser->key())
            ->where('product_slug', $parser->productSlug());

        if ($parser instanceof ManualPricing) {
            $runs->whereNull('source_url')->whereIn('origin', ['admin', 'schedule']);
        } else {
            $runs->whereNotNull('source_url');
        }

        /** @var object{id:int,checked_at:string,record_count:int}|null $run */
        $run = (clone $runs)->whereIn('status', ['baseline', 'changed', 'unchanged'])->latest('id')->first();

        if ($run === null) {
            return ['message' => $parser instanceof ManualPricing
                ? 'Сначала проверьте встроенные тарифы.'
                : 'Нет успешной проверки сайта для синхронизации.', 'error' => true];
        }

        try {
            return DB::transaction(function () use ($parser, $runs, $run, $relink): array {
                $snapshot = $runs->where('id', '<=', $run->id)
                    ->whereNotNull('snapshot')->latest('id')->value('snapshot');
                if (! is_string($snapshot)) {
                    throw new UnexpectedValueException('Снимок тарифов не найден.');
                }

                $records = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($records) || $records === [] || count($records) !== $run->record_count) {
                    throw new UnexpectedValueException('Снимок не соответствует результату проверки.');
                }

                /** @var array<string,array<string,mixed>> $records */
                $result = $this->publication->apply($parser, $records, Carbon::parse($run->checked_at, 'UTC')->toDateString());
                if ($relink) {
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

    /** @param  array{message: string, error: bool}  $result */
    private function saveResult(int $id, array $result): void
    {
        DB::table('parser_runs')->where('id', $id)->update([
            'catalog_sync' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
