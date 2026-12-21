<?php

declare(strict_types=1);

use Laratesto\Config\LaravelConfig;
use Laratesto\LaravelPlugin;
use Testo\Application\Config\ApplicationConfig;
use Testo\Application\Config\SuiteConfig;

foreach ([
    'APP_ENV' => 'testing',
    'APP_MAINTENANCE_DRIVER' => 'file',
    'BCRYPT_ROUNDS' => '4',
    'BROADCAST_CONNECTION' => 'null',
    'CACHE_STORE' => 'array',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '13307',
    'DB_DATABASE' => 'platimetr_testing',
    'DB_USERNAME' => 'platimetr_test',
    'DB_SOCKET' => '',
    'DB_URL' => '',
    'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'PULSE_ENABLED' => 'false',
    'TELESCOPE_ENABLED' => 'false',
    'NIGHTWATCH_ENABLED' => 'false',
] as $key => $value) {
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

return new ApplicationConfig(
    src: ['app'],
    suites: [
        new SuiteConfig(name: 'Unit', location: ['tests/Unit']),
        new SuiteConfig(
            name: 'Feature',
            location: ['tests/Feature'],
            plugins: [new LaravelPlugin(new LaravelConfig(basePath: __DIR__))],
        ),
    ],
);
