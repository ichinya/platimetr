<?php

namespace Tests;

use App\Domains\Pricing\PriceHistory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $db = $app['db']->connection();
        if ($db->getDatabaseName() !== 'platimetr_testing' || $db->getConfig('username') !== 'platimetr_test') {
            throw new LogicException('PHPUnit requires the isolated mysql-test database. Clear the Laravel config cache before running tests.');
        }

        return $app;
    }

    protected function assertPublishedPlanPrice(string $service, string $tariff, int $amount, ?int $months = null): void
    {
        $prices = PriceHistory::currentPlanPrices()
            ->join('plan_terms as term', 'term.id', '=', 'price.term_id')
            ->join('product_plans as plan', 'plan.id', '=', 'term.plan_id')
            ->join('products as product', 'product.id', '=', 'plan.product_id')
            ->where('product.slug', $service)->where('term.slug', $tariff)
            ->where('product.is_published', true)->where('plan.is_published', true)->where('term.is_published', true)
            ->where('price.currency', 'USD')->where('price.market', '*');

        $row = $prices->select('price.amount_minor', 'term.months')->sole();
        $this->assertSame($amount, $row->amount_minor, $service.'/'.$tariff);
        if ($months !== null) {
            $this->assertSame($months, $row->months);
        }
    }
}
