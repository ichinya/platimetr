<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Services\Data\PlanData;
use App\Models\Source;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use UnexpectedValueException;

final class PlanSource
{
    private Source $primary;

    private ?Source $reference = null;

    public function __construct(private readonly CatalogParser $parser)
    {
        $info = $parser->catalogSource();
        $source = Source::query()->where('url', $info['url'])->first()
            ?? Source::firstOrCreate(['name' => $info['name']], ['url' => $info['url']]);
        if ($source->url !== $info['url']) {
            throw new UnexpectedValueException('Проверьте ссылку источника «'.$info['name'].'».');
        }
        $this->primary = $source;
    }

    public function resolve(PlanData $plan): Source
    {
        if ($plan->fromReference && $this->parser instanceof HasPricingReference) {
            return $this->reference ??= Source::firstOrCreate(['url' => $this->parser->referenceUrl()], ['name' => $this->parser->catalogSource()['name'].' · дополнительный источник']);
        }

        return $this->primary;
    }
}
