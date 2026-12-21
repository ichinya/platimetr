<?php

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantService;
use App\Domains\Pricing\TaxRegions;
use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class CatalogController extends Controller
{
    public function __construct(private readonly MerchantCatalog $merchants) {}

    public function home(): View
    {
        return view('home', [
            'products' => $this->products()->limit(5)->get(),
            'featuredPlan' => $this->products()->where('slug', 'claude')->first()?->plans()
                ->where('is_published', true)->where('slug', 'max')->where('price_cents', '>', 0)->first(),
            'faqs' => Faq::where('is_published', true)->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function find(
        Request $request,
        ?string $service = null,
        ?string $tariff = null,
        ?string $tax = null,
    ): View|RedirectResponse {
        $products = $this->products()
            ->with(['plans' => fn (HasMany $plans) => $plans
                ->where('is_published', true)->orderBy('id')->with('source:id,name,url')])
            ->get();

        $fromQuery = $service === null && $request->filled('product') && $request->query('product') !== 'custom';
        if ($fromQuery) {
            $service = $request->query('product');
        }

        $selected = null;
        if ($service !== null) {
            $product = $products->firstWhere('slug', '===', $service);
            abort_if($product === null, 404);
            $legacyMonthly = $tariff !== null && str_ends_with($tariff, '-1m') && ! $product->plans->containsStrict('slug', $tariff);
            if ($legacyMonthly) {
                $tariff = $service === 'claude' && $tariff === 'max-5x-1m' ? 'max' : substr($tariff, 0, -3);
            }
            $selected = $this->resolvePlan($product, $tariff, $request);
            if ($legacyMonthly) {
                abort_unless(in_array($selected->period, ['месяц', 'календарный месяц'], true), 404);
                if ($tax !== null) {
                    $this->resolveTax($tax);
                }
            }

            $legacyExample = $service === 'claude' && $request->query('example') === '1';
            if ($legacyExample || $legacyMonthly || $fromQuery || $request->routeIs('catalog.legacy') || ($tariff === null && $selected !== null)) {
                $query = Arr::except($request->query(), ['product', 'service', 'tariff', 'tax', 'plan', 'q']);
                if ($legacyExample) {
                    unset($query['example']);
                }

                return redirect()->route('catalog.plan', [
                    'service' => $product->slug,
                    'tariff' => $selected?->slug,
                    'tax' => $tax,
                ] + $query, $legacyMonthly ? 301 : 302);
            }

            $picker = $selected === null && ! $request->boolean('invoice');
            $services = $picker ? $this->merchants->serviceOffers($product) : collect();
            if ($picker && ($product->plans->isNotEmpty() || $services->isNotEmpty())) {
                return view('plans', [
                    'product' => $product,
                    'services' => $services->map(static fn (Collection $offers, string $key): array => [
                        'kind' => MerchantService::from($key),
                        'minimum' => $offers->first()['quote']['sbp'],
                    ]),
                    'periods' => $product->plans
                        ->sortBy(static fn (ProductPlan $plan): array => [
                            match ($plan->period) {
                                'месяц' => 0,
                                'год' => 1,
                                default => 2,
                            },
                            $plan->price_cents ?? PHP_INT_MAX,
                        ])
                        ->groupBy('period'),
                ]);
            }
        }

        return view('find', [
            ...$this->merchants->forProduct($product ?? null),
            'service' => $service,
            'selectedPlan' => $selected?->id,
            'tax' => $tax === null ? null : $this->resolveTax($tax),
            'products' => $products->map(fn (Product $product): array => [
                'slug' => $product->slug,
                'path' => route('catalog.plan', ['service' => $product->slug], false),
                'name' => $product->name,
                'mark' => $product->mark,
                'aliases' => $product->aliases,
                'plans' => $product->plans->map(fn (ProductPlan $plan): array => [
                    'id' => $plan->id,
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

    /** @return array{mode: string, value?: string} */
    private function resolveTax(string $segment): array
    {
        $segment = mb_strtolower($segment);
        if (preg_match('/^(?:(?:tax|nalog|налог)[- ]?)?([0-9]{1,3}(?:[.,][0-9]{1,4})?)$/D', $segment, $matches)) {
            $rate = str_replace(',', '.', $matches[1]);
            abort_if($rate > 100, 404);

            return ['mode' => 'custom', 'value' => $rate];
        }

        if (in_array($segment, ['us', 'usa', 'united-states', 'сша'], true)) {
            return ['mode' => 'US'];
        }

        foreach (TaxRegions::all() as $region) {
            $names = [$region['slug'], strtolower($region['code']), mb_strtolower($region['name']), ...($region['aliases'] ?? [])];
            if (in_array($segment, $names, true)) {
                return ['mode' => $region['code']];
            }
        }

        abort(404);
    }

    private function resolvePlan(Product $product, ?string $tariff, Request $request): ?ProductPlan
    {
        $plans = $product->plans;
        if ($tariff !== null) {
            $plan = $plans->firstWhere('slug', '===', $tariff);
            if ($plan === null && $product->slug === 'chatgpt' && $tariff === 'pro') {
                $plan = $plans->firstWhere('slug', 'pro-200');
            }
        } elseif ($request->filled('tariff')) {
            $plan = $plans->firstWhere('name', '===', $request->query('tariff'));
        } elseif ($request->filled('plan')) {
            $plan = $plans->first(fn (ProductPlan $plan): bool => (string) $plan->id === $request->query('plan'));
        } elseif ($product->slug === 'claude' && $request->query('example') === '1') {
            $plan = $plans->firstWhere('slug', 'max');
        } else {
            return null;
        }

        abort_if($plan === null, 404);

        return $plan;
    }

    /** @return Builder<Product> */
    private function products(): Builder
    {
        return Product::where('is_published', true)->orderBy('sort_order')->orderBy('id');
    }
}
