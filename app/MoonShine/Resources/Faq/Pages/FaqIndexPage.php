<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\Faq\Pages;

use App\MoonShine\Resources\Faq\FaqResource;
use MoonShine\Laravel\Pages\Crud\IndexPage;

/** @extends IndexPage<FaqResource> */
final class FaqIndexPage extends IndexPage
{
    protected function fields(): iterable
    {
        return FaqResource::listingFields();
    }
}
