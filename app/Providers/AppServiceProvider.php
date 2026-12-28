<?php

namespace App\Providers;

use App\Domains\Cards\CardCatalog;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\OfferType;
use App\Domains\Pricing\TaxRegions;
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
