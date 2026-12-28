<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Pages\Crud\IndexPage;

/** @extends IndexPage<ProductPlanResource> */
final class ProductPlanIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return ProductPlanResource::listingFields();
    }

    protected function filters(): iterable
    {
        return [
            BelongsTo::make('Подписка', 'product', resource: ProductResource::class)->nullable(),
            BelongsTo::make('Источник', 'source', resource: SourceResource::class)->nullable(),
        ];
    }
}
