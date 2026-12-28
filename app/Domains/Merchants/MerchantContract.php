<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Merchants\Data\OfferData;

/**
 * @phpstan-type Quote array{sbp: int, card?: int, crypto?: ?int, checkout?:bool, receipt?:bool, ...<string,mixed>}
 * @phpstan-type Offer array{
 *     slug: string, title: string, service: string, category: string, plan: ?string,
 *     access: string, format: string, kycIncluded: bool, priceKop: ?int,
 *     quote: Quote|null,
 *     available?: bool, stock?: int, days?: ?int, months?: ?int, baseTitle?: string,
 *     source?: string, variant?: string, label?:string, requirement?:?string, ...<string,mixed>
 * }
 */
interface MerchantContract
{
    public static function slug(): string;

    public function name(): string;

    public function genitiveName(): string;

    /**
     * Read local data only. Remote requests belong in a MerchantParser with the same slug.
     * A null quote marks an unavailable offer. All prices are in kopecks.
     *
     * @return array{date:?string,source:string,items:list<OfferData>,fees?:array<string,int|float>}
     */
    public function snapshot(): array;

    /** @return array{fees?:array<string,int|float>,receipt?:array<string,string|int>} */
    public function metadata(): array;

    /** @return array<string,array{fee_bps:int,fee_basis:string}> */
    public function paymentMethods(): array;

    /**
     * @return array<string,int> Prices observed at the source, in kopecks, by payment method.
     */
    public function prices(OfferData $item): array;
}
