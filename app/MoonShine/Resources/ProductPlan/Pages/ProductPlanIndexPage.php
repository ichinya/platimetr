<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Text;

/** @extends IndexPage<ProductPlanResource> */
final class ProductPlanIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return [
            BelongsTo::make('Подписка', 'product', resource: ProductResource::class),
            Text::make('Тариф', 'name')->sortable(),
            Text::make('Цена, USD', 'price_usd'),
            Text::make('Период', 'period'),
            Text::make('Обновление', 'sync_mode'),
            BelongsTo::make('Источник', 'source', resource: SourceResource::class),
            Date::make('Проверено', 'verified_on')->format('d.m.Y')->nullable()->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
        ];
    }

    protected function filters(): iterable
    {
        return [
            BelongsTo::make('Подписка', 'product', resource: ProductResource::class)->nullable(),
            BelongsTo::make('Источник', 'source', resource: SourceResource::class)->nullable(),
        ];
    }
}
