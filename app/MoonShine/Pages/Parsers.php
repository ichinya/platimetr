<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\OfferVisibility;
use App\Models\Product;
use App\MoonShine\Resources\Product\ProductResource;
use App\MoonShine\Resources\ProductPlan\ProductPlanResource;
use App\Parsers\ParserRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use MoonShine\Laravel\Pages\Page;
use MoonShine\UI\Components\FlexibleRender;

final class Parsers extends Page
{
    public function getTitle(): string
    {
        return 'Парсеры';
    }

    protected function components(): iterable
    {
        $registry = app(ParserRegistry::class);
        $parsers = $registry->all();
        $groups = $registry->byService();
        $products = Product::query()->whereIn('slug', array_keys($groups))
            ->get(['id', 'slug', 'name'])->keyBy('slug');

        $summary = DB::table('parser_runs')
            ->whereIn('parser_key', array_keys($parsers))
            ->groupBy('parser_key')
            ->select('parser_key')
            ->selectRaw('MAX(id) AS last_id')
            ->selectRaw("MAX(CASE WHEN status != 'failed' THEN checked_at END) AS succeeded_at")
            ->selectRaw("MAX(CASE WHEN status != 'failed' AND source_url IS NOT NULL AND snapshot_on IS NULL THEN checked_at END) AS online_at")
            ->selectRaw("MAX(CASE WHEN status = 'changed' THEN checked_at END) AS changed_at")
            ->selectRaw("MIN(CASE WHEN status = 'baseline' THEN checked_at END) AS baseline_at")
            ->get()->keyBy('parser_key');
        $lastRuns = DB::table('parser_runs')->whereIn('id', $summary->pluck('last_id'))
            ->get(['parser_key', 'status', 'record_count', 'checked_at', 'snapshot_on', 'error', 'source_url', 'fallback_reason', 'catalog_sync'])->keyBy('parser_key');

        $selected = $registry->find(request()->string('history')->toString());
        $history = $selected === null ? null : DB::table('parser_runs')
            ->where('parser_key', $selected->key())->latest('id')
            ->simplePaginate(10, ['status', 'origin', 'checked_at', 'snapshot_on', 'record_count', 'changed_keys', 'error', 'source_url', 'reference_url', 'fallback_reason', 'catalog_sync'])
            ->withQueryString();

        $plans = moonshine()->getResources()->findByClass(ProductPlanResource::class);
        if (! $plans instanceof ProductPlanResource) {
            throw new \LogicException('Ресурс тарифов не зарегистрирован.');
        }

        return [
            FlexibleRender::make(view('moonshine.parsers', [
                'groups' => $groups,
                'stores' => app(MerchantCatalog::class)->all(OfferVisibility::AllPublished),
                'warnings' => $registry->errors(),
                'products' => $products,
                'productResource' => moonshine()->getResources()->findByClass(ProductResource::class),
                'plansUrl' => $plans->getIndexPageUrl(),
                'summary' => $summary,
                'lastRuns' => $lastRuns,
                'selected' => $selected,
                'history' => $history,
                'statuses' => [
                    'baseline' => 'Первая загрузка',
                    'unchanged' => 'Без изменений',
                    'changed' => 'Данные изменились',
                    'failed' => 'Ошибка',
                    'new' => 'Ожидает проверки',
                ],
                'time' => static fn (?string $value): string => $value === null ? '—' :
                    Carbon::parse($value, 'UTC')->timezone('Asia/Yekaterinburg')->format('d.m.Y H:i:s'),
            ])),
        ];
    }
}
