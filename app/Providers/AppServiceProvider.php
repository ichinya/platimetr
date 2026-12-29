<?php

namespace App\Providers;

use App\Domains\Cards\CardCatalog;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\OfferType;
use App\Domains\Pricing\TaxRegions;
use App\Domains\Seo\PageContent;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as Template;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(MerchantRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The package provider also schedules a static sitemap that would shadow our live route.
        $this->loadViewsFrom(base_path('vendor/ichinya/laravel-sitemap/src/resources/views'), 'ichi-sitemap');

        View::composer(['home', 'find', 'plans', 'tools', 'cards.*', 'profiles.*', 'intermediaries.store',
            'intermediaries.comparison', 'intermediaries.offer', 'intermediaries.offers.*'], static function (Template $view): void {
                /** @var array{planPages?:array<int,array{path:string,title:string,description:string,heading:string}>,selectedPlan?:?int,...} $data */
                $data = $view->getData();
                $plans = $data['planPages'] ?? [];
                $selectedId = $data['selectedPlan'] ?? null;
                $selected = $selectedId !== null ? ($plans[$selectedId] ?? null) : null;
                $path = $selected['path'] ?? '/'.ltrim(request()->path(), '/');
                $content = PageContent::load(array_values(array_unique([$path, ...array_column($plans, 'path')])));
                $view->with('seo', $content[$path]);
                if ($view->name() === 'find') {
                    $view->with('selectedPlan', $selected === null ? null : $selectedId);
                }
                if ($plans) {
                    foreach ($plans as $id => $plan) {
                        $settings = $content[$plan['path']];
                        $plans[$id]['title'] = $settings->title ?? $plan['title'];
                        $plans[$id]['description'] = $settings->description ?? $plan['description'];
                        $plans[$id]['customHeading'] = $settings->heading;
                    }
                    $view->with('planPages', $plans)->with('planContent', $content);
                }
            });

        View::composer('tools', static function (Template $view): void {
            $view->with('offerTypes', array_map(static fn (OfferType $type): array => [
                'id' => $type->value, 'label' => $type->label(), 'description' => $type->description(),
            ], OfferType::cases()));
            $view->with('merchants', app(MerchantCatalog::class)->all());
        });

        View::composer(['home', 'tools'], static function (Template $view): void {
            $view->with('taxRegions', TaxRegions::all());
        });

        View::composer(['home', 'find', 'tools', 'moonshine.parsers'], static function (Template $view): void {
            $view->with(app(CardCatalog::class)->calculatorData());
        });
    }
}
