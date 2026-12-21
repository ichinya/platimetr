<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Source\Pages;

use App\MoonShine\Resources\Source\SourceResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Text;

/** @extends IndexPage<SourceResource> */
final class SourceIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return [
            Text::make('Источник', 'name')->sortable(),
            Text::make('Ссылка', 'url'),
            Date::make('Изменён', 'updated_at')->format('d.m.Y')->sortable(),
        ];
    }
}
