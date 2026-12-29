<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq\Pages;

use App\Domains\Seo\PageContent;
use App\Domains\Seo\PublicPages;
use App\MoonShine\Resources\Faq\FaqResource;
use Illuminate\Validation\Rule;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;

/** @extends FormPage<FaqResource> */
final class FaqFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
                ...PageContent::available() ? [
                    Select::make('Страница', 'page_path')->options(app(PublicPages::class)->all())->searchable()->default('/')->required(),
                ] : [],
                Text::make('Вопрос', 'question')->required(),
                Textarea::make('Ответ', 'answer')->required(),
                Number::make('Порядок', 'sort_order')->min(0)->default(100)->required(),
                Checkbox::make('Показывать на сайте', 'is_published'),
            ]),
        ];
    }

    protected function rules(DataWrapperContract $item): array
    {
        return [
            'page_path' => PageContent::available()
                ? ['sometimes', 'required', 'string', Rule::in(array_keys(app(PublicPages::class)->all()))]
                : ['prohibited'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_published' => ['boolean'],
        ];
    }
}
