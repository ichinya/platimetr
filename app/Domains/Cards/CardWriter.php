<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\Pricing\Currency;
use App\Domains\Pricing\PriceHistory;
use App\Models\Source;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-import-type Service from CardContract
 * @phpstan-import-type RegisteredService from CardContract
 * @phpstan-import-type PlanData from CardContract
 */
final class CardWriter
{
    public function __construct(private readonly PriceHistory $history) {}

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
        if ($provider === null) {
            $id = DB::table('card_providers')->insertGetId($details + [
                'slug' => $slug, 'is_published' => true, 'profile' => $profile,
            ]);
        } else {
            $id = $provider->id;
            DB::table('card_providers')->where('id', $id)->update(['profile' => $profile]);
        }

        return ['id' => $id] + $details;
    }

    /**
     * @param  RegisteredService  $service
     * @param  array{id:string,plan:string,...<string,mixed>}  $entry
     * @return object{id:int,provider_id:int,source_id:int,options:string}
     */
    public function ensurePlan(array $service, array $entry): object
    {
        $key = ['provider_id' => $service['id'], 'slug' => $entry['id']];
        /** @var object{id:int,provider_id:int,source_id:int,options:?string}|null $row */
        $row = DB::table('card_plans')->where($key)->first(['id', 'provider_id', 'source_id', 'options']);
        if ($row?->options !== null) {
            return $row;
        }
        /** @var PlanData $plan */
        $plan = $entry + [
            'currency' => 'USD', 'country' => null, 'network' => null,
            'walletSupport' => null, 'lifeMonths' => null, 'fundingMethods' => ['sbp'],
            'fieldStepKop' => 1, 'bankFeeStepKop' => 1, 'minTransferBasis' => null,
            'renewalRub' => null, 'renewalUsd' => null, 'affiliateUrl' => null, 'sourceDate' => null,
            'dateLabel' => $entry['sourceDate'] ?? 'Дата не указана', 'sourceUrl' => $service['url'],
            'sourceLabel' => $service['name'], 'status' => 'estimate',
        ];
        $json = $this->options($plan);
        $checked = $plan['sourceDate'] ?? $plan['rateDate'] ?? now()->toDateString();
        if ($row === null) {
            $sourceId = Source::firstOrCreate(['url' => $plan['sourceUrl']], ['name' => 'Условия карты · '.$service['name'].' · '.$plan['plan']])->id;
            $id = $this->insertPlan($plan, $service['id'], $sourceId, $json, $checked);
            $this->seedConditions($id, $sourceId, $checked, $plan);
        } else {
            $id = $row->id;
            $sourceId = $row->source_id;
            DB::table('card_plans')->where('id', $id)->update(['options' => $json]);
        }

        $this->seedRate($id, $sourceId, $plan, $checked);

        return (object) ['id' => $id, 'provider_id' => $service['id'], 'source_id' => $sourceId, 'options' => $json];
    }

    /** @param PlanData $plan */
    private function options(array $plan): string
    {
        $options = Arr::only($plan, [
            'color', 'fundingMethods', 'dateLabel', 'sourceLabel', 'sourceDate', 'notes', 'fieldStepKop', 'bankFeeStepKop',
            'directToCard', 'freeIssueCalendarMonth', 'freeActiveFirstYear', 'minTransferBasis',
            'renewalRub', 'renewalUsd', 'affiliateUrl', 'status', 'compareSubscriptions', 'featured',
        ]);

        return json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param PlanData $plan */
    private function insertPlan(array $plan, int $providerId, int $sourceId, string $json, string $checked): int
    {
        Currency::validate($plan['currency']);
        if (isset($plan['lifeMonths']) && (! is_int($plan['lifeMonths']) || $plan['lifeMonths'] <= 0)) {
            throw new UnexpectedValueException("Проверьте срок действия карты {$plan['id']}.");
        }

        return DB::table('card_plans')->insertGetId([
            'provider_id' => $providerId, 'slug' => $plan['id'],
            'name' => $plan['plan'], 'source_id' => $sourceId, 'options' => $json,
            'issuer_country' => $plan['country'], 'billing_country' => $plan['country'],
            'currency' => $plan['currency'], 'network' => $plan['network'], 'validity_months' => $plan['lifeMonths'],
            'apple_pay' => $plan['walletSupport'], 'google_pay' => $plan['walletSupport'],
            'is_published' => true, 'checked_at' => $checked,
        ]);
    }

    /** @param PlanData $plan */
    private function seedConditions(int $id, int $sourceId, string $checked, array $plan): void
    {
        $minor = static fn (int|float $value): int => (int) round($value * 100);
        $this->issue($id, $sourceId, $plan['issueRub'] ?? null, $plan['issueUsd'] ?? null);

        if (isset($plan['purchaseFeeUsd']) || isset($plan['purchasePercent'])) {
            $this->fee($id, $sourceId, 'purchase', 'USD', $minor($plan['purchaseFeeUsd'] ?? 0), $minor($plan['purchasePercent'] ?? 0));
        }
        if (isset($plan['topupPercent'])) {
            $this->fee($id, $sourceId, 'topup', 'RUB', 0, $minor($plan['topupPercent']), minimum: isset($plan['minBankFeeRub']) ? $minor($plan['minBankFeeRub']) : null);
        }
        if (isset($plan['transferPercent'])) {
            $this->fee($id, $sourceId, 'transfer', 'USD', 0, $minor($plan['transferPercent']));
        }
        foreach (['monthlyUsd' => 'standard', 'inactiveMonthlyUsd' => 'inactive', 'afterFirstYearMonthlyUsd' => 'after_first_year'] as $field => $condition) {
            if (isset($plan[$field])) {
                $this->fee($id, $sourceId, 'maintenance', 'USD', $minor($plan[$field]), condition: $condition);
            }
        }
        if (isset($plan['conversionBps'])) {
            $this->fee($id, $sourceId, 'conversion', 'USD', $minor($plan['conversionFeeUsd']), $plan['conversionBps']);
        }
        $this->seedLimits($id, $sourceId, $checked, $plan);
    }

    /** @param PlanData $plan */
    private function seedLimits(int $id, int $sourceId, string $checked, array $plan): void
    {
        $minor = static fn (int|float $value): int => (int) round($value * 100);
        if (isset($plan['minFundingRub'])) {
            $this->limit($id, $sourceId, $checked, 'topup', 'operation', 'RUB', $minor($plan['minFundingRub']), null);
        }
        if (isset($plan['minTransferUsd'])) {
            $this->limit($id, $sourceId, $checked, 'transfer', 'operation', 'USD', $minor($plan['minTransferUsd']), null);
        }
        if (isset($plan['monthlyLimitUsd'])) {
            $this->limit($id, $sourceId, $checked, 'purchase', 'month', 'USD', null, $minor($plan['monthlyLimitUsd']));
        }
    }

    /** @param PlanData $plan */
    private function seedRate(int $id, int $sourceId, array $plan, string $checked): void
    {
        if (isset($plan['rateDate'], $plan['rate']) && ! DB::table('exchange_rates')->where('card_plan_id', $id)->where('currency', 'USD')->exists()) {
            $rate = (int) round($plan['rate'] * 10_000);
            if ($rate <= 0) {
                throw new UnexpectedValueException("Курс для карты {$plan['id']} должен быть положительным.");
            }
            DB::table('exchange_rates')->insert([
                'card_plan_id' => $id, 'source_id' => $sourceId, 'currency' => 'USD', 'kind' => 'card',
                'nominal' => 1, 'rub_ten_thousandths' => $rate,
                'effective_at' => $plan['rateDate'], 'checked_at' => $checked,
            ]);
        }
    }

    public function estimateFromOfficialRate(int $planId, string $effectiveOn, int $kopecks): void
    {
        $date = (Carbon::createFromFormat('!d.m.Y', $effectiveOn) ?? throw new UnexpectedValueException('Некорректная дата.'))->toDateString();
        /** @var object{source_id:int,checked_at:string}|null $official */
        $official = DB::table('exchange_rates')->where(['currency' => 'USD', 'kind' => 'official', 'effective_at' => $date])
            ->latest('id')->first(['source_id', 'checked_at']);
        if ($official !== null) {
            $this->usdEstimate($planId, $official->source_id, $date, $kopecks * 100, $official->checked_at);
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
        if ($dollars !== null && ($rubles ?? 0) <= 0) {
            $this->fee($planId, $sourceId, 'issue', 'USD', (int) round($dollars * 100));
        } elseif ($rubles !== null) {
            $this->fee($planId, $sourceId, 'issue', 'RUB', (int) round($rubles * 100));
        }
    }
}
