<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Pricing\Currency;
use App\Models\Source;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * @phpstan-type InitialPlan array{
 *     id:string,service:string,provider:string,plan:string,sourceUrl:string,currency:string,
 *     sourceDate:?string,rateDate?:string,rate?:int|float,lifeMonths:mixed,country:?string,network:?string,walletSupport:?bool,
 *     issueRub?:int|float|null,issueUsd?:int|float|null,monthlyUsd?:int|float|null,purchaseFeeUsd?:int|float|null,purchasePercent?:int|float|null,
 *     topupPercent?:int|float|null,minBankFeeRub?:?int,transferPercent?:int|float|null,conversionBps?:int,conversionFeeUsd?:int|float,
 *     minFundingRub?:?int,minTransferUsd?:int|float|null,monthlyLimitUsd?:?int,inactiveMonthlyUsd?:int|float,afterFirstYearMonthlyUsd?:int|float,
 *     ...<string,mixed>
 * }
 */
final class CardDefaults
{
    public function __construct(
        private readonly CardConditions $conditions,
        private readonly CardWriter $writer,
    ) {}

    public function initialize(CardRegistry $registry): void
    {
        DB::transaction(function () use ($registry): void {
            foreach ($registry->all() as $slug => $class) {
                /** @mago-expect analysis:possibly-static-access-on-interface ProviderDiscovery проверяет isInstantiable() перед регистрацией. */
                $initial = $class::initialData();
                if ($initial === null) {
                    continue;
                }

                foreach ($initial['plans'] as $entry) {
                    /** @var InitialPlan $plan */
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
     * @param  InitialPlan  $plan
     * @param  array<string,mixed>  $profile
     */
    private function seedPlan(array $plan, array $profile): void
    {
        $profileJson = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        /** @var object{id:int,profile:?string}|null $provider */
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
        /** @var object{id:int,source_id:int,options:?string}|null $row */
        $row = DB::table('card_plans')->where($key)->first();
        if ($row?->options !== null) {
            return;
        }
        $json = $this->options($plan);
        $checked = $plan['sourceDate'] ?? $plan['rateDate'] ?? now()->toDateString();
        if ($row === null) {
            $sourceId = Source::firstOrCreate(['url' => $plan['sourceUrl']], ['name' => 'Условия карты · '.$plan['provider'].' · '.$plan['plan']])->id;
            $id = $this->insertPlan($plan, $providerId, $sourceId, $json, $checked);
            $this->conditions->save($id, $sourceId, $checked, $plan);
        } else {
            $id = $row->id;
            $sourceId = $row->source_id;
            DB::table('card_plans')->where('id', $id)->update(['options' => $json]);
        }

        $this->writer->seedRate($id, $sourceId, $plan, $checked);
    }

    /** @param InitialPlan $plan */
    private function options(array $plan): string
    {
        $options = Arr::only($plan, [
            'color', 'fundingMethods', 'dateLabel', 'sourceLabel', 'sourceDate', 'notes', 'fieldStepKop', 'bankFeeStepKop',
            'directToCard', 'freeIssueCalendarMonth', 'freeActiveFirstYear', 'minTransferBasis', 'promoIssueRub', 'promoCode',
            'renewalRub', 'renewalUsd', 'affiliateUrl', 'status', 'compareSubscriptions', 'featured',
        ]);

        return json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param InitialPlan $plan */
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
}
