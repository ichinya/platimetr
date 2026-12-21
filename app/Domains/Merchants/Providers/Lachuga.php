<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Providers;

use App\Domains\Merchants\LachugaOffers;
use App\Domains\Merchants\MerchantProvider;
use App\Parsers\Merchants\LachugaStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract
 *
 * @phpstan-type Variant array{
 *     variant:string,sourceSlug:string,days:?int,category:string,title:string,access:string,kycIncluded?:bool,available:bool,
 *     requirement:?string,priceKop:?int,cryptoKop:?int
 * }
 */
final class Lachuga extends MerchantProvider
{
    public function name(bool $genitive = false): string
    {
        return $genitive ? 'Лачуги' : 'Лачуга';
    }

    public function metadata(): array
    {
        return ['fees' => [
            'sbp' => LachugaOffers::CASHERA_MARKUP_PERCENT,
            'card' => LachugaOffers::CASHERA_MARKUP_PERCENT,
        ]];
    }

    public function prices(array $item): array
    {
        return array_filter([
            'base' => $item['priceKop'],
            'crypto' => $item['quote']['crypto'] ?? null,
        ], is_int(...));
    }

    /** @return array{date: ?string, items: list<Offer>, source: string} */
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
            $slug = $item['slug'];
            if ($counts[$slug] > 1) {
                $slug .= '-'.$item['variant'];
                $items[$index]['plan'] = null;
            }
            $items[$index]['slug'] = $slug;
        }
        usort($items, self::compareOffers(...));

        return [
            'date' => Carbon::parse($run->checked_at, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y H:i'),
            'items' => $items, 'source' => LachugaStore::SOURCE,
        ];
    }

    /**
     * @param  Offer  $a
     * @param  Offer  $b
     */
    private static function compareOffers(array $a, array $b): int
    {
        return strnatcasecmp($a['category'].' '.($a['label'] ?? $a['title']), $b['category'].' '.($b['label'] ?? $b['title']));
    }
}
