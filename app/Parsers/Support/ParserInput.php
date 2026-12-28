<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;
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
     * @return SnapshotData<array<string,array<string,mixed>|PlanData>>
     */
    public function read(Parser $parser, string $origin, ?string $snapshot, ?string $reference, array &$source): SnapshotData
    {
        if ($source['source_url'] !== null) {
            $snapshot = $this->download($parser, $source);
            if ($snapshot instanceof ParserResultData) {
                return $snapshot;
            }
        }

        $result = $this->parse($parser, $snapshot, $origin, $source['fallback_reason'] !== null);
        if ($parser instanceof HasPricingReference) {
            if ($source['source_url'] !== null) {
                $source['reference_url'] = $parser->referenceUrl();
                try {
                    $reference = $this->downloader->download($parser->referenceUrl(), $parser::REFERENCE_ACCEPT);
                } catch (UnexpectedValueException $exception) {
                    if (PricingSnapshot::supports($parser)) {
                        $source['fallback_reason'] = 'Недоступен источник для сверки. '.$exception->getMessage();

                        return PricingSnapshot::load($parser);
                    }
                    throw new UnexpectedValueException('Не удалось сверить тарифы. '.$exception->getMessage(), previous: $exception);
                }
            }
            if ($reference === null) {
                throw new UnexpectedValueException('Для локальной проверки нужен второй файл для сверки с источником.');
            }
            $result = $parser->applyReference($result, $reference);
        }
        if ($source['source_url'] !== null && $parser instanceof HasSourceComparison) {
            $result = $parser->compareSources($result, $this->downloader);
        }

        return $result;
    }

    /**
     * @param  array{source_url:?string,reference_url:?string,fallback_reason:?string}  $source
     * @return string|ParserResultData<array<string,PlanData>>
     */
    private function download(Parser $parser, array &$source): string|ParserResultData
    {
        try {
            return $this->downloader->download(
                $parser->sourceUrl(),
                $parser::ACCEPT,
                $parser instanceof HasJsonRequest ? $parser->jsonRequest() : null,
            );
        } catch (UnexpectedValueException $exception) {
            if (PricingSnapshot::supports($parser)) {
                $source['fallback_reason'] = $exception->getMessage();
                $source['reference_url'] = $parser instanceof HasPricingReference ? $parser->referenceUrl() : null;

                return PricingSnapshot::load($parser);
            }
            if (! $parser instanceof HasHtmlFallback) {
                throw $exception;
            }

            $source['source_url'] = $parser->fallbackUrl();
            $source['fallback_reason'] = $exception->getMessage();

            return $this->downloader->download($parser->fallbackUrl(), 'text/html');
        }
    }

    /** @return SnapshotData<array<string,array<string,mixed>|PlanData>> */
    private function parse(Parser $parser, ?string $snapshot, string $origin, bool $fallback): SnapshotData
    {
        return match (true) {
            $parser instanceof LocalParser => $parser->parseLocal($snapshot, $origin),
            $snapshot === null => throw new UnexpectedValueException('Не получен ответ источника.'),
            $parser instanceof HasHtmlFallback && $fallback => $parser->parseFallback($snapshot),
            default => $parser->parse($snapshot),
        };
    }
}
