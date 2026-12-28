<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantContract;
use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\OfferType;
use App\Domains\Merchants\OfferVisibility;
use App\Parsers\Merchants\BolotoStore;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class IntermediaryController extends Controller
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
        $catalog = $this->catalog->get($provider) ?? abort(404);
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
        $catalog = $this->catalog->get($provider, OfferVisibility::AllPublished) ?? abort(404);
        $item = collect($catalog['items'])->firstWhere('slug', '===', $offer);
        abort_if($item === null, 404);

        $items = collect($catalog['items'])->whereNotNull('quote');

        /** @var View */
        return view()->first(["intermediaries.offers.{$shop}", 'intermediaries.offer'], [
            'shop' => $shop, 'name' => $provider->name(),
            'item' => $item,
            ...OfferComparison::forOffer($item, $items),
            'date' => $catalog['date'],
            'fees' => $catalog['fees'] ?? null,
            'source' => $catalog['source'],
            'rub' => $this->rubles(...),
        ]);
    }

    public function legacyOffer(BolotoStore $store, string $offer): RedirectResponse
    {
        abort_if($this->catalog->get($this->provider('boloto'), OfferVisibility::AllPublished) === null, 404);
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
