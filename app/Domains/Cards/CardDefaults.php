<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Pricing\Currency;
use App\Models\Source;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class CardDefaults
{
    public function __construct(private readonly CardWriter $writer) {}

    public function initialize(CardRegistry $registry): void
    {
        DB::transaction(function () use ($registry): void {
            foreach ($registry->all() as $slug => $class) {
                $initial = $class::initialData();
                if ($initial === null) {
                    continue;
                }

                foreach ($initial['plans'] as $entry) {
                    $plan = ['service' => $slug, 'provider' => $initial['name']] + $entry + [
                        'currency' => 'USD', 'country' => null, 'network' => null,
                        'walletSupport' => null, 'lifeMonths' => null, 'fundingMethods' => ['sbp'],
                        'fieldStepKop' => 1, 'bankFeeStepKop' => 1, 'minTransferBasis' => null,
                        'renewalRub' => null, 'renewalUsd' => null, 'affiliateUrl' => null, 'sourceDate' => null,
                        'dateLabel' => $entry['sourceDate'] ?? 'Дата не указана',
                        'sourceLabel' => $initial['name'], 'status' => 'estimate',
                    ];
                    $this->seedPlan($plan, $initial['profile']);
                }
            }
        });
    }

    /**
     * @param  array<string,mixed>  $plan
     * @param  array<string,mixed>  $profile
     */
    private function seedPlan(array $plan, array $profile): void
    {
        $profileJson = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $provider = DB::table('card_providers')->where('slug', $plan['service'])->first();
        if (! $provider) {
            $providerId = DB::table('card_providers')->insertGetId([
                'slug' => $plan['service'], 'name' => $plan['provider'], 'url' => $plan['sourceUrl'],
                'is_published' => true, 'profile' => $profileJson,
            ]);
        } else {
            $providerId = $provider->id;
            if ($provider->profile === null) {
                DB::table('card_providers')->where('id', $providerId)->update(['profile' => $profileJson]);
            }
        }

        $key = ['provider_id' => $providerId, 'slug' => $plan['id']];
        $row = DB::table('card_plans')->where($key)->first();
        if ($row?->options !== null) {
            return;
        }
        $options = Arr::only($plan, [
            'color', 'fundingMethods', 'dateLabel', 'sourceLabel', 'sourceDate', 'notes', 'fieldStepKop', 'bankFeeStepKop',
            'directToCard', 'freeIssueCalendarMonth', 'freeActiveFirstYear', 'minTransferBasis', 'promoIssueRub', 'promoCode',
            'renewalRub', 'renewalUsd', 'affiliateUrl', 'status', 'compareSubscriptions', 'featured',
        ]);
        $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $checked = $plan['sourceDate'] ?? $plan['rateDate'] ?? now()->toDateString();
        if ($row === null) {
            Currency::validate($plan['currency']);
            if (isset($plan['lifeMonths']) && (! is_int($plan['lifeMonths']) || $plan['lifeMonths'] <= 0)) {
                throw new UnexpectedValueException("Проверьте срок действия карты {$plan['id']}.");
            }
            $sourceId = Source::firstOrCreate(['url' => $plan['sourceUrl']], ['name' => 'Условия карты · '.$plan['provider'].' · '.$plan['plan']])->id;
            $id = DB::table('card_plans')->insertGetId($key + [
                'name' => $plan['plan'], 'source_id' => $sourceId, 'options' => $json,
                'issuer_country' => $plan['country'], 'billing_country' => $plan['country'],
                'currency' => $plan['currency'], 'network' => $plan['network'], 'validity_months' => $plan['lifeMonths'],
                'apple_pay' => $plan['walletSupport'], 'google_pay' => $plan['walletSupport'],
                'is_published' => true, 'checked_at' => $checked,
            ]);
            $this->conditions($id, $sourceId, $checked, $plan);
        } else {
            $id = $row->id;
            $sourceId = $row->source_id;
            DB::table('card_plans')->where('id', $id)->update(['options' => $json]);
        }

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

    /** @param array<string,mixed> $plan */
    private function conditions(int $id, int $sourceId, string $checked, array $plan): void
    {
        $minor = static fn (int|float $value): int => (int) round($value * 100);
        if (isset($plan['issueRub']) || isset($plan['issueUsd'])) {
            $rubles = ($plan['issueRub'] ?? 0) > 0 || ! isset($plan['issueUsd']);
            $this->writer->fee($id, $sourceId, 'issue', $rubles ? 'RUB' : 'USD', $minor($rubles ? $plan['issueRub'] : $plan['issueUsd']));
        }
        if (isset($plan['monthlyUsd'])) {
            $this->writer->fee($id, $sourceId, 'maintenance', 'USD', $minor($plan['monthlyUsd']));
        }
        if (isset($plan['purchaseFeeUsd']) || isset($plan['purchasePercent'])) {
            $this->writer->fee($id, $sourceId, 'purchase', 'USD', $minor($plan['purchaseFeeUsd'] ?? 0), $minor($plan['purchasePercent'] ?? 0));
        }
        if (isset($plan['topupPercent'])) {
            $this->writer->fee($id, $sourceId, 'topup', 'RUB', 0, $minor($plan['topupPercent']), minimum: isset($plan['minBankFeeRub']) ? $minor($plan['minBankFeeRub']) : null);
        }
        if (isset($plan['transferPercent'])) {
            $this->writer->fee($id, $sourceId, 'transfer', 'USD', 0, $minor($plan['transferPercent']));
        }
        foreach (['inactiveMonthlyUsd' => 'inactive', 'afterFirstYearMonthlyUsd' => 'after_first_year'] as $field => $condition) {
            if (isset($plan[$field])) {
                $this->writer->fee($id, $sourceId, 'maintenance', 'USD', $minor($plan[$field]), condition: $condition);
            }
        }
        if (isset($plan['conversionBps'])) {
            $this->writer->fee($id, $sourceId, 'conversion', 'USD', $minor($plan['conversionFeeUsd']), $plan['conversionBps']);
        }
        if (isset($plan['minFundingRub'])) {
            $this->writer->limit($id, $sourceId, $checked, 'topup', 'operation', 'RUB', $minor($plan['minFundingRub']), null);
        }
        if (isset($plan['minTransferUsd'])) {
            $this->writer->limit($id, $sourceId, $checked, 'transfer', 'operation', 'USD', $minor($plan['minTransferUsd']), null);
        }
        if (isset($plan['monthlyLimitUsd'])) {
            $this->writer->limit($id, $sourceId, $checked, 'purchase', 'month', 'USD', null, $minor($plan['monthlyLimitUsd']));
        }
    }
}
