<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Domains\Services\ServiceCatalog;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use Closure;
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

    /**
     * @param  Closure(string):void  $onError
     * @param  (Closure(string):void)|null  $onInfo
     */
    public function run(Closure $onError, ?Closure $onInfo = null, RefreshScope $scope = RefreshScope::Full): bool
    {
        $failed = false;
        foreach ($this->registry->errors() as $error) {
            $onError($error);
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
            if ($scope === RefreshScope::Local && ! $parser instanceof LocalParser) {
                continue;
            }
            if ($parser instanceof CatalogParser) {
                $services[] = $parser;

                continue;
            }
            if ($parser instanceof MerchantParser) {
                $merchants[] = $parser;

                continue;
            }

            $cards[] = $parser;
        }

        $onInfo?->__invoke('Сервисы');
        $initialized = $this->synchronize($this->services->initialize(...), 'подготовить каталог сервисов', $onError);
        $failed = ! $initialized || ! $this->batch->checkAll($services, $onError, $onInfo) || $failed;

        $onInfo?->__invoke('Посредники');
        $failed = ! $this->batch->checkAll($merchants, $onError, $onInfo) || $failed;
        $failed = ! $this->synchronize(
            function () use ($shopsWithParser): void {
                $this->merchants->sync(except: $shopsWithParser);
            },
            'сохранить встроенные предложения посредников', $onError,
        ) || $failed;

        if ($scope === RefreshScope::Full) {
            $onInfo?->__invoke('Карты и курсы');
            $failed = ! $this->batch->checkAll($cards, $onError, $onInfo) || $failed;
            $failed = ! $this->synchronize($this->cards->sync(...), 'сохранить карты и курсы', $onError) || $failed;
        }

        return ! $failed;
    }

    /**
     * @param  Closure():void  $step
     * @param  Closure(string):void  $onError
     */
    private function synchronize(Closure $step, string $action, Closure $onError): bool
    {
        try {
            $step();

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $onError("Не удалось {$action}. Подробности в журнале приложения.");

            return false;
        }
    }
}
