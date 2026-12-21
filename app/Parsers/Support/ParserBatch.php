<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Parsers\Contracts\Parser;
use App\Parsers\ParserRunner;
use Throwable;

final class ParserBatch
{
    public function __construct(private readonly ParserRunner $runner) {}

    /**
     * @param  list<Parser>  $parsers
     * @param  callable(string,bool):void  $output
     */
    public function checkAll(array $parsers, callable $output): bool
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
