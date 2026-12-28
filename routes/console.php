<?php

use App\Parsers\CatalogRefresh;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use App\Parsers\RefreshScope;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('parsers:check {key} {snapshot?} {reference? : Файл для сверки цен}', function (ParserRegistry $registry, ParserRunner $runner): int {
    $key = $this->argument('key');
    $parser = is_string($key) ? $registry->find($key) : null;
    if ($parser === null) {
        $this->error('Парсер не найден. Доступные ключи: '.implode(', ', array_keys($registry->all())));

        return 1;
    }

    $files = ['snapshot' => null, 'reference' => null];
    foreach (array_keys($files) as $argument) {
        $file = $this->argument($argument);
        if (! is_string($file)) {
            continue;
        }

        $path = realpath($file);
        $contents = $path !== false && is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            $this->error('Укажите доступный локальный файл с данными.');

            return 1;
        }
        $files[$argument] = $contents;
    }

    if ($files['snapshot'] !== null && ($parser instanceof HasPricingReference) !== ($files['reference'] !== null)) {
        $this->error($parser instanceof HasPricingReference ? 'Укажите второй файл для сверки цен.' : 'Для проверки достаточно одного файла.');

        return 1;
    }

    $result = $runner->check($parser, 'cli', $files['snapshot'], $files['reference']);
    if ($result['error'] !== null) {
        $this->error($result['error']);

        return 1;
    }

    $this->line(json_encode([
        'source' => $result['source_url'] ?? 'local',
        'reference' => $result['reference_url'],
        'fallback_reason' => $result['fallback_reason'],
        'snapshot_on' => $result['snapshot_on'] ?? null,
        'variants' => $result['records'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    return 0;
})->purpose('Загрузить данные парсера с сайта или проверить локальный снимок');

Artisan::command('parsers:sync {key?}', function (ParserRegistry $registry, ParserRunner $runner): int {
    $key = $this->argument('key');
    $parsers = ! is_string($key) ? $registry->all() : [$key => $registry->find($key)];
    $failed = false;
    foreach ($parsers as $key => $parser) {
        if (! $parser instanceof CatalogParser) {
            if ($this->argument('key') !== null) {
                $this->error('Парсер каталога не найден.');

                return 1;
            }

            continue;
        }

        $result = $runner->sync($parser);
        $this->line($key.' — '.$result['message']);
        $failed = $failed || $result['error'];
    }

    return $failed ? 1 : 0;
})->purpose('Синхронизировать каталог с последней успешной проверкой без повторной загрузки');

Artisan::command('parsers:refresh {--manual : Только встроенные данные парсеров без доступа к сети}', function (CatalogRefresh $refresh): int {
    $ok = $refresh->run(
        onError: $this->error(...),
        onInfo: $this->line(...),
        scope: $this->option('manual') ? RefreshScope::Local : RefreshScope::Full,
    );

    return $ok ? 0 : 1;
})->purpose('Загрузить сервисы, предложения посредников, карты и курсы');

Schedule::command('parsers:refresh')->timezone('Asia/Yekaterinburg')->dailyAt('08:00')->withoutOverlapping(30)
    ->onFailure(static function (): void {
        Log::error('Плановое обновление каталога завершилось с ошибками. Проверьте историю парсеров.');
    });
