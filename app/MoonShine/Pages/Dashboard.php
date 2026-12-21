<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use App\MoonShine\Resources\Faq\FaqResource;
use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use App\Parsers\ParserRegistry;
use MoonShine\Laravel\Pages\Page;
use MoonShine\MenuManager\Attributes\SkipMenu;
use MoonShine\UI\Components\FlexibleRender;

#[SkipMenu]
final class Dashboard extends Page
{
    public function getTitle(): string
    {
        return 'Обзор';
    }

    protected function components(): iterable
    {
        $resources = moonshine()->getResources();
        $plans = $resources->findByClass(ProductPlanResource::class);

        return [
            FlexibleRender::make(view('moonshine.dashboard', [
                'sections' => [
                    ['Подписки', Product::count(), $resources->findByClass(ProductResource::class)->getIndexPageUrl()],
                    ['Тарифы', ProductPlan::count(), $plans->getIndexPageUrl()],
                    ['Источники', Source::count(), $resources->findByClass(SourceResource::class)->getIndexPageUrl()],
                    ['Парсеры', count(app(ParserRegistry::class)->all()), route('moonshine.page', ['pageUri' => 'parsers'])],
                    ['Вопросы и ответы', Faq::count(), $resources->findByClass(FaqResource::class)->getIndexPageUrl()],
                ],
                'plans' => ProductPlan::with(['product', 'source'])->latest('updated_at')->orderByDesc('id')->limit(8)->get(),
                'planResource' => $plans,
            ])),
        ];
    }
}
