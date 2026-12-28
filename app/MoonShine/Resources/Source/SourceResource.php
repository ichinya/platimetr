<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Source;

use App\Models\Source;
use App\MoonShine\Resources\Source\Pages\SourceDetailPage;
use App\MoonShine\Resources\Source\Pages\SourceFormPage;
use App\MoonShine\Resources\Source\Pages\SourceIndexPage;
use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\ListOf;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Text;

/** @extends ModelResource<Source, SourceIndexPage, SourceFormPage, SourceDetailPage> */
final class SourceResource extends ModelResource
{
    /** @var literal-string */
    private const string USAGE = <<<'SQL'
        sources.id IN (
            SELECT source_id FROM plan_terms
            UNION ALL
            SELECT source_id FROM plan_prices
            UNION ALL
            SELECT source_id FROM merchant_offers
            UNION ALL
            SELECT source_id FROM merchant_offer_prices
            UNION ALL
            SELECT source_id FROM merchant_payment_methods
            UNION ALL
            SELECT source_id FROM card_plans
            UNION ALL
            SELECT source_id FROM card_fees
            UNION ALL
            SELECT source_id FROM card_limits
            UNION ALL
            SELECT source_id FROM exchange_rates
            UNION ALL
            SELECT source_id FROM tax_rates
        )
        SQL;

    protected string $model = Source::class;

    protected string $title = 'Источники';

    protected string $column = 'name';

    /** @return list<ComponentContract> */
    public static function listingFields(): array
    {
        return [
            Text::make('Источник', 'name')->sortable(),
            Text::make('Ссылка', 'url'),
            Date::make('Изменён', 'updated_at')->format('d.m.Y')->sortable(),
        ];
    }

    protected function pages(): array
    {
        return [SourceIndexPage::class, SourceFormPage::class, SourceDetailPage::class];
    }

    protected function search(): array
    {
        return ['name', 'url'];
    }

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::MASS_DELETE);
    }

    protected function modifyQueryBuilder(Builder $builder): Builder
    {
        return $builder->select('sources.*')->selectRaw(self::USAGE.' AS in_use');
    }

    protected function isCan(Ability $ability): bool
    {
        if ($ability === Ability::DELETE && ($item = $this->getItem())) {
            if ($item->getAttribute('in_use') ?? Source::whereKey($item->getKey())->whereRaw(self::USAGE)->exists()) {
                return false;
            }
        }

        return parent::isCan($ability);
    }
}
