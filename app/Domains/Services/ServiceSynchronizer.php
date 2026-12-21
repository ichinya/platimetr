<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Rates\CbrUsdRate;
use App\Parsers\Support\ManualPricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnexpectedValueException;

final class ServiceSynchronizer
{
    public function __construct(private readonly MerchantOfferLinks $links) {}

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
                if ($snapshot === null) {
                    throw new UnexpectedValueException('Снимок тарифов не найден.');
                }

                $records = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($records) || $records === [] || count($records) !== $run->record_count) {
                    throw new UnexpectedValueException('Снимок не соответствует результату проверки.');
                }

                $result = $this->apply($parser, $records, Carbon::parse($run->checked_at, 'UTC')->toDateString());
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

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array{message: string, error: bool}
     */
    private function apply(CatalogParser $parser, array $records, string $verifiedOn): array
    {
        $product = Product::where('slug', $parser->productSlug())->lockForUpdate()->first();
        if ($product === null) {
            throw new UnexpectedValueException('Сначала добавьте сервис в каталог с кодом '.$parser->productSlug().'.');
        }

        $info = $parser->catalogSource();
        $source = Source::where('url', $info['url'])->first()
            ?? Source::firstOrCreate(['name' => $info['name']], ['url' => $info['url']]);
        if ($source->url !== $info['url']) {
            throw new UnexpectedValueException('Проверьте ссылку источника «'.$info['name'].'».');
        }

        $plans = $product->plans()->lockForUpdate()->get()->toBase();
        $bySlug = $plans->keyBy('slug');
        $manual = $parser instanceof ManualPricing;
        $linked = $manual ? $bySlug->whereNotNull('input_hash') : $bySlug->where('channel', 'feed');
        $seen = [];
        $created = $attached = $changed = 0;
        $conflicts = [];
        $reference = null;

        foreach ($records as $key => $record) {
            $name = $parser->catalogPlanName($key);
            $cents = $record['amount_minor'] ?? null;
            $regionalPrices = $record['regional_prices'] ?? null;
            if (($record['currency'] ?? null) !== 'USD' || ! is_int($cents) || $cents < 0 || $cents > 99999999) {
                throw new UnexpectedValueException("Проверьте сумму в USD для тарифа {$name}.");
            }
            if ($regionalPrices !== null) {
                if (! is_array($regionalPrices) || $cents === 0) {
                    throw new UnexpectedValueException("Проверьте местные цены тарифа {$name}.");
                }
                foreach ($regionalPrices as $code => $amount) {
                    if ($code === 'USD' || ! isset(CbrUsdRate::CURRENCIES[$code]) || ! is_int($amount) || $amount <= 0 || $amount > 9_999_999_999) {
                        throw new UnexpectedValueException("Проверьте местную цену тарифа {$name}.");
                    }
                }
            }

            $period = match ($record['period'] ?? null) {
                'P1M' => 'месяц',
                'P1Y' => 'год',
                null => 'бессрочно',
                default => throw new UnexpectedValueException("Неизвестный период тарифа {$name}."),
            };
            if (($cents === 0) !== ($period === 'бессрочно')) {
                throw new UnexpectedValueException("Цена и период тарифа {$name} не согласуются.");
            }

            $planSource = $source;
            if ($parser instanceof HasPricingReference && ($record['from_reference'] ?? false) === true) {
                $reference ??= Source::firstOrCreate(['url' => $parser->referenceUrl()], ['name' => $info['name'].' · дополнительный источник']);
                $planSource = $reference;
            }
            $slug = $record['slug'] ?? ProductPlan::catalogSlug($name, $period);
            if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || isset($seen[$slug])) {
                throw new UnexpectedValueException("Проверьте слаг тарифа {$name}.");
            }
            $seen[$slug] = true;
            $plan = $bySlug->get($slug);
            if ($manual && $plan && ($plan->input_hash === null || $plan->input_hash === $record['input_hash'])) {
                continue;
            }
            if ($plan === null) {
                $plan = new ProductPlan([
                    'product_id' => $product->id,
                    'source_id' => $planSource->id,
                    'name' => $name,
                    'period' => $period,
                    'is_published' => true,
                ]);
                $plan->slug = $slug;
                $created++;
            } elseif ($plan->source_id !== $planSource->id || $plan->period !== $period) {
                $conflicts[] = $plan->name;

                continue;
            } else {
                if (! $manual && $plan->channel !== 'feed') {
                    $attached++;
                }
                if ($plan->price_cents !== $cents || $plan->regional_prices !== $regionalPrices) {
                    $changed++;
                }
            }

            $plan->channel = $manual ? 'manual' : 'feed';
            $plan->input_hash = $manual ? $record['input_hash'] : null;
            if ($manual) {
                $plan->name = $name;
                $plan->note = $record['note'];
            }
            $plan->price_cents = $cents;
            $plan->regional_prices = $regionalPrices;
            $plan->verified_on = $manual ? $record['verified_on'] : $verifiedOn;
            $plan->save();
            if ($product->slug === 'kimi' && ($alias = Kimi::LEGACY_NAMES[$name] ?? null)) {
                DB::table('plan_aliases')->updateOrInsert(
                    ['product_id' => $product->id, 'alias_key' => mb_strtolower($alias)],
                    ['plan_id' => $plan->plan_id, 'alias' => $alias, 'kind' => 'legacy']
                );
            }
        }

        $total = count($records) - count($conflicts);
        $message = "Синхронизировано — {$total} из ".count($records).'.';
        if ($created > 0) {
            $message .= " Опубликовано новых тарифов — {$created}.";
        }
        if ($attached > 0) {
            $message .= " Привязано существующих — {$attached}.";
        }
        if ($changed > 0) {
            $message .= " Обновлено цен — {$changed}.";
        }
        if ($conflicts !== []) {
            $message .= ' Проверьте источник и период у тарифов «'.implode('», «', $conflicts).'».';
        }

        $absent = $linked->except(array_keys($seen))->pluck('name')->all();
        if ($absent !== []) {
            $message .= ' У источника больше нет тарифов «'.implode('», «', $absent).'». Они сохранены в каталоге.';
        }

        return ['message' => $message, 'error' => $conflicts !== [] || $absent !== []];
    }

    /** @param  array{message: string, error: bool}  $result */
    private function saveResult(int $id, array $result): void
    {
        DB::table('parser_runs')->where('id', $id)->update([
            'catalog_sync' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
