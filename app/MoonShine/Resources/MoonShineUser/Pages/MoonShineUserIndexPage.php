<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\MoonShineUser\Pages;

use App\MoonShine\Resources\MoonShineUser\MoonShineUserResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Email;
use MoonShine\UI\Fields\Text;

/** @extends IndexPage<MoonShineUserResource> */
final class MoonShineUserIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return [
            Text::make('Имя', 'name')->sortable(),
            Email::make('Электронная почта', 'email')->sortable(),
            Date::make('Добавлен', 'created_at')->format('d.m.Y')->sortable(),
        ];
    }
}
