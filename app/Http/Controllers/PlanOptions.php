<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductPlan;

/** @phpstan-type PlanPage array{title:string,description:string,heading:string,path:string} */
final class PlanOptions
{
    /** @return array<int, PlanPage> */
    public static function pages(Product $product): array
    {
        return $product->plans->mapWithKeys(
            static fn (ProductPlan $term): array => [$term->id => self::page($product, $term)],
        )->all();
    }

    public static function price(ProductPlan $plan): string
    {
        $cents = $plan->price_cents;

        return match ($cents) {
            null => 'Своя сумма',
            0 => 'Бесплатно',
            default => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0, ',', ' '),
        };
    }

    /** @return PlanPage */
    private static function page(Product $product, ProductPlan $plan): array
    {
        $name = $product->name.' '.str($plan->name)->chopEnd(' ('.$plan->period.')')->toString();
        $period = match ($plan->billingMonths()) {
            1 => 'на месяц',
            12 => 'на год',
            default => $plan->period,
        };
        $heading = trim($name.' '.$period);
        [$title, $description] = match ($plan->price_cents) {
            null => [$name.' — расчёт оплаты', 'Укажите сумму счёта '.$name.', чтобы сравнить способы оплаты и комиссии в рублях.'],
            0 => [$name.' — бесплатный тариф', 'Подписка '.$name.' бесплатна. Посмотрите другие тарифы '.$product->name.' и сравните стоимость платных подписок.'],
            default => [$heading.' — цена и способы оплаты', $heading.' стоит '.self::price($plan).' до налога. Сравните оплату картой и через посредников в рублях с учётом курса и комиссий.'],
        };

        return [
            'title' => $title,
            'description' => $description,
            'heading' => $plan->price_cents ? $heading : $name,
            'path' => route('catalog.plan', ['service' => $product->slug, 'tariff' => $plan->slug], false),
        ];
    }

    /**
     * @return array{
     *     periods:array<string,list<array{plan:ProductPlan,annual:?ProductPlan,savings:?string}>>,
     *     hasPairs:bool
     * }
     */
    public static function forProduct(Product $product): array
    {
        $plans = $product->plans->sortBy(static fn (ProductPlan $plan): int => $plan->price_cents ?? PHP_INT_MAX);
        $annual = $plans->where('months', 12)->keyBy('plan_id');
        $periods = ['месяц' => [], 'год' => []];
        $hasPairs = false;

        foreach ($plans as $plan) {
            if ($plan->months === 12) {
                continue;
            }
            $monthly = $plan->billingMonths() === 1;
            $period = $monthly ? 'месяц' : $plan->period;
            $year = $monthly ? $annual->pull($plan->plan_id) : null;
            $hasPairs = $hasPairs || $year !== null;
            $periods[$period][] = [
                'plan' => $plan,
                'annual' => $year,
                'savings' => self::savings($plan->price_cents, $year?->price_cents),
            ];
        }
        foreach ($annual as $year) {
            $periods['год'][] = ['plan' => $year, 'annual' => null, 'savings' => null];
        }

        return ['periods' => array_filter($periods), 'hasPairs' => $hasPairs];
    }

    private static function savings(?int $monthly, ?int $annual): ?string
    {
        if ($monthly === null || $annual === null || $monthly <= 0 || $annual <= 0 || $annual >= $monthly * 12) {
            return null;
        }

        $difference = $monthly * 12 - $annual;
        $percent = $difference * 100 / ($monthly * 12);
        $label = $percent < 0.1 ? 'менее 0,1' : str_replace('.', ',', (string) round($percent, 1));

        return 'Скидка '.$label.'% · $'.number_format($difference / 100, $difference % 100 ? 2 : 0, ',', ' ');
    }
}
