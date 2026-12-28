<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Product;

use App\Models\Product;
use App\MoonShine\Resources\Product\Pages\ProductDetailPage;
use App\MoonShine\Resources\Product\Pages\ProductFormPage;
use App\MoonShine\Resources\Product\Pages\ProductIndexPage;
use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\ListOf;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends ModelResource<Product, ProductIndexPage, ProductFormPage, ProductDetailPage> */
final class ProductResource extends ModelResource
{
    /** @var literal-string */
    private const string USAGE = <<<'SQL'
        products.id IN (
            SELECT product_id FROM product_plans
            UNION ALL
            SELECT product_id FROM merchant_offer_links
        )
        SQL;

    protected string $model = Product::class;

    protected string $title = 'Подписки';

    protected string $column = 'name';

    /** @return list<ComponentContract> */
    public static function listingFields(): array
    {
        return [
            Text::make('Сервис', 'name')->sortable(),
            Text::make('Код', 'slug'),
            Number::make('Порядок', 'sort_order')->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
        ];
    }

    protected function pages(): array
    {
        return [ProductIndexPage::class, ProductFormPage::class, ProductDetailPage::class];
    }

    protected function search(): array
    {
        return ['name', 'slug', 'aliases'];
    }

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::MASS_DELETE);
    }

    protected function modifyQueryBuilder(Builder $builder): Builder
    {
        return $builder->select('products.*')->selectRaw(self::USAGE.' AS in_use');
    }

    protected function isCan(Ability $ability): bool
    {
        if ($ability === Ability::DELETE && ($item = $this->getItem())) {
            if ($item->getAttribute('in_use') ?? Product::whereKey($item->getKey())->whereRaw(self::USAGE)->exists()) {
                return false;
            }
        }

        return parent::isCan($ability);
    }
}
