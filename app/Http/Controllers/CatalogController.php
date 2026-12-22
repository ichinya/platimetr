<?php

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantService;
use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class CatalogController extends Controller
{
    public function __construct(private readonly MerchantCatalog $merchants) {}

    public function home(): View
    {
        return view('home', [
            'products' => $this->products()->withMin([
                'plans as monthly_cents' => static fn (Builder $plans) => $plans
                    ->where('is_published', true)->where('months', 1)->where('price_cents', '>', 0),
            ], 'price_cents')->limit(5)->get(),
            'featuredPlan' => $this->products()->where('slug', 'claude')->first()?->plans()
                ->where('is_published', true)->where('slug', 'max')->where('price_cents', '>', 0)->first(),
            'faqs' => Faq::query()->where('is_published', true)->orderBy('sort_order')->orderBy('id')->get(),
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
            ->with(['plans' => static fn (Relation $plans) => $plans
                ->where('is_published', true)->orderBy('id')->with('source:id,name,url')])
            ->get();

        $fromQuery = $service === null && $request->filled('product') && $request->query('product') !== 'custom';
        if ($fromQuery) {
            $service = $request->query('product');
        }

        $product = null;
        $selected = null;
        if ($service !== null) {
            $product = $products->firstWhere('slug', '===', $service);
            abort_if($product === null, 404);
            $selected = new CatalogRedirect($request, $product, $fromQuery)->resolve($tariff, $tax);
            if ($selected instanceof RedirectResponse) {
                return $selected;
            }
            $picker = $selected === null && ! $request->boolean('invoice');
            $services = $picker ? $this->merchants->serviceOffers($product) : collect();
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

        return view('find', [
            ...$this->merchants->forProduct($product),
            'service' => $service,
            'selectedPlan' => $selected?->id,
            'tax' => $tax === null ? null : CatalogSelection::resolveTax($tax),
            'products' => $products->map(static fn (Product $product): array => [
                'slug' => $product->slug,
                'path' => route('catalog.plan', ['service' => $product->slug], false),
                'name' => $product->name,
                'mark' => $product->mark,
                'aliases' => $product->aliases,
                'plans' => $product->plans->map(static fn (ProductPlan $plan): array => [
                    'id' => $plan->id,
                    'planId' => $plan->plan_id,
                    'months' => $plan->months,
                    'path' => route('catalog.plan', [
                        'service' => $product->slug,
                        'tariff' => $plan->id === $selected?->id ? $tariff : $plan->slug,
                    ], false),
                    'name' => $plan->name,
                    'legacyName' => $plan->legacyName($product->slug),
                    'amount' => $plan->price_usd,
                    'regionalPrices' => $plan->regional_prices,
                    'period' => $plan->period,
                    'note' => $plan->note,
                    'verified' => $plan->verified_on?->format('d.m.Y'),
                    'source' => $plan->source->name,
                    'url' => $plan->source->url,
                ]),
            ]),
        ]);
    }

    public function compareService(string $service, MerchantService $kind): View
    {
        $product = $this->products()->where('slug', $service)->firstOrFail();
        $items = $this->merchants->serviceOffers($product)->get($kind->value);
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
