<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Providers;

use App\Domains\Merchants\Data\OfferData;
use App\Domains\Merchants\LachugaOffers;
use App\Domains\Merchants\MerchantProvider;
use App\Parsers\Merchants\LachugaStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type Variant array{
 *     variant:string,sourceSlug:string,days:?int,category:string,title:string,access:string,kycIncluded?:bool,available:bool,
 *     requirement:?string,priceKop:?int,cryptoKop:?int
 * }
 */
final class Lachuga extends MerchantProvider
{
    public function name(): string
    {
        return 'Лачуга';
    }

    public function genitiveName(): string
    {
        return 'Лачуги';
    }

    public function metadata(): array
    {
        return ['fees' => [
            'sbp' => LachugaOffers::CASHERA_MARKUP_PERCENT,
            'card' => LachugaOffers::CASHERA_MARKUP_PERCENT,
        ]];
    }

    public function prices(OfferData $item): array
    {
        return array_filter([
            'base' => $item->terms->priceKop,
            'crypto' => $item->terms->quote['crypto'] ?? null,
        ], is_int(...));
    }

    /** @return array{date: ?string, items: list<OfferData>, source: string} */
    public function snapshot(): array
    {
        $runs = DB::table('parser_runs')->where('parser_key', LachugaStore::KEY)
            ->where('source_url', LachugaStore::SOURCE)
            ->whereIn('status', ['baseline', 'changed', 'unchanged'])->latest('id');
        /** @var object{id:int,checked_at:string,snapshot:?string}|null $run */
        $run = (clone $runs)->first(['id', 'checked_at', 'snapshot']);
        if ($run === null) {
            return ['date' => null, 'items' => [], 'source' => LachugaStore::SOURCE];
        }
        $snapshot = $run->snapshot ?? $runs->where('id', '<', $run->id)->whereNotNull('snapshot')->value('snapshot');
        /** @var array<string,Variant> $records */
        $records = is_string($snapshot) ? json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR) : [];
        $items = array_map(LachugaOffers::offer(...), array_values($records));
        $counts = array_count_values(array_column($items, 'slug'));
        foreach ($items as $index => $item) {
            if ($counts[$item->slug] <= 1) {
                continue;
            }

            $items[$index] = $item->asSeparateVariant();
        }
        usort($items, self::compareOffers(...));

        return [
            'date' => Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y H:i'),
            'items' => $items, 'source' => LachugaStore::SOURCE,
        ];
    }

    private static function compareOffers(OfferData $a, OfferData $b): int
    {
        return strnatcasecmp($a->category.' '.($a->label ?? $a->title), $b->category.' '.($b->label ?? $b->title));
    }
}
