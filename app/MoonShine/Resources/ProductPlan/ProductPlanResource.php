<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan;

use App\Models\ProductPlan;
use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanDetailPage;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanFormPage;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanIndexPage;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Text;

/** @extends ModelResource<ProductPlan, ProductPlanIndexPage, ProductPlanFormPage, ProductPlanDetailPage> */
final class ProductPlanResource extends ModelResource
{
    protected string $model = ProductPlan::class;

    protected string $title = 'Тарифы';

    protected string $column = 'name';

    protected array $with = ['product', 'currentPrices.source'];

    /** @return ($orFail is true ? DataWrapperContract<ProductPlan> : DataWrapperContract<ProductPlan>|null) */
    public function findItem(bool $orFail = false): ?DataWrapperContract
    {
        $item = parent::findItem($orFail);
        $term = $item?->getOriginal();
        $price = $term?->usdPrice();
        if ($term !== null && $term->channel === 'feed' && $price?->channel === 'manual') {
            $term->source_id = $price->source_id;
            $term->verified_on = $price->verified_on;
        }

        return $item;
    }

    /** @return list<ComponentContract> */
    public static function listingFields(): array
    {
        return [
            BelongsTo::make('Подписка', 'product', resource: ProductResource::class),
            Text::make('Тариф', 'name')->sortable(),
            Text::make('Цена, USD', 'price_usd'),
            Text::make('Период', 'period'),
            Text::make('Обновление', 'sync_mode'),
            Text::make('Источник', 'price_source', static fn (ProductPlan $term): ?string => $term->usdPrice()?->source->name),
            Date::make('Проверено', 'verified_on', static fn (ProductPlan $term): ?string => $term->usdPrice()?->verified_on?->format('d.m.Y'))->format('d.m.Y')->nullable()->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
        ];
    }

    protected function pages(): array
    {
        return [ProductPlanIndexPage::class, ProductPlanFormPage::class, ProductPlanDetailPage::class];
    }

    protected function search(): array
    {
        return ['name', 'period'];
    }
}
