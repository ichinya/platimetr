<?php

use App\Domains\Merchants\MerchantService;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckParserController;
use App\Http\Controllers\CheckParserGroupController;
use App\Http\Controllers\IntermediaryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SyncParserController;
use App\Http\Controllers\UpdateCardPlanController;
use App\Http\Controllers\UpdateSeoPageController;
use App\Models\Product;
use Illuminate\Routing\Router;
use MoonShine\Laravel\Http\Middleware\Authenticate;

$router = app(Router::class);

$router->get('/', [CatalogController::class, 'home'])->name('home');
$router->get('/sitemap.xml', SitemapController::class)->name('sitemap');
$router->get('/find', [CatalogController::class, 'find'])->name('find');
$router->get('/find.json', [CatalogController::class, 'suggestions'])->name('catalog.suggestions');
$router->view('/tools', 'tools')->name('tools');

$router->prefix((string) config('moonshine.prefix'))->middleware(Authenticate::class)->group(function (Router $router): void {
    $router->post('seo-pages', UpdateSeoPageController::class)->name('seo-pages.update');
    $router->post('card-plans/{plan}', UpdateCardPlanController::class)->whereNumber('plan')->name('card-plans.update');
    $router->post('parsers/services/{service}/check', CheckParserGroupController::class)->name('parsers.check-group');
    $router->post('parsers/{key}/check', CheckParserController::class)->name('parsers.check');
    $router->post('parsers/{key}/sync', SyncParserController::class)->name('parsers.sync');
});

$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
$router->get('/services', [ProfileController::class, 'services'])->name('profiles.services');
$router->get('/services/{service}', [ProfileController::class, 'service'])->where('service', $slug)->name('profiles.service');
$router->get('/providers', [ProfileController::class, 'providers'])->name('profiles.providers');
$router->get('/providers/{provider}', [ProfileController::class, 'provider'])->where('provider', $slug)->name('profiles.provider');
$router->get('/cards/{service}/{card}', [ProfileController::class, 'card'])
    ->where(['service' => $slug, 'card' => $slug])->name('cards.plan');
$router->get('/shops', [IntermediaryController::class, 'index'])->name('intermediaries.index');
$router->prefix('shops/{shop}')->where(['shop' => $slug])->group(function (Router $router) use ($slug): void {
    $router->get('/', [IntermediaryController::class, 'store'])->name('intermediaries.store');
    $router->get('/{offer}', [IntermediaryController::class, 'show'])->where('offer', $slug)->name('intermediaries.offer');
});

$router->get('/cards', [CardController::class, 'index'])->name('cards.index');
$router->get('/cards/{service}', [CardController::class, 'show'])->where('service', $slug)->name('cards.show');

$router->get('/find/{service}/{kind}', [CatalogController::class, 'compareService'])
    ->where('service', $slug)
    ->whereIn('kind', array_column(MerchantService::cases(), 'value'))
    ->name('catalog.service');
$router->get('/find/{service}/{tariff?}/{tax?}', [CatalogController::class, 'find'])
    ->where(['service' => $slug, 'tariff' => $slug])
    ->name('catalog.plan');

$reserved = implode('|', array_map(static fn (string $path): string => preg_quote($path, '#'), Product::reservedSlugs()));
$router->get('/{service}/{tariff?}', [CatalogController::class, 'find'])
    ->where(['service' => '(?!(?:'.$reserved.')(?:/|$))'.$slug, 'tariff' => $slug])
    ->name('catalog.legacy');
