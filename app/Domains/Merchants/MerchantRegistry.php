<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\ProviderDiscovery;

final class MerchantRegistry
{
    /** @var array<string,MerchantContract> */
    private readonly array $providers;

    public function __construct(
        string $directory = __DIR__.'/Providers',
        string $namespace = __NAMESPACE__.'\\Providers',
    ) {
        $classes = ProviderDiscovery::bySlug($directory, $namespace, MerchantContract::class);
        $this->providers = array_map(static fn (string $class): MerchantContract => app($class), $classes);
    }

    /** @return array<string,MerchantContract> */
    public function all(): array
    {
        return $this->providers;
    }

    public function find(string $slug): ?MerchantContract
    {
        return $this->providers[$slug] ?? null;
    }
}
