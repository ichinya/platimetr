<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class SourceDownloader
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @param array{headers: array<string, string>, body: array<string, string>}|null $jsonRequest */
    public function download(string $url, string $accept = 'application/json', ?array $jsonRequest = null): string
    {
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new UnexpectedValueException('Для загрузки источника нужен адрес HTTPS.');
        }

        try {
            $request = Http::accept($accept)
                ->connectTimeout(5)
                ->timeout(15)
                ->withoutRedirecting();
            $response = $jsonRequest === null
                ? $request->get($url)
                : $request->withHeaders($jsonRequest['headers'])->post($url, $jsonRequest['body']);
        } catch (ConnectionException $exception) {
            throw new UnexpectedValueException('Не удалось подключиться к источнику или истекло время ожидания.', previous: $exception);
        }

        if (! $response->ok()) {
            throw new UnexpectedValueException("Источник вернул HTTP {$response->status()}.");
        }

        if ($accept === 'application/json' && str_starts_with(strtolower($response->header('Content-Type') ?? ''), 'text/html')) {
            throw new UnexpectedValueException('Вместо JSON источник вернул HTML.');
        }

        $body = stream_get_contents($response->resource(), self::MAX_BYTES + 1);
        if ($body === false || $body === '') {
            throw new UnexpectedValueException('Источник вернул пустой ответ.');
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new UnexpectedValueException('Ответ источника превышает 2 МБ.');
        }

        return $body;
    }
}
