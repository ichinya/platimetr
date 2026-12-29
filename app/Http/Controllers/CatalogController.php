<?php

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantService;
use App\Domains\Merchants\ProductOffers;
use App\Domains\Pricing\TaxRegions;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class CatalogController extends Controller
{
    public function __construct(private readonly MerchantCatalog $merchants) {}

    public function home(): View
    {
        $products = $this->products()->with(['plans' => ProductPlan::published(...)])
            ->limit(5)->get();
        foreach ($products as $product) {
            $product->setAttribute('has_plans', $product->plans->isNotEmpty());
            $product->setAttribute('monthly_cents', $product->plans->filter(static fn (ProductPlan $term): bool => $term->billingMonths() === 1)->where('price_cents', '>', 0)->min('price_cents'));
        }
        $claude = $products->firstWhere('slug', 'claude') ?? $this->products()->where('slug', 'claude')
            ->with(['plans' => ProductPlan::published(...)])->first();

        return view('home', [
            'products' => $products,
            'featuredPlan' => $claude?->plans->where('price_cents', '>', 0)->firstWhere('slug', 'max'),
        ]);
    }

    public function suggestions(): JsonResponse
    {
        $products = $this->products()->get(['slug', 'name', 'aliases']);

        return response()->json($products->map(static fn (Product $product): array => [
            'slug' => $product->slug,
            'name' => $product->name,
            'aliases' => $product->aliases,
            'path' => route('catalog.plan', ['service' => $product->slug], false),
        ]), options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function find(
        Request $request,
        ?string $service = null,
        ?string $tariff = null,
        ?string $tax = null,
    ): View|RedirectResponse {
        $products = $this->products()
            ->with(['plans' => ProductPlan::published(...), 'plans.currentPrices.source:id,name,url'])
            ->get();

        $fromQuery = $service === null && $request->filled('product') && $request->query('product') !== 'custom';
        if ($fromQuery) {
            $service = $request->query('product');
        }

        $catalogs = [];
        $product = null;
        $selected = null;
        if ($service !== null) {
            $product = $products->firstWhere('slug', '===', $service);
            abort_if($product === null, 404);
            $selected = new CatalogRedirect($request, $product, $fromQuery)->resolve($tariff, $tax);
            if ($selected instanceof RedirectResponse) {
                return $selected;
            }
            $catalogs = $this->merchants->all(products: $products);
            $picker = $selected === null && ! $request->boolean('invoice');
            $services = $picker ? ProductOffers::services($product, $catalogs) : collect();
            if ($picker && ($product->plans->isNotEmpty() || $services->isNotEmpty())) {
                return view('plans', [
                    'product' => $product,
                    'services' => $services->map(static fn (Collection $offers, string $key): array => [
                        'kind' => MerchantService::from($key),
                        'minimum' => $offers->min('quote.sbp'),
                    ]),
                    ...PlanOptions::forProduct($product),
                ]);
            }
        }

        $regions = TaxRegions::all();

        return view('find', [
            'catalogProduct' => $product,
            'plan' => $selected,
            'planPages' => $product && $selected ? PlanOptions::pages($product) : [],
            'taxRegions' => $regions,
            ...ProductOffers::group($product, $catalogs),
            'service' => $service,
            'selectedPlan' => $selected?->id,
            'tax' => $tax === null ? null : CatalogSelection::resolveTax($tax, $regions),
            'products' => $products->map(static fn (Product $item): array => self::calculatorProduct($item, $selected, $tariff)),
        ]);
    }

    /** @return array{slug:string,path:string,name:string,mark:?string,aliases:?string,plans:Collection<int,array<string,mixed>>} */
    private static function calculatorProduct(Product $product, ?ProductPlan $selected, ?string $tariff): array
    {
        return [
            'slug' => $product->slug,
            'path' => route('catalog.plan', ['service' => $product->slug], false),
            'name' => $product->name,
            'mark' => $product->mark,
            'aliases' => $product->aliases,
            'plans' => $product->plans->map(static fn (ProductPlan $plan): array => [
                'id' => $plan->id,
                'planId' => $plan->plan_id,
                'months' => $plan->billingMonths(),
                'path' => route('catalog.plan', [
                    'service' => $product->slug,
                    'tariff' => $plan->id === $selected?->id ? $tariff : $plan->slug,
                ], false),
                'name' => $plan->name,
                'legacyName' => $plan->legacy_name,
                'amount' => $plan->price_usd,
                'regionalPrices' => $plan->regional_prices,
                'period' => $plan->period,
                'note' => $plan->note,
                'verified' => $plan->usdPrice()?->verified_on?->format('d.m.Y'),
                'source' => $plan->usdPrice()?->source->name,
                'url' => $plan->usdPrice()?->source->url,
            ]),
        ];
    }

    public function compareService(string $service, MerchantService $kind): View
    {
        $product = $this->products()->where('slug', $service)->firstOrFail();
        $items = ProductOffers::services($product, $this->merchants->all())->get($kind->value);
        abort_if($items === null, 404);

        return view('intermediaries.comparison', [
            'product' => $product,
            'kind' => $kind,
            'items' => $items,
        ]);
    }

    /** @return Builder<Product> */
    private function products(): Builder
    {
        return Product::query()->where('is_published', true)->orderBy('sort_order')->orderBy('id');
    }
}
