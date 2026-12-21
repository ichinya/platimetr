<?php

declare(strict_types=1);

namespace App\Domains\Cards;

use App\Domains\Cards\Contracts\CardContract;
use App\Domains\ProviderDiscovery;

final class CardRegistry
{
    /** @var array<string,class-string<CardContract>> */
    private readonly array $providers;

    public function __construct(
        string $directory = __DIR__.'/Providers',
        string $namespace = __NAMESPACE__.'\\Providers',
    ) {
        $this->providers = ProviderDiscovery::bySlug($directory, $namespace, CardContract::class);
    }

    /** @return array<string,class-string<CardContract>> */
    public function all(): array
    {
        return $this->providers;
    }
}
