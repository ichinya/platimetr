<?php

declare(strict_types=1);

use App\Domains\Merchants\MerchantPricing;
use App\Domains\Merchants\StoredOffer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @phpstan-import-type Row from StoredOffer
 * @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $this->verifyPrices();
            DB::table('merchant_payment_methods')->whereColumn(DB::raw("(select id from merchants where slug='lachuga')"), '=', 'merchant_id')
                ->whereIn('method', ['card', 'sbp'])->where('currency', 'RUB')->where('fee_bps', 493)->where('is_estimate', true)
                ->whereNull('closed_at')->update(['fee_basis' => 'total', 'fee_bps' => 470]);
            $this->normalizeOffers();
            $this->links("access_type in ('own','unknown') and json_type(json_extract(details, '$.plan')) = 'STRING'
                and details->>'$.service' = (select slug from products where id=merchant_offer_links.product_id)");
            $this->cardTerms();
        });
        Schema::table('plan_terms', static function (Blueprint $table): void {
            $table->dropColumn(['price_cents', 'regional_prices', 'price_type']);
        });
    }

    private function verifyPrices(): void
    {
        $open = [];
        $closed = [];
        /** @var object{term_id:int,channel:string,currency:string,closed_at:?string,amount_minor:?int} $price */
        foreach (DB::table('plan_prices')->where('market', '*')->get() as $price) {
            if ($price->closed_at !== null) {
                $closed[$price->term_id][$price->channel][$price->currency] = true;

                continue;
            }
            $open[$price->term_id][$price->channel][$price->currency] = $price->amount_minor;
        }
        /** @var object{id:int,price_cents:?int,regional_prices:?string,source_id:int,channel:string,updated_at:?string} $term */
        foreach (DB::table('plan_terms')->get() as $term) {
            $key = ['term_id' => $term->id, 'market' => '*', 'channel' => $term->channel];
            $prices = $open[$term->id][$term->channel] ?? [];
            /** @var array<string,int> $regional */
            $regional = json_decode($term->regional_prices ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $expected = ['USD' => $term->price_cents] + $regional;
            foreach (array_diff_key($expected, $prices) as $currency => $amount) {
                if (isset($closed[$term->id][$term->channel][$currency])) {
                    throw new RuntimeException('Закрытая цена тарифа требует проверки.');
                }
                $date = $term->updated_at ?? DB::raw('CURRENT_TIMESTAMP');
                DB::table('plan_prices')->insert($key + [
                    'currency' => $currency, 'amount_minor' => $amount, 'source_id' => $term->source_id,
                    'observed_at' => $date, 'checked_at' => $date,
                ]);
                $prices[$currency] = $amount;
            }
            ksort($expected);
            ksort($prices);
            if ($expected !== $prices) {
                throw new RuntimeException('Цена тарифа расходится с историей.');
            }
        }
    }

    private function normalizeOffers(): void
    {
        $prices = [];
        /** @var object{offer_id:int,method:string,amount_minor:int} $price */
        foreach (DB::table('merchant_offer_prices')->where('currency', 'RUB')->whereNull('closed_at')->get() as $price) {
            $prices[$price->offer_id][$price->method] = $price->amount_minor;
        }
        /** @var object{id:int,details:string,is_published:int,available:int} $row */
        foreach (DB::table('merchant_offers')->get() as $row) {
            /** @var Offer $item */
            $item = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR);
            if (! array_key_exists('quote', $item)) {
                continue;
            }

            $observed = $prices[$row->id] ?? [];
            if ($row->is_published && $row->available && $observed === []) {
                throw new RuntimeException('Нет действующей цены предложения.');
            }
            foreach ($observed as $method => $amount) {
                $old = $method === 'base' ? $item['priceKop'] : ($item['quote'][$method] ?? null);
                if ($row->is_published && $old !== $amount) {
                    throw new RuntimeException('Цена предложения расходится с историей.');
                }
            }
            $record = (array) $row;
            unset($record['published_key']);
            $record['details'] = json_encode(StoredOffer::details($item, $observed), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            DB::table('merchant_offers')->upsert([$record], ['id'], ['details']);
        }
    }

    private function restoreOffers(): void
    {
        /** @var Collection<int,Row> $rows */
        $rows = DB::table('merchant_offers')->get();
        $prices = StoredOffer::prices($rows);
        /** @var list<int> $merchantIds */
        $merchantIds = DB::table('merchants')->pluck('id')->all();
        $methods = MerchantPricing::current($merchantIds);
        foreach ($rows as $row) {
            $item = StoredOffer::hydrate($row, $prices[$row->id] ?? [], $methods[$row->merchant_id] ?? []);
            DB::table('merchant_offers')->where('id', $row->id)->update([
                'details' => json_encode($item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    private function links(string $direct): void
    {
        DB::table('merchant_offer_links')->update(['match_kind' => DB::raw("case
            when plan_id is null then 'service'
            when exists (select 1 from merchant_offers where id=merchant_offer_links.offer_id and {$direct}) then 'direct'
            else 'related' end")]);
    }

    private function cardTerms(): void
    {
        DB::table('card_limits')->where([
            'operation' => 'topup', 'period' => 'operation', 'method' => '*', 'currency' => 'RUB',
            'minimum_minor' => 10_000, 'maximum_minor' => null, 'checked_at' => '2026-11-25',
        ])->whereColumn(DB::raw("(select c.id from card_plans c join card_providers p on c.provider_id=p.id
            where p.slug='zarub' and c.slug='zarub' and c.source_id=card_limits.source_id and c.checked_at>card_limits.checked_at)"), '=', 'card_plan_id')->delete();

        DB::table('card_plans')->whereColumn(DB::raw("(select id from card_providers where slug='pipl')"), '=', 'provider_id')
            ->whereNotNull('rules')->update(['rules' => DB::raw("case
                when json_extract(rules,'$.minimum_cents') is null or exists (
                    select 1 from card_limits where card_plan_id=card_plans.id and operation='transfer' and period='operation'
                    and method='*' and currency='USD' and minimum_minor=json_extract(card_plans.rules,'$.minimum_cents')
                ) then json_remove(rules,'$.wallets', '$.minimum_cents') else rules end")]);
    }

    public function down(): void
    {
        Schema::table('plan_terms', static function (Blueprint $table): void {
            $table->unsignedInteger('price_cents')->nullable();
            $table->json('regional_prices')->nullable();
            $table->enum('price_type', ['fixed', 'free', 'topup']);
        });
        DB::transaction(function (): void {
            $original = DB::table('plan_prices as price')->join('plan_terms as term', 'term.id', '=', 'price.term_id')
                ->whereColumn('price.channel', 'term.channel')->where('price.market', '*')->whereNull('price.closed_at')
                ->get(['price.term_id', 'price.currency', 'price.amount_minor', 'price.price_type']);
            foreach ($original->groupBy('term_id') as $id => $prices) {
                $usd = $prices->firstWhere('currency', 'USD');
                $regional = $prices->where('currency', '!=', 'USD')->pluck('amount_minor', 'currency')->all();
                DB::table('plan_terms')->where('id', $id)->update([
                    'price_cents' => $usd?->amount_minor, 'price_type' => $usd->price_type ?? 'topup',
                    'regional_prices' => $regional === [] ? null : json_encode($regional, JSON_THROW_ON_ERROR),
                ]);
            }
            $this->restoreOffers();
            $this->links("access_type='own'");
            DB::table('merchant_payment_methods')->where('fee_basis', 'total')->update([
                'fee_bps' => DB::raw('round(fee_bps * 10000 / (10000 - fee_bps))'),
                'fee_basis' => 'base',
            ]);
        });
    }
};
