<?php

use App\Domains\Merchants\MerchantService;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckParserController;
use App\Http\Controllers\CheckParserGroupController;
use App\Http\Controllers\IntermediaryController;
use App\Http\Controllers\SyncParserController;
use App\Models\Product;
use Illuminate\Support\Facades\Route;
use MoonShine\Laravel\Http\Middleware\Authenticate;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/find', [CatalogController::class, 'find'])->name('find');
Route::view('/tools', 'tools')->name('tools');

Route::prefix(config('moonshine.prefix'))->middleware(Authenticate::class)->group(function (): void {
    Route::post('parsers/services/{service}/check', CheckParserGroupController::class)->name('parsers.check-group');
    Route::post('parsers/{key}/check', CheckParserController::class)->name('parsers.check');
    Route::post('parsers/{key}/sync', SyncParserController::class)->name('parsers.sync');
});

$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
Route::get('/shops', [IntermediaryController::class, 'index'])->name('intermediaries.index');
Route::prefix('shops/{shop}')->where(['shop' => $slug])->group(function () use ($slug): void {
    Route::get('/', [IntermediaryController::class, 'store'])->name('intermediaries.store');
    Route::get('/{offer}', [IntermediaryController::class, 'show'])->where('offer', $slug)->name('intermediaries.offer');
});

Route::get('/cards', [CardController::class, 'index'])->name('cards.index');
Route::get('/cards/{service}', [CardController::class, 'show'])->where('service', $slug)->name('cards.show');

Route::get('/find/{service}/{kind}', [CatalogController::class, 'compareService'])
    ->where('service', $slug)
    ->whereIn('kind', array_column(MerchantService::cases(), 'value'))
    ->name('catalog.service');
Route::get('/find/{service}/{tariff?}/{tax?}', [CatalogController::class, 'find'])
    ->where(['service' => $slug, 'tariff' => $slug])
    ->name('catalog.plan');

$reserved = implode('|', array_map(static fn (string $path): string => preg_quote($path, '#'), Product::reservedSlugs()));
Route::get('/{service}/{tariff?}', [CatalogController::class, 'find'])
    ->where(['service' => '(?!(?:'.$reserved.')(?:/|$))'.$slug, 'tariff' => $slug])
    ->name('catalog.legacy');
