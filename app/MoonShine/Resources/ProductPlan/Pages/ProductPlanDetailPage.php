<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan\Pages;

use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\UI\Fields\Text;

/** @extends DetailPage<ProductPlanResource> */
final class ProductPlanDetailPage extends DetailPage
{
    protected function fields(): iterable
    {
        return [
            ...ProductPlanResource::listingFields(),
            Text::make('Слаг', 'slug')->nullable(),
            Text::make('Примечание', 'note'),
        ];
    }
}
