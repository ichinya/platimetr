<?php

declare(strict_types=1);

namespace App\Domains\Seo;

use App\Domains\Cards\CardCatalog;
use App\Domains\Merchants\CatalogLinks;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\MerchantService;
use App\Domains\Merchants\ProductOffers;
use App\Models\Product;

/** @phpstan-type PageScope array{cards:bool, merchants:bool, plans:bool, services:list<string>|null} */
final readonly class PublicPages
{
    public function __construct(private CardCatalog $cards, private MerchantCatalog $merchants, private MerchantRegistry $registry) {}

    public static function cardPath(string $provider, string $id): string
    {
        $slug = $provider === $id ? 'virtual' : str($id)->chopStart($provider.'-')->toString();

        return route('cards.plan', [$provider, $slug], false);
    }

    /**
     * @param  list<string>|null  $paths
     * @return array<string,string>
     */
    public function all(?array $paths = null): array
    {
        $pages = [
            '/' => 'Главная',
            route('find', [], false) => 'Подписки',
            route('cards.index', [], false) => 'Карты',
            route('tools', [], false) => 'Калькуляторы',
            route('intermediaries.index', [], false) => 'Посредники',
            route('profiles.services', [], false) => 'Обзоры сервисов',
            route('profiles.providers', [], false) => 'Поставщики',
        ];

        $scope = $this->scope($paths);
        if ($scope['cards']) {
            $pages += $this->cardPages();
        }
        $pages += $this->catalogPages($scope);

        return $paths === null ? $pages : array_intersect_key($pages, array_flip($paths));
    }

    /**
     * @param  list<string>|null  $paths
     * @return PageScope
     */
    private function scope(?array $paths): array
    {
        if ($paths === null) {
            return ['cards' => true, 'merchants' => true, 'plans' => true, 'services' => null];
        }

        $scope = ['cards' => false, 'merchants' => false, 'plans' => false, 'services' => []];
        foreach ($paths as $path) {
            [$section, $slug, $detail] = array_pad(explode('/', ltrim($path, '/'), 3), 3, '');
            if ($slug === '') {
                continue;
            }
            if ($section === 'providers') {
                $section = $this->registry->find($slug) ? 'shops' : 'cards';
            }
            if ($section === 'cards' || $section === 'shops') {
                $scope[$section === 'cards' ? 'cards' : 'merchants'] = true;

                continue;
            }
            if ($section !== 'find' && $section !== 'services') {
                continue;
            }
            $scope['services'][] = $slug;
            if ($detail !== '') {
                $scope[MerchantService::tryFrom($detail) ? 'merchants' : 'plans'] = true;
            }
        }

        return $scope;
    }

    /** @return array<string,string> */
    private function cardPages(): array
    {
        $pages = [];
        foreach ($this->cards->services() as $slug => $provider) {
            $name = $provider['name'];
            $pages[route('profiles.provider', $slug, false)] = 'Провайдер '.$name;
            $pages[route('cards.show', $slug, false)] = 'Тарифы карт '.$name;
            foreach ($provider['plans'] as $card) {
                $pages[self::cardPath($slug, $card['id'])] = $name.' · '.$card['name'];
            }
        }

        return $pages;
    }

    /**
     * @param  PageScope  $scope
     * @return array<string,string>
     */
    private function catalogPages(array $scope): array
    {
        $pages = [];
        $products = null;
        if ($scope['services'] !== []) {
            $query = Product::query()->where('is_published', true);
            if ($scope['services'] !== null) {
                $query->whereIn('slug', $scope['services']);
            }
            if ($scope['plans'] || $scope['merchants']) {
                $query->with(['plans' => CatalogLinks::linkedPlans(...)]);
            }
            $products = $query->orderBy('id')->get();
        }
        $catalogs = $scope['merchants'] ? $this->merchants->all(products: $products) : [];
        foreach ($products ?? [] as $product) {
            $pages[route('profiles.service', $product->slug, false)] = 'Обзор '.$product->name;
            $pages[route('catalog.plan', $product->slug, false)] = 'Тарифы '.$product->name;
            foreach ($scope['plans'] ? $product->plans : [] as $plan) {
                $pages[route('catalog.plan', [$product->slug, $plan->slug], false)] = $product->name.' '.$plan->name.' · '.$plan->period;
            }
            foreach ($scope['merchants'] ? ProductOffers::services($product, $catalogs)->keys() : [] as $kind) {
                $pages[route('catalog.service', [$product->slug, $kind], false)] = $product->name.' · '.MerchantService::from($kind)->label();
            }
        }

        foreach ($catalogs as $slug => $catalog) {
            $pages[route('profiles.provider', $slug, false)] = 'Посредник '.$catalog['name'];
            $pages[$catalog['storeUrl']] = 'Витрина '.$catalog['name'];
            foreach ($catalog['items'] as $item) {
                $pages[$item['path']] = $catalog['name'].' · '.$item['title'];
            }
        }

        return $pages;
    }
}
