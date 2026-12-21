<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Product\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends IndexPage<ProductResource> */
final class ProductIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return [
            Text::make('Сервис', 'name')->sortable(),
            Text::make('Код', 'slug'),
            Number::make('Порядок', 'sort_order')->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
        ];
    }
}
