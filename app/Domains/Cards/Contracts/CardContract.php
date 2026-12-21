<?php

declare(strict_types=1);

namespace App\Domains\Cards\Contracts;

use App\Domains\Cards\CardWriter;
use App\Parsers\Contracts\Parser;

/**
 * @phpstan-type Service array{name:string,url:string,profile:array<string,mixed>}
 * @phpstan-type RegisteredService array{id:int,name:string,url:string}
 * @phpstan-type PlanData array{
 *     id:string,plan:string,sourceUrl:string,currency:string,
 *     sourceDate:?string,rateDate?:string,rate?:int|float,lifeMonths:mixed,country:?string,network:?string,walletSupport:?bool,
 *     issueRub?:int|float|null,issueUsd?:int|float|null,monthlyUsd?:int|float|null,purchaseFeeUsd?:int|float|null,purchasePercent?:int|float|null,
 *     topupPercent?:int|float|null,minBankFeeRub?:?int,transferPercent?:int|float|null,conversionBps?:int,conversionFeeUsd?:int|float,
 *     minFundingRub?:?int,minTransferUsd?:int|float|null,monthlyLimitUsd?:?int,inactiveMonthlyUsd?:int|float,afterFirstYearMonthlyUsd?:int|float,
 *     ...<string,mixed>
 * }
 * @phpstan-type CardFee object{currency:string,fixed_minor:int,fee_bps:int,minimum_fee_minor:?int,operation:string,condition_code:string,card_plan_id:int}
 * @phpstan-type CardLimit object{operation:string,period:string,minimum_minor:?int,maximum_minor:?int,unlimited:bool,card_plan_id:int}
 * @phpstan-type CardQuote object{effective_at:string,nominal:int,rub_ten_thousandths:int}
 * @phpstan-type Plan object{
 *     id:int, slug:string, name:string, source_id:int, provider_id:int, source_url:string, issuer:?string,
 *     currency:string, network:?string, issuer_country:?string, billing_country:?string, validity_months:?int,
 *     apple_pay:?bool, google_pay:?bool, checked_at:string, details:?string, rules:?string, options:array<string,mixed>,
 *     fees:array<string,CardFee>, limits:array<string,CardLimit>, quote:?CardQuote
 * }
 * @phpstan-type Provider object{id:int,slug:string,name:string,profile:string,verification_details:?string,wallet_operator:?string,wallet_country:?string}
 */
interface CardContract
{
    /**
     * @param Provider $provider
     * @param non-empty-list<Plan> $plans
     */
    public function __construct(object $provider, array $plans);

    public static function slug(): string;

    /** @return Service */
    public static function service(): array;

    /** @param RegisteredService $service */
    public static function sync(CardWriter $writer, array $service, ?Parser $parser): void;

    /** @return array<string,mixed> */
    public function page(): array;

    /**
     * @param array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}> $rates
     * @return array{cardPlans:list<array<string,mixed>>,altynCard?:?array,altynRate?:?array,altynRules?:?array,...}
     */
    public function calculatorData(array $rates): array;
}
