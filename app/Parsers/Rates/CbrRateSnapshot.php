<?php

declare(strict_types=1);

namespace App\Parsers\Rates;

use App\Parsers\Support\ParserHistory;

final class CbrRateSnapshot
{
    /** @return array{checked_at:string,rates:array<string, array{effective_on: string, rub_ten_thousandths: int, nominal: int}>}|null */
    public static function lastCheck(): ?array
    {
        $run = ParserHistory::latestSuccessful(ParserHistory::onlineRuns(new CbrUsdRate));
        if ($run === null || $run->snapshot === null) {
            return null;
        }

        /** @var array<string,array{effective_on:string,rub_ten_thousandths:int,nominal:int}> $rates */
        $rates = json_decode($run->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $rates['USD']['nominal'] ??= 1;

        return ['checked_at' => $run->checked_at, 'rates' => $rates];
    }
}
