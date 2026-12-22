<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Domains\Cards\CardCatalog;
use MoonShine\Laravel\Pages\Page;
use MoonShine\UI\Components\FlexibleRender;

final class CardPlans extends Page
{
    public function getTitle(): string
    {
        return 'Тарифы карт';
    }

    protected function components(): iterable
    {
        return [
            FlexibleRender::make(view('moonshine.card-plans', [
                'plans' => app(CardCatalog::class)->planSettings()->orderBy('p.name')->orderBy('c.id')->get(),
            ])),
        ];
    }
}
