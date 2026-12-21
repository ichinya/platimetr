<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Product\Pages;

use App\Models\Product;
use App\MoonShine\Resources\Product\ProductResource;
use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends FormPage<ProductResource> */
final class ProductFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
                Text::make('Название сервиса', 'name')->required(),
                Text::make('Код в ссылках', 'slug')->required()->hint('Строчные латинские буквы, цифры и дефис. При смене кода старые ссылки перестанут работать.'),
                Text::make('Другие названия', 'aliases')->nullable()->hint('Через запятую, например «Клод, Клауд».'),
                Number::make('Порядок', 'sort_order')->min(0)->default(100)->required()->hint('Первые три опубликованные подписки видны на главной.'),
                Checkbox::make('Показывать на сайте', 'is_published'),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::notIn(Product::reservedSlugs()), Rule::unique('products')->ignore($item->getKey())],
            'aliases' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_published' => ['boolean'],
        ];
    }
}
