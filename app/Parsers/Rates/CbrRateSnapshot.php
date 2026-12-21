<?php

declare(strict_types=1);

namespace App\Parsers\Rates;

use Illuminate\Support\Facades\DB;

final class CbrRateSnapshot
{
    /** @return array<string, array{effective_on: string, rub_ten_thousandths: int, nominal: int}> */
    public static function latestRates(): array
    {
        $snapshot = DB::table('parser_runs')
            ->where('parser_key', CbrUsdRate::KEY)
            ->whereNotNull('source_url')
            ->whereNotNull('snapshot')
            ->whereIn('status', ['baseline', 'changed'])
            ->latest('id')->value('snapshot');
        if (! is_string($snapshot)) {
            return [];
        }

        /** @var array<string,array{effective_on:string,rub_ten_thousandths:int,nominal:int}> $rates */
        $rates = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        $rates['USD']['nominal'] ??= 1;

        return $rates;
    }
}
