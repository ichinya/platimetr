<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan\Pages;

use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;

/** @extends FormPage<ProductPlanResource> */
final class ProductPlanFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
                BelongsTo::make('Подписка', 'product', resource: ProductResource::class)->required()->searchable(),
                Text::make('Название тарифа', 'name')->required(),
                Text::make('Цена, USD', 'price_usd')->nullable()->customAttributes(['inputmode' => 'decimal'])->hint('До двух знаков после запятой. Ручная правка имеет приоритет над данными парсера.'),
                Checkbox::make('Вернуть цену, источник и дату из парсера', 'use_feed_price')
                    ->canSee(fn (): bool => $this->getResource()?->getItem()?->channel === 'feed'),
                Text::make('Период', 'period')->required()->default('месяц'),
                BelongsTo::make('Источник', 'source', resource: SourceResource::class)->required()->searchable(),
                Date::make('Дата проверки', 'verified_on')->nullable()->hint('Укажите только дату фактической проверки цены.'),
                Textarea::make('Примечание для посетителей', 'note')->nullable(),
                Checkbox::make('Показывать на сайте', 'is_published'),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        $free = $item->getOriginal()->getAttribute('price_type') === 'free';

        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'source_id' => ['required', 'integer', 'exists:sources,id'],
            'name' => ['required', 'string', 'max:100', Rule::unique('plan_terms')->where('product_id', request()->integer('product_id'))->ignore($item->getKey())],
            'price_usd' => $free
                ? ['required', 'regex:/^0(?:[.,]0{1,2})?$/D']
                : ['nullable', 'regex:/^(?!0+(?:[.,]0{1,2})?$)\d{1,6}(?:[.,]\d{1,2})?$/D'],
            'period' => ['required', 'string', 'max:80'],
            'verified_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'use_feed_price' => ['boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_published' => ['boolean'],
        ];
    }
}
