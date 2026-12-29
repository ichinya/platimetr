<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq;

use App\Domains\Seo\PageContent;
use App\Models\Faq;
use App\MoonShine\Resources\Faq\Pages\FaqDetailPage;
use App\MoonShine\Resources\Faq\Pages\FaqFormPage;
use App\MoonShine\Resources\Faq\Pages\FaqIndexPage;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends ModelResource<Faq, FaqIndexPage, FaqFormPage, FaqDetailPage> */
final class FaqResource extends ModelResource
{
    protected string $model = Faq::class;

    protected string $title = 'Вопросы и ответы';

    protected string $column = 'question';

    /** @return list<ComponentContract> */
    public static function listingFields(): array
    {
        return [
            Text::make('Вопрос', 'question')->sortable(),
            ...PageContent::available() ? [Text::make('Страница', 'page_path')->sortable()] : [],
            Number::make('Порядок', 'sort_order')->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
        ];
    }

    protected function pages(): array
    {
        return [FaqIndexPage::class, FaqFormPage::class, FaqDetailPage::class];
    }

    protected function search(): array
    {
        return ['question', 'answer'];
    }
}
