<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Parsers\Contracts\Parser;
use App\Parsers\ParserRunner;
use App\Parsers\SyncMode;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ParserBatch
{
    public function __construct(private readonly ParserRunner $runner) {}

    /**
     * @param  list<Parser>  $parsers
     * @param  Closure(string):void  $onError
     * @param  (Closure(string):void)|null  $onInfo
     */
    public function checkAll(array $parsers, Closure $onError, ?Closure $onInfo): bool
    {
        $success = true;
        foreach ($parsers as $parser) {
            try {
                $result = $this->runner->check($parser, 'schedule', mode: SyncMode::Batched);
                $error = $result['error'] !== null || ($result['sync']['error'] ?? false);
                $message = $result['error'] ?? $result['status'].' '.($result['sync']['message'] ?? count($result['records']));
                $line = $parser->key().' — '.$message;
                if ($result['fallback_reason'] !== null) {
                    $line .= ' · '.$result['fallback_reason'];
                    if (isset($result['snapshot_on'])) {
                        $line .= ' Снимок от '.$result['snapshot_on'];
                    }
                    Log::warning($line);
                }
                if ($error) {
                    Log::error($line);
                    $onError($line);
                    $success = false;

                    continue;
                }

                $onInfo?->__invoke($line);
            } catch (Throwable $exception) {
                report($exception);
                $onError($parser->key().' — ошибка сохранения. Подробности в журнале приложения.');
                $success = false;
            }
        }

        return $success;
    }
}
