<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantContract;
use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\MerchantService;
use App\Domains\Merchants\OfferType;
use App\Models\Product;
use App\Parsers\Merchants\BolotoStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IntermediaryController extends Controller
{
    public function __construct(
        private readonly MerchantRegistry $registry,
        private readonly MerchantCatalog $catalog,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->to(route('tools').'#shops');
    }

    private function provider(string $shop): MerchantContract
    {
        return $this->registry->find($shop) ?? abort(404);
    }

    public function store(Request $request, string $shop): View
    {
        $provider = $this->provider($shop);
        $catalog = $this->catalog->get($provider);
        $type = $request->query('type');
        abort_if($type !== null && (! is_string($type) || ! OfferType::tryFrom($type)), 404);
        $items = collect($catalog['items']);

        return view('intermediaries.store', [
            'shop' => $shop,
            'name' => $catalog['storeName'],
            'estimated' => isset($catalog['fees']['sbp']),
            'date' => $catalog['date'],
            'groups' => ($type === null ? $items : $items->whereStrict('access', $type))->groupBy('category'),
            'types' => OfferType::cases(),
            'activeType' => $type,
            'counts' => $items->countBy('access'),
        ]);
    }

    public function show(string $shop, string $offer): View
    {
        $provider = $this->provider($shop);
        $catalog = $this->catalog->get($provider, includeUnavailable: true);
        $item = collect($catalog['items'])->firstWhere('slug', '===', $offer);
        abort_if($item === null, 404);

        $items = collect($catalog['items'])->whereNotNull('quote');
        $variants = $items->where('service', 'chatgpt')->whereInStrict('plan', ['Pro 100', 'Pro 200', 'Pro 500'])
            ->sortBy('plan');
        $product = $item['productId'] === null ? null : Product::where('is_published', true)->find($item['productId']);
        $link = $item['plan'] === null ? null : collect($item['links'])->firstWhere('productId', '===', $item['productId']);
        $terms = collect();
        if (isset($item['months'])) {
            $terms = $items->whereStrict('service', $item['service'])->whereNotNull('months')
                ->whereStrict($item['planId'] === null ? 'plan' : 'planId', $item['planId'] ?? $item['plan'])
                ->sortBy('months')->values();
        }
        $comparison = isset($link['planPath']) ? url($link['planPath']) : null;
        $annual = isset($link['annualPath']) ? url($link['annualPath']) : null;

        return view()->first(["intermediaries.offers.{$shop}", 'intermediaries.offer'], [
            'shop' => $shop, 'name' => $provider->name(),
            'item' => $item,
            'terms' => $terms,
            'annual' => $annual,
            'monthly' => $comparison,
            'variants' => $variants->contains('slug', $offer) ? $variants : [],
            'product' => $product,
            'serviceKind' => $product && $item['quote'] ? MerchantService::forOffer($item) : null,
            'comparison' => ($item['months'] ?? null) === 12 && $annual ? $annual : $comparison,
            'date' => $catalog['date'],
            'fees' => $catalog['fees'] ?? null,
            'source' => $catalog['source'],
            'rub' => $this->rubles(...),
        ]);
    }

    public function legacyOffer(BolotoStore $store, string $offer): RedirectResponse
    {
        foreach ($store->catalog()['items'] as $item) {
            if (BolotoStore::legacyOfferSlug($item['category'], $item['title']) === $offer) {
                return redirect()->route('intermediaries.offer', [
                    'shop' => 'boloto',
                    'offer' => BolotoStore::offerSlug($item['category'], $item['title']),
                ], 301);
            }
        }

        abort(404);
    }

    private function rubles(int $kopecks): string
    {
        return number_format($kopecks / 100, $kopecks % 100 ? 2 : 0, ',', ' ').' ₽';
    }
}
