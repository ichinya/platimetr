<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Cards\CardCatalog;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Seo\PublicPages;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Contracts\View\View;

final class ProfileController extends Controller
{
    public function services(): View
    {
        $services = Product::query()->where('is_published', true)->orderBy('sort_order')->orderBy('id')->pluck('name', 'slug');

        return view('profiles.index', ['groups' => ['Сервисы' => $services], 'services' => true]);
    }

    public function providers(CardCatalog $cards, MerchantCatalog $shops): View
    {
        return view('profiles.index', ['groups' => [
            'Посредники по оплате' => collect($shops->all())->map(static fn (array $shop): string => $shop['name']),
            'Провайдеры карт' => collect($cards->services())->pluck('name', 'slug'),
        ], 'services' => false]);
    }

    public function service(string $service): View
    {
        $product = Product::query()->where('is_published', true)->where('slug', $service)
            ->with(['plans' => ProductPlan::published(...), 'plans.currentPrices.source'])->firstOrFail();

        return view('profiles.show', [
            'slug' => $product->slug, 'name' => $product->name, 'product' => $product,
            'category' => 'Сервис', 'action' => $product->plans->isEmpty() ? 'Рассчитать оплату' : 'Выбрать тариф', 'link' => route('catalog.plan', $product->slug),
        ]);
    }

    public function provider(string $provider, CardCatalog $cards, MerchantCatalog $shops): View
    {
        $company = $cards->services()[$provider] ?? null;
        if ($company !== null) {
            return view('profiles.show', [
                'slug' => $provider, 'name' => $company['name'], 'company' => $company,
                'category' => 'Провайдер карт', 'action' => 'Условия и комиссии', 'link' => route('cards.show', $provider),
            ]);
        }

        $shop = $shops->all()[$provider] ?? null;
        abort_if($shop === null, 404);

        return view('profiles.show', [
            'slug' => $provider, 'name' => $shop['name'], 'shop' => $shop,
            'category' => 'Посредник по оплате', 'action' => 'Открыть витрину', 'link' => $shop['storeUrl'],
        ]);
    }

    public function card(string $service, string $card, CardCatalog $cards): View
    {
        $company = $cards->services()[$service] ?? null;
        abort_if($company === null, 404);

        $path = route('cards.plan', [$service, $card], false);
        foreach ($company['plans'] as $plan) {
            if (PublicPages::cardPath($service, $plan['id']) === $path) {
                return view('profiles.show', [
                    'slug' => $service, 'name' => $company['name'], 'company' => $company, 'card' => $plan,
                    'category' => 'Карта', 'action' => 'Рассчитать пополнение', 'link' => route('tools', ['card' => $plan['id']]).'#topup',
                ]);
            }
        }

        abort(404);
    }
}
