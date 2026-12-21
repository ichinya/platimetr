<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq\Pages;

use App\MoonShine\Resources\Faq\FaqResource;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;

/** @extends FormPage<FaqResource> */
final class FaqFormPage extends FormPage
{
    protected function fields(): iterable
    {
        return [
            Box::make([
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
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_published' => ['boolean'],
        ];
    }
}
