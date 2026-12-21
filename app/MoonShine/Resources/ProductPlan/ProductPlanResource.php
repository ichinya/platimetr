<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\ProductPlan;

use App\Models\ProductPlan;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanDetailPage;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanFormPage;
use App\MoonShine\Resources\ProductPlan\Pages\ProductPlanIndexPage;
use MoonShine\Laravel\Resources\ModelResource;

/** @extends ModelResource<ProductPlan, ProductPlanIndexPage, ProductPlanFormPage, ProductPlanDetailPage> */
final class ProductPlanResource extends ModelResource
{
    protected string $model = ProductPlan::class;

    protected string $title = 'Тарифы';

    protected string $column = 'name';

    protected array $with = ['product', 'source'];

    protected function pages(): array
    {
        return [ProductPlanIndexPage::class, ProductPlanFormPage::class, ProductPlanDetailPage::class];
    }

    protected function search(): array
    {
        return ['name', 'period'];
    }
}
