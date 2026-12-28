<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Source\Pages;

use App\MoonShine\Resources\Source\SourceResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;

/** @extends IndexPage<SourceResource> */
final class SourceIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return SourceResource::listingFields();
    }
}
