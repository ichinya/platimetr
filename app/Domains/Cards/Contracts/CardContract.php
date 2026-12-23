<?php

declare(strict_types=1);

namespace App\Domains\Cards\Contracts;

use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardUpdateData;

/**
 * @phpstan-type Service array{name:string,url:string,profile:array<string,mixed>}
 * @phpstan-type RegisteredService array{id:int,name:string,url:string}
 * @phpstan-type CardLimit object{operation:string,period:string,minimum_minor:?int,maximum_minor:?int,unlimited:bool,card_plan_id:int}
 * @phpstan-type CardQuote object{kind:string,effective_at:string,nominal:int,rub_ten_thousandths:int}
 * @phpstan-type Plan object{
 *     id:int, slug:string, name:string, source_id:int, provider_id:int, source_url:string, issuer:?string,
 *     currency:string, network:?string, issuer_country:?string, billing_country:?string, validity_months:?int,
 *     apple_pay:?bool, google_pay:?bool, verification_required:?bool, is_published:bool, checked_at:string, details:?string, rules:?string,
 *     options:\App\Domains\Cards\Data\CardOptionsData, fees:array<string,\App\Domains\Cards\Data\CardFeeData>,
 *     limits:array<string,CardLimit>, quote:?CardQuote
 * }
 * @phpstan-type Provider object{id:int,slug:string,name:string,profile:string,verification_details:?string,wallet_operator:?string,wallet_country:?string}
 */
interface CardContract
{
    public const ?int USD_MARKUP_BPS = null;

    /**
     * @param  Provider  $provider
     * @param  non-empty-list<Plan>  $plans
     */
    public function __construct(object $provider, array $plans);

    public static function slug(): string;

    /** @return Service */
    public static function service(): array;

    /** @param RegisteredService $service */
    public static function sync(CardWriter $writer, array $service, CardUpdateData $update): void;

    /** @return array<string,mixed>|null */
    public function page(?bool $verificationRequired = null): ?array;

    /**
     * @param  array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}>  $rates
     * @return array{cardPlans:list<array<string,mixed>>,altynCard?:?array,altynRate?:?array,altynRules?:?array,...}
     */
    public function calculatorData(array $rates): array;
}
