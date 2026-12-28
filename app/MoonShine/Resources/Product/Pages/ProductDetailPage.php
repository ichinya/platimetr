<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Product\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\UI\Fields\Text;

/** @extends DetailPage<ProductResource> */
final class ProductDetailPage extends DetailPage
{
    protected function fields(): iterable
    {
        return [
            ...ProductResource::listingFields(),
            Text::make('Другие названия', 'aliases'),
        ];
    }
}
