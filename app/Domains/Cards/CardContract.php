<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Parsers\Contracts\Parser;

interface CardContract
{
    /** @param non-empty-list<object> $plans */
    public function __construct(object $provider, array $plans);

    public static function slug(): string;

    /**
     * Optional first import for a provider that does not yet have records in the database.
     *
     * @return array{name:string,profile:array<string,mixed>,plans:non-empty-list<array{id:string,plan:string,sourceUrl:string,...}>}|null
     */
    public static function initialData(): ?array;

    /** Called on a full refresh, a currency update or a successful check of this provider's parser. */
    public static function sync(CardWriter $writer, ?Parser $parser): void;

    /** @return array<string,mixed> */
    public function page(): array;

    /**
     * @param  array<string,array{effective_on:string,nominal:int,rub_ten_thousandths:int}>  $rates
     * @return array{cardPlans:list<array<string,mixed>>, ...}
     */
    public function calculatorData(array $rates): array;
}
