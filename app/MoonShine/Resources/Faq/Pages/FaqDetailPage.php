<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq\Pages;

use App\MoonShine\Resources\Faq\FaqResource;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\UI\Fields\Text;

/** @extends DetailPage<FaqResource> */
final class FaqDetailPage extends DetailPage
{
    protected function fields(): iterable
    {
        return [
            ...FaqResource::listingFields(),
            Text::make('Ответ', 'answer'),
        ];
    }
}
