<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq\Pages;

use App\MoonShine\Resources\Faq\FaqResource;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Number;
use MoonShine\UI\Fields\Text;

/** @extends DetailPage<FaqResource> */
final class FaqDetailPage extends DetailPage
{
    protected function fields(): iterable
    {
        return [
            Text::make('Вопрос', 'question')->sortable(),
            Number::make('Порядок', 'sort_order')->sortable(),
            Checkbox::make('На сайте', 'is_published')->sortable(),
            Text::make('Ответ', 'answer'),
        ];
    }
}
