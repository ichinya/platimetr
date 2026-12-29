<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class CatalogRedirect
{
    public function __construct(private readonly Request $request, private readonly Product $product, private readonly bool $fromQuery) {}

    public function resolve(?string $tariff, ?string $tax): ProductPlan|RedirectResponse|null
    {
        $service = $this->product->slug;
        $request = $this->request;
        $product = $this->product;
        $legacyMonthly = $tariff !== null && str_ends_with($tariff, '-1m') && ! $product->plans->pluck('slug')->containsStrict($tariff);
        if ($legacyMonthly) {
            $tariff = $service === 'claude' && $tariff === 'max-5x-1m' ? 'max' : substr($tariff, 0, -3);
        }
        $selected = CatalogSelection::resolvePlan($product, $tariff, $request);
        if ($legacyMonthly) {
            abort_if($selected === null, 404);
            abort_unless($selected->billingMonths() === 1, 404);
            if ($tax !== null) {
                CatalogSelection::resolveTax($tax);
            }
        }

        $legacyExample = $service === 'claude' && $request->query('example') === '1';
        if (in_array(true, [$legacyExample, $legacyMonthly, $this->fromQuery, $request->routeIs('catalog.legacy'), $tariff === null && $selected !== null], true)) {
            $query = Arr::except($request->query->all(), ['product', 'service', 'tariff', 'tax', 'plan', 'q']);
            if ($legacyExample) {
                unset($query['example']);
            }

            return redirect()->route('catalog.plan', [
                'service' => $product->slug,
                'tariff' => $selected?->slug,
                'tax' => $tax,
            ] + $query, $legacyMonthly || $request->routeIs('catalog.legacy') ? 301 : 302);
        }

        return $selected;
    }
}
