<?php

declare(strict_types=1);

namespace App\MoonShine\Layouts;

use App\MoonShine\Pages\CardPlans;
use App\MoonShine\Pages\Parsers;
use App\MoonShine\Pages\SeoPages;
use App\MoonShine\Resources\Faq\FaqResource;
use App\MoonShine\Resources\MoonShineUser\MoonShineUserResource;
use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use MoonShine\Contracts\ColorManager\ColorManagerContract;
use MoonShine\Laravel\Layouts\AppLayout;
use MoonShine\MenuManager\MenuItem;

final class MoonShineLayout extends AppLayout
{
    protected function menu(): array
    {
        return [
            MenuItem::make(static fn (): string => route('moonshine.index'), 'Обзор')->icon('squares-2x2'),
            MenuItem::make(ProductResource::class)->icon('rectangle-stack'),
            MenuItem::make(ProductPlanResource::class)->icon('banknotes'),
            MenuItem::make(SourceResource::class)->icon('link'),
            MenuItem::make(CardPlans::class, 'Тарифы карт')->icon('credit-card'),
            MenuItem::make(SeoPages::class, 'SEO страниц')->icon('document-text'),
            MenuItem::make(Parsers::class, 'Парсеры')->icon('code-bracket'),
            MenuItem::make(FaqResource::class)->icon('question-mark-circle'),
            MenuItem::make(MoonShineUserResource::class)->icon('users'),
            MenuItem::make(static fn (): string => route('home'), 'Открыть сайт', blank: true)->icon('arrow-top-right-on-square'),
        ];
    }

    protected function colors(ColorManagerContract $colorManager): void
    {
        parent::colors($colorManager);
        $colorManager->set('primary', '#3158f5');
    }

    protected function getFooterMenu(): array
    {
        return [];
    }

    protected function getFooterCopyright(): string
    {
        return 'Платиметр';
    }
}
