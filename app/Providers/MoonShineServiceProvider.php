<?php

declare(strict_types=1);

namespace App\Providers;

use App\MoonShine\Pages\CardPlans;
use App\MoonShine\Pages\Parsers;
use App\MoonShine\Pages\SeoPages;
use App\MoonShine\Resources\Faq\FaqResource;
use App\MoonShine\Resources\MoonShineUser\MoonShineUserResource;
use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\MoonShine\Resources\Source\SourceResource;
use Illuminate\Support\ServiceProvider;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Laravel\DependencyInjection\MoonShineConfigurator;

class MoonShineServiceProvider extends ServiceProvider
{
    /**
     * @param  CoreContract<MoonShineConfigurator>  $core
     */
    public function boot(CoreContract $core): void
    {
        $core
            ->resources([
                MoonShineUserResource::class,
                ProductResource::class,
                SourceResource::class,
                ProductPlanResource::class,
                FaqResource::class,
            ])
            ->pages([
                ...$core->getConfig()->getPages(),
                Parsers::class,
                CardPlans::class,
                SeoPages::class,
            ]);
    }
}
