<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Domains\Services\ServiceCatalog;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Contracts\Parser;
use Throwable;

final class CatalogRefresh
{
    public function __construct(
        private readonly ParserRegistry $registry,
        private readonly ParserRunner $runner,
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

        $services = $merchants = $cards = [];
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
        $failed = ! $this->checkAll($services, $output) || $failed;

        $output('Посредники', false);
        $failed = ! $this->checkAll($merchants, $output) || $failed;
        try {
            $this->merchants->sync(except: $shopsWithParser);
        } catch (Throwable $exception) {
            report($exception);
            $output('Не удалось сохранить встроенные предложения посредников. Подробности в журнале приложения.', true);
            $failed = true;
        }

        if (! $manualOnly) {
            $output('Карты и курсы', false);
            $failed = ! $this->checkAll($cards, $output) || $failed;
            $this->cards->sync();
        }

        return ! $failed;
    }

    /**
     * @param  list<Parser>  $parsers
     * @param  callable(string,bool):void  $output
     */
    private function checkAll(array $parsers, callable $output): bool
    {
        $success = true;
        foreach ($parsers as $parser) {
            try {
                $result = $this->runner->check($parser, 'schedule', batch: true);
                $error = $result['error'] !== null || ($result['sync']['error'] ?? false);
                $message = $result['error'] ?? $result['status'].' '.($result['sync']['message'] ?? count($result['records']));
                $output($parser->key().' — '.$message, $error);
                $success = $success && ! $error;
            } catch (Throwable $exception) {
                report($exception);
                $output($parser->key().' — ошибка сохранения. Подробности в журнале приложения.', true);
                $success = false;
            }
        }

        return $success;
    }
}
