<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Domains\Services\ServiceCatalog;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use Throwable;

final class CatalogRefresh
{
    public function __construct(
        private readonly ParserRegistry $registry,
        private readonly Support\ParserBatch $batch,
        private readonly ServiceCatalog $services,
        private readonly MerchantSynchronizer $merchants,
        private readonly CardSynchronizer $cards,
    ) {}

    /** @param callable(string,bool):void $output */
    public function run(callable $output, bool $manualOnly = false): bool
    {
        $failed = false;
        foreach ($this->registry->errors() as $error) {
            $output($error, true);
            $failed = true;
        }

        $services = [];
        $merchants = [];
        $cards = [];
        $shopsWithParser = [];
        foreach ($this->registry->all() as $parser) {
            if ($parser instanceof MerchantParser) {
                $shopsWithParser[] = $parser->productSlug();
            }
            if ($manualOnly && ! $parser instanceof LocalParser) {
                continue;
            }
            if ($parser instanceof CatalogParser) {
                $services[] = $parser;
            } elseif ($parser instanceof MerchantParser) {
                $merchants[] = $parser;
            } else {
                $cards[] = $parser;
            }
        }

        $output('Сервисы', false);
        $this->services->initialize();
        $failed = ! $this->batch->checkAll($services, $output) || $failed;

        $output('Посредники', false);
        $failed = ! $this->batch->checkAll($merchants, $output) || $failed;
        try {
            $this->merchants->sync(except: $shopsWithParser);
        } catch (Throwable $exception) {
            report($exception);
            $output('Не удалось сохранить встроенные предложения посредников. Подробности в журнале приложения.', true);
            $failed = true;
        }

        if (! $manualOnly) {
            $output('Карты и курсы', false);
            $failed = ! $this->batch->checkAll($cards, $output) || $failed;
            $this->cards->sync();
        }

        return ! $failed;
    }
}
