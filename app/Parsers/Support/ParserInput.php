<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\PlanData;
use App\Parsers\Contracts\HasHtmlFallback;
use App\Parsers\Contracts\HasJsonRequest;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\Parser;
use UnexpectedValueException;

final class ParserInput
{
    public function __construct(private readonly SourceDownloader $downloader) {}

    /**
     * @param  array{source_url:?string,reference_url:?string,fallback_reason:?string}  $source
     * @return array<string,array<string,mixed>>|array<string,PlanData>
     */
    public function read(Parser $parser, string $origin, ?string $snapshot, ?string $reference, array &$source): array
    {
        if ($source['source_url'] !== null) {
            try {
                $snapshot = $this->downloader->download(
                    $parser->sourceUrl(),
                    $parser::ACCEPT,
                    $parser instanceof HasJsonRequest ? $parser->jsonRequest() : null,
                );
            } catch (UnexpectedValueException $exception) {
                if (! $parser instanceof HasHtmlFallback) {
                    throw $exception;
                }

                $source['source_url'] = $parser->fallbackUrl();
                $source['fallback_reason'] = $exception->getMessage();
                $snapshot = $this->downloader->download($parser->fallbackUrl(), 'text/html');
            }
        }

        $records = match (true) {
            $parser instanceof LocalParser => $parser->parseLocal($snapshot, $origin),
            $snapshot === null => throw new UnexpectedValueException('Не получен ответ источника.'),
            $parser instanceof HasHtmlFallback && $source['fallback_reason'] !== null => $parser->parseFallback($snapshot),
            default => $parser->parse($snapshot),
        };
        if ($parser instanceof HasPricingReference) {
            if ($source['source_url'] !== null) {
                $source['reference_url'] = $parser->referenceUrl();
                try {
                    $reference = $this->downloader->download($parser->referenceUrl(), $parser::REFERENCE_ACCEPT);
                } catch (UnexpectedValueException $exception) {
                    throw new UnexpectedValueException('Не удалось сверить тарифы. '.$exception->getMessage(), previous: $exception);
                }
            }
            if ($reference === null) {
                throw new UnexpectedValueException('Для локальной проверки нужен второй файл для сверки с источником.');
            }
            $records = $parser->applyReference($records, $reference);
        }
        if ($source['source_url'] !== null && $parser instanceof HasSourceComparison) {
            if (! array_all($records, static fn (array|PlanData $record): bool => is_array($record))) {
                throw new UnexpectedValueException('Сравнение источников требует исходных записей.');
            }
            $records = $parser->compareSources($records, $this->downloader);
        }

        return $records;
    }
}
