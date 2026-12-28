<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\CardCatalog;
use App\Domains\Merchants\CatalogLinks;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\ProductOffers;
use App\Models\Product;
use Ichinya\LaravelSitemap\SitemapUrls;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function __invoke(CardCatalog $cards, MerchantCatalog $merchants): Response
    {
        $origin = rtrim(config()->string('app.url'), '/');
        $urls = new SitemapUrls;
        foreach (['home', 'find', 'cards.index', 'tools'] as $name) {
            $urls->addUrl($origin.route($name, [], false));
        }

        foreach (array_keys($cards->services()) as $slug) {
            $urls->addUrl($origin.route('cards.show', ['service' => $slug], false));
        }

        $products = Product::query()->where('is_published', true)
            ->with(['plans' => CatalogLinks::linkedPlans(...)])
            ->orderBy('id')->get();
        $catalogs = $merchants->all(products: $products);
        foreach ($products as $product) {
            $params = ['service' => $product->slug];
            $urls->addUrl($origin.route('catalog.plan', $params, false));
            foreach ($product->plans as $plan) {
                $urls->addUrl($origin.route('catalog.plan', $params + ['tariff' => $plan->slug], false));
            }
            foreach (ProductOffers::services($product, $catalogs)->keys() as $kind) {
                $urls->addUrl($origin.route('catalog.service', $params + ['kind' => $kind], false));
            }
        }

        foreach ($catalogs as $catalog) {
            $urls->addUrl($origin.$catalog['storeUrl']);
            foreach ($catalog['items'] as $item) {
                $urls->addUrl($origin.$item['path']);
            }
        }

        return response()->view('ichi-sitemap::sitemap', ['urls' => $urls->getList()], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
