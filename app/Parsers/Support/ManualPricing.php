<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\ManualPlanData;
use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

abstract class ManualPricing implements CatalogParser, LocalParser
{
    use HasPricingSource;

    /** @var array<string,array{name:string,period:string,price_cents:int,note?:string}> */
    protected const array PLANS = [];

    public const string VERIFIED_ON = '';

    public function catalogPlanName(string $variant): string
    {
        return static::PLANS[$variant]['name'] ?? throw new UnexpectedValueException('Неизвестный тариф '.static::SERVICE.'.');
    }

    public function localSnapshot(): string
    {
        $plans = [];
        foreach (static::PLANS as $slug => $plan) {
            $plans[] = ['slug' => $slug] + $plan;
        }

        return json_encode([
            'url' => $this->sourceUrl(),
            'verified_on' => static::VERIFIED_ON,
            'plans' => $plans,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return ParserResultData<array<string,PlanData>> */
    public function parseLocal(?string $snapshot, string $origin): ParserResultData
    {
        return $this->parse($snapshot ?? $this->localSnapshot());
    }

    /** @return ParserResultData<array<string,PlanData>> */
    public function parse(string $snapshot): ParserResultData
    {
        $data = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data) || ($data['url'] ?? null) !== $this->sourceUrl()) {
            throw new UnexpectedValueException('Проверьте источник тарифов '.static::SERVICE.'.');
        }

        $validator = Validator::make($data, [
            'verified_on' => ['required', 'date_format:Y-m-d'],
            'plans' => ['required', 'array', 'list', 'size:'.count(static::PLANS)],
            'plans.*' => ['array:slug,name,period,price_cents,note'],
            'plans.*.slug' => ['required', 'string', 'distinct:strict', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'plans.*.name' => ['required', 'string', 'distinct:strict', 'max:100'],
            'plans.*.period' => ['required', 'in:месяц,год,бессрочно'],
            'plans.*.price_cents' => ['required', 'integer:strict', 'between:0,99999999'],
            'plans.*.note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($validator->fails()) {
            throw new UnexpectedValueException('Проверьте дату и полный список тарифов '.static::SERVICE.'.');
        }

        /** @var array{url:string,verified_on:string,plans:list<array{slug:string,name:string,period:string,price_cents:int,note?:?string}>} $data */
        $records = [];
        foreach ($data['plans'] as $row) {
            $slug = $row['slug'];
            $cents = $row['price_cents'];
            $period = $row['period'];
            if ($row['name'] !== $this->catalogPlanName($slug) || $period !== static::PLANS[$slug]['period']
                || ($cents === 0) !== ($period === 'бессрочно')
                || str_ends_with($slug, '-1y') !== ($period === 'год') || str_ends_with($slug, '-1m')) {
                throw new UnexpectedValueException('Проверьте название, срок и цену тарифа '.$slug.'.');
            }
            $records[$slug] = new PlanData(
                name: $row['name'],
                price: new PlanPriceData($cents, match ($period) {
                    'месяц' => 'P1M',
                    'год' => 'P1Y',
                    'бессрочно' => null,
                    default => throw new UnexpectedValueException('Неизвестный срок тарифа '.$slug.'.'),
                }),
                slug: $slug,
                manual: new ManualPlanData(
                    hash: hash('sha256', json_encode([$row, $data['url'], $data['verified_on']], JSON_THROW_ON_ERROR)),
                    verifiedOn: $data['verified_on'],
                    note: $row['note'] ?? null,
                ),
            );
        }

        return new ParserResultData($records);
    }
}
