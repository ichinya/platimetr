<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Product\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;

/** @extends IndexPage<ProductResource> */
final class ProductIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return ProductResource::listingFields();
    }
}
