<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Domains\Cards\ManualCardPlans;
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
            FlexibleRender::make(view('moonshine.card-plans', ['items' => app(ManualCardPlans::class)->all()])),
        ];
    }
}
