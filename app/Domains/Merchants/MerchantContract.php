<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

/**
 * @phpstan-type Offer array{
 *     slug: string, title: string, service: string, category: string, plan: ?string,
 *     access: string, format: string, kycIncluded: bool, priceKop: ?int,
 *     quote: array{sbp: int, card?: int, crypto?: ?int, checkout?:bool, receipt?:bool, ...<string,mixed>}|null,
 *     available?: bool, stock?: int, days?: ?int, months?: ?int, baseTitle?: string,
 *     source?: string, variant?: string, label?:string, requirement?:?string, ...<string,mixed>
 * }
 */
interface MerchantContract
{
    public static function slug(): string;

    public function name(bool $genitive = false): string;

    /**
     * Read local data only. Remote requests belong in a MerchantParser with the same slug.
     * A null quote marks an unavailable offer. All prices are in kopecks.
     *
     * @return array{date:?string,source:string,items:list<Offer>,fees?:array<string,int|float>}
     */
    public function snapshot(): array;

    /** @return array{fees?:array<string,int|float>,receipt?:array<string,string|int>} */
    public function metadata(): array;

    /**
     * @param  Offer  $item
     * @return array<string,int> Prices observed at the source, in kopecks, by payment method.
     */
    public function prices(array $item): array;
}
