<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Cards\Data\CardData;
use App\Domains\Pricing\Currency;
use App\Domains\Pricing\PriceHistory;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-import-type Service from CardContract
 * @phpstan-import-type RegisteredService from CardContract
 */
final class CardWriter
{
    public function __construct(private readonly PriceHistory $history, private readonly CardCatalog $catalog) {}

    public function updatePlanSettings(int $id, string $name, bool $isPublished, ?int $rate): void
    {
        DB::transaction(function () use ($id, $name, $isPublished, $rate): void {
            /** @var object{source_id:int,manual_rate:?int,nominal:?int}|null $plan */
            $plan = $this->catalog->planSettings()->where('c.id', $id)->lockForUpdate()->first();
            abort_if($plan === null, 404);

            DB::table('card_plans')->where('id', $id)->update(['name' => $name, 'is_published' => $isPublished]);
            if ($rate === null || $plan->manual_rate === null || $plan->manual_rate === $rate * $plan->nominal) {
                return;
            }

            $date = now()->toDateTimeString();
            DB::table('exchange_rates')->updateOrInsert([
                'card_plan_id' => $id, 'source_id' => $plan->source_id, 'kind' => 'card',
                'currency' => 'USD', 'effective_at' => $date,
            ], ['rub_ten_thousandths' => $rate, 'nominal' => 1, 'checked_at' => $date]);
        });
    }

    /**
     * @param  Service  $service
     * @return RegisteredService
     */
    public function register(string $slug, array $service): array
    {
        /** @var object{id:int,profile:?string}|null $provider */
        $provider = DB::table('card_providers')->where('slug', $slug)->first(['id', 'profile']);
        $details = ['name' => $service['name'], 'url' => $service['url']];
        if ($provider?->profile !== null) {
            return ['id' => $provider->id] + $details;
        }

        $profile = json_encode($service['profile'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($provider !== null) {
            DB::table('card_providers')->where('id', $provider->id)->update(['profile' => $profile]);

            return ['id' => $provider->id] + $details;
        }

        $id = DB::table('card_providers')->insertGetId($details + [
            'slug' => $slug, 'is_published' => true, 'profile' => $profile,
        ]);

        return ['id' => $id] + $details;
    }

    /**
     * @param  RegisteredService  $service
     * @return object{id:int,provider_id:int,source_id:int}
     *
     * @throws \JsonException
     */
    public function ensurePlan(
        array $service,
        CardData $plan,
        ?string $checkedOn = null,
        ?bool $verificationRequired = null,
    ): object {
        $refreshTerms = $checkedOn !== null;
        $key = ['provider_id' => $service['id'], 'slug' => $plan->slug];
        /** @var object{id:int,provider_id:int,source_id:int,options:?string}|null $row */
        $row = DB::table('card_plans')->where($key)->first(['id', 'provider_id', 'source_id', 'options']);
        if (! $refreshTerms && $row?->options !== null) {
            return $row;
        }
        $options = $plan->options->toArray($service['name'], $checkedOn);
        $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $checked = $checkedOn ?? $plan->options->source->sourceDate ?? $plan->funding->rateDate ?? now()->toDateString();
        $sourceId = $this->sourceId($service, $plan, $checkedOn, $row?->source_id);
        $id = $row->id ?? $this->insertPlan($plan, $service['id'], $sourceId, $json, $checked, $verificationRequired);
        if ($row !== null) {
            $changes = ['options' => $json];
            if ($refreshTerms) {
                if ($verificationRequired !== null) {
                    $changes['verification_required'] = $verificationRequired;
                }
                $changes += [
                    'source_id' => $sourceId, 'checked_at' => $checked, 'validity_months' => $plan->lifeMonths,
                    'apple_pay' => $plan->walletSupport, 'google_pay' => $plan->walletSupport,
                ];
            }
            DB::table('card_plans')->where('id', $id)->update($changes);
        }
        if ($row === null || $refreshTerms) {
            $this->writeConditions($id, $sourceId, $checked, $plan);
        }
        $this->seedRate($id, $sourceId, $plan, $checked);

        return (object) ['id' => $id, 'provider_id' => $service['id'], 'source_id' => $sourceId];
    }

    /** @param RegisteredService $service */
    private function sourceId(array $service, CardData $plan, ?string $checkedOn, ?int $existingId): int
    {
        if ($checkedOn === null && $existingId !== null) {
            return $existingId;
        }

        return Source::firstOrCreate(
            ['url' => $plan->options->source->sourceUrl ?? $service['url']],
            ['name' => $checkedOn !== null ? 'Тарифы карт · '.$service['name'] : 'Условия карты · '.$service['name'].' · '.$plan->name],
        )->id;
    }

    private function insertPlan(CardData $plan, int $providerId, int $sourceId, string $json, string $checked, ?bool $verificationRequired): int
    {
        return DB::table('card_plans')->insertGetId([
            'provider_id' => $providerId, 'slug' => $plan->slug,
            'name' => $plan->name, 'source_id' => $sourceId, 'options' => $json,
            'issuer_country' => $plan->country, 'billing_country' => $plan->country,
            'verification_required' => $verificationRequired,
            'currency' => $plan->currency, 'network' => $plan->network, 'validity_months' => $plan->lifeMonths,
            'apple_pay' => $plan->walletSupport, 'google_pay' => $plan->walletSupport,
            'is_published' => true, 'checked_at' => $checked,
        ]);
    }

    private static function minor(int|float $value): int
    {
        return (int) round($value * 100);
    }

    private function writeConditions(int $id, int $sourceId, string $checked, CardData $plan): void
    {
        $fees = $plan->fees;
        $funding = $plan->funding;
        $this->issue($id, $sourceId, $fees->issueRub, $fees->issueUsd);

        $this->optionalFee($id, $sourceId, 'purchase', 'USD',
            $fees->purchaseFeeUsd === null ? null : self::minor($fees->purchaseFeeUsd),
            $fees->purchasePercent === null ? null : self::minor($fees->purchasePercent));
        $this->optionalFee($id, $sourceId, 'topup', 'RUB', bps: $funding->topupPercent === null ? null : self::minor($funding->topupPercent),
            minimum: $funding->minBankFeeRub === null ? null : self::minor($funding->minBankFeeRub));
        $this->optionalFee($id, $sourceId, 'transfer', 'USD', bps: $funding->transferPercent === null ? null : self::minor($funding->transferPercent));
        foreach (['standard' => $fees->monthlyUsd, 'inactive' => $fees->inactiveMonthlyUsd, 'after_first_year' => $fees->afterFirstYearMonthlyUsd] as $condition => $amount) {
            $this->optionalFee($id, $sourceId, 'maintenance', 'USD', $amount === null ? null : self::minor($amount), condition: $condition);
        }
        $conversion = $fees->conversionBps !== null && $fees->conversionFeeUsd !== null;
        $this->optionalFee($id, $sourceId, 'conversion', 'USD', $conversion ? self::minor($fees->conversionFeeUsd) : null, $conversion ? $fees->conversionBps : null);
        $this->writeLimits($id, $sourceId, $checked, $plan);
    }

    private function optionalFee(int $id, int $sourceId, string $operation, string $currency, ?int $fixed = null, ?int $bps = null, string $condition = 'standard', ?int $minimum = null): void
    {
        if ($fixed === null && $bps === null) {
            $this->history->close(DB::table('card_fees')->where([
                'card_plan_id' => $id, 'operation' => $operation, 'currency' => $currency, 'method' => '*', 'condition_code' => $condition,
            ]));

            return;
        }
        $this->fee($id, $sourceId, $operation, $currency, $fixed ?? 0, $bps ?? 0, $condition, $minimum);
    }

    private function writeLimits(int $id, int $sourceId, string $checked, CardData $plan): void
    {
        foreach ([
            ['topup', 'operation', 'RUB', $plan->funding->minFundingRub, null],
            ['transfer', 'operation', 'USD', $plan->funding->minTransferUsd, null],
            ['purchase', 'month', 'USD', null, $plan->fees->monthlyLimitUsd],
        ] as [$operation, $period, $currency, $min, $max]) {
            if ($min === null && $max === null) {
                $this->removeLimit($id, $operation, $period, $currency);

                continue;
            }
            $this->limit($id, $sourceId, $checked, $operation, $period, $currency,
                $min === null ? null : self::minor($min), $max === null ? null : self::minor($max));
        }
    }

    public function removeLimit(int $planId, string $operation, string $period, string $currency): void
    {
        DB::table('card_limits')->where([
            'card_plan_id' => $planId, 'operation' => $operation, 'period' => $period, 'currency' => $currency, 'method' => '*',
        ])->delete();
    }

    private function seedRate(int $id, int $sourceId, CardData $plan, string $checked): void
    {
        if ($plan->funding->rateDate !== null && $plan->funding->rate !== null && ! DB::table('exchange_rates')->where('card_plan_id', $id)->where('currency', 'USD')->exists()) {
            $rate = (int) round($plan->funding->rate * 10_000);
            if ($rate <= 0) {
                throw new UnexpectedValueException("Курс для карты {$plan->slug} должен быть положительным.");
            }
            DB::table('exchange_rates')->insert([
                'card_plan_id' => $id, 'source_id' => $sourceId, 'currency' => 'USD', 'kind' => 'card',
                'nominal' => 1, 'rub_ten_thousandths' => $rate,
                'effective_at' => $plan->funding->rateDate, 'checked_at' => $checked,
            ]);
        }
    }

    public function estimateFromOfficialRate(int $providerId, int $markupBps): void
    {
        /** @var object{source_id:int,checked_at:string,effective_at:string,rub_ten_thousandths:int}|null $official */
        $official = DB::table('exchange_rates')
            ->where(['currency' => 'USD', 'kind' => 'official', 'nominal' => 1])
            ->where('effective_at', '<=', now('Europe/Moscow')->toDateString())
            ->latest('effective_at')->latest('id')
            ->first(['source_id', 'checked_at', 'effective_at', 'rub_ten_thousandths']);
        if ($official === null) {
            return;
        }

        $kopecks = intdiv($official->rub_ten_thousandths * (10_000 + $markupBps) + 999_999, 1_000_000);
        /** @var int $planId */
        foreach (DB::table('card_plans')->where('provider_id', $providerId)->where('currency', 'USD')->pluck('id') as $planId) {
            $this->usdEstimate($planId, $official->source_id, $official->effective_at, $kopecks * 100, $official->checked_at);
        }
    }

    public function usdEstimate(int $planId, int $sourceId, string $date, int $rubTenThousandths, string $checkedAt): void
    {
        if ($rubTenThousandths <= 0) {
            throw new UnexpectedValueException('Расчётный курс доллара должен быть положительным.');
        }

        DB::table('exchange_rates')->updateOrInsert([
            'currency' => 'USD', 'source_id' => $sourceId, 'effective_at' => $date,
            'kind' => 'estimate', 'card_plan_id' => $planId,
        ], [
            'nominal' => 1, 'rub_ten_thousandths' => $rubTenThousandths, 'checked_at' => $checkedAt,
        ]);
    }

    public function fee(int $planId, int $sourceId, string $operation, string $currency, int $fixed = 0, int $bps = 0, string $condition = 'standard', ?int $minimum = null): void
    {
        $this->history->record('card_fees', [
            'card_plan_id' => $planId, 'operation' => $operation, 'currency' => $currency,
            'method' => '*', 'condition_code' => $condition,
        ], ['source_id' => $sourceId, 'fixed_minor' => $fixed, 'fee_bps' => $bps, 'minimum_fee_minor' => $minimum]);
    }

    public function limit(int $planId, int $sourceId, string $checked, string $operation, string $period, string $currency, ?int $min, ?int $max): void
    {
        Currency::validate($currency);
        if ($min !== null && $max !== null && $min > $max) {
            throw new UnexpectedValueException('Минимальная сумма операции превышает максимальную.');
        }

        DB::table('card_limits')->updateOrInsert([
            'card_plan_id' => $planId, 'operation' => $operation, 'period' => $period, 'currency' => $currency, 'method' => '*',
        ], [
            'minimum_minor' => $min, 'maximum_minor' => $max, 'unlimited' => $max === null && $min === null,
            'source_id' => $sourceId, 'checked_at' => $checked,
        ]);
    }

    public function issue(int $planId, int $sourceId, int|float|null $rubles, int|float|null $dollars): void
    {
        $usd = $dollars !== null && ($rubles ?? 0) <= 0;
        $amount = $usd ? $dollars : $rubles;
        $currency = $usd ? 'USD' : 'RUB';
        $this->history->close(DB::table('card_fees')->where([
            'card_plan_id' => $planId, 'operation' => 'issue', 'method' => '*', 'condition_code' => 'standard',
        ])->when($amount !== null, static fn ($query) => $query->where('currency', '!=', $currency)));
        if ($amount !== null) {
            $this->fee($planId, $sourceId, 'issue', $currency, self::minor($amount));
        }
    }
}
