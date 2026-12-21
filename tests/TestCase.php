<?php

declare(strict_types=1);

namespace Tests;

use App\Domains\Pricing\PriceHistory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Laratesto\Testing\LaravelResponse;
use Laratesto\Testing\LaravelTestCase;
use LogicException;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Testo\Assert;

abstract class TestCase extends LaravelTestCase
{
    public function setLaravelApplication(Application $application): void
    {
        $db = $application->make(DatabaseManager::class)->connection();
        if (! $application->environment('testing') || $db->getDatabaseName() !== 'platimetr_testing'
            || $db->getConfig('username') !== 'platimetr_test' || $db->getConfig('host') !== '127.0.0.1'
            || (int) $db->getConfig('port') !== 13_307 || $db->getConfig('unix_socket')) {
            throw new LogicException('LaraTesto requires the isolated mysql-test database. Clear the Laravel config cache before running tests.');
        }

        parent::setLaravelApplication($application);
    }

    /** @param class-string<Seeder> $class */
    protected function seed(string $class = DatabaseSeeder::class): void
    {
        $this->artisan('db:seed', ['--class' => $class, '--no-interaction' => true])->assertSuccessful();
    }

    protected function fixture(string $name): string
    {
        $contents = file_get_contents(__DIR__.'/Fixtures/'.$name);
        if ($contents === false) {
            throw new LogicException("Missing fixture: {$name}");
        }

        return $contents;
    }

    protected function page(string $uri): PageResponse
    {
        return PageResponse::fromBaseResponse($this->get($uri)->response());
    }

    /** @param array<string, mixed> $data */
    protected function putJson(string $uri, array $data): LaravelResponse
    {
        $request = Request::createFromBase(SymfonyRequest::create(
            url($uri), 'PUT',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($data, JSON_THROW_ON_ERROR),
        ));
        $kernel = $this->app()->make(Kernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return new LaravelResponse($response);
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
        Assert::same($row->amount_minor, $amount, $service.'/'.$tariff);
        if ($months !== null) {
            Assert::same($row->months, $months);
        }
    }
}
