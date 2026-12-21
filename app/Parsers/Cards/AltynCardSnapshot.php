<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Parsers\Rates\CbrRateSnapshot;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AltynCardSnapshot
{
    private const int ESTIMATED_MARKUP_BPS = 350;

    public function __construct(private readonly AltynCardTerms $parser) {}

    /**
     * @param  array<string, array{effective_on: string, rub_ten_thousandths: int, nominal: int}>|null  $rates
     * @return array{effective_on: string, cbr_units: int, kopecks: int, url: string}|null
     */
    public function rateEstimate(?array $rates = null): ?array
    {
        $quote = ($rates ?? CbrRateSnapshot::latestRates())['USD'] ?? null;
        if ($quote === null) {
            return null;
        }

        $units = $quote['rub_ten_thousandths'];

        return [
            'effective_on' => $quote['effective_on'],
            'cbr_units' => $units,
            'kopecks' => intdiv($units * (10_000 + self::ESTIMATED_MARKUP_BPS) + 999_999, 1_000_000),
            'url' => 'https://www.cbr.ru/currency_base/daily/?UniDbQuery.Posted=True&UniDbQuery.To='.$quote['effective_on'],
        ];
    }

    /** @return array{checked_on: string, terms: array<string, array<string, mixed>>}|null */
    public function latest(): ?array
    {
        $runs = DB::table('parser_runs')
            ->where('parser_key', $this->parser->key())
            ->where(function (Builder $query): void {
                $query->where(['source_url' => $this->parser->sourceUrl(), 'reference_url' => $this->parser->referenceUrl()])
                    ->orWhere(['source_url' => AltynCardTerms::SECONDARY_SOURCE, 'reference_url' => AltynCardTerms::SECONDARY_REFERENCE]);
            });

        return $this->lastSuccessful($runs);
    }

    /** @return array{checked_on: string, terms: array<string, array<string, mixed>>}|null */
    public function rules(): ?array
    {
        return $this->lastSuccessful(DB::table('parser_runs')
            ->where('parser_key', AltynCardRules::KEY)
            ->where('source_url', AltynCardRules::SOURCE));
    }

    /** @return array{checked_on: string, terms: array<string, array<string, mixed>>}|null */
    private function lastSuccessful(Builder $runs): ?array
    {
        $runs->whereIn('status', ['baseline', 'changed', 'unchanged'])->latest('id');
        /** @var object{id:int,checked_at:string,snapshot:?string}|null $run */
        $run = (clone $runs)->first(['id', 'checked_at', 'snapshot']);
        if ($run === null) {
            return null;
        }
        $snapshot = $run->snapshot ?? $runs->where('id', '<', $run->id)->whereNotNull('snapshot')->value('snapshot');

        if (! is_string($snapshot)) {
            return null;
        }
        /** @var array<string,array<string,mixed>> $terms */
        $terms = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'checked_on' => Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y'),
            'terms' => $terms,
        ];
    }
}
