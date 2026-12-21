<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Parsers\CatalogRefresh;
use App\Parsers\RefreshScope;
use Illuminate\Database\Seeder;
use UnexpectedValueException;

class CatalogSeeder extends Seeder
{
    public function run(CatalogRefresh $refresh): void
    {
        $errors = [];
        $refresh->run(static function (string $message) use (&$errors): void {
            $errors[] = $message;
        }, scope: RefreshScope::Local);

        if ($errors !== []) {
            throw new UnexpectedValueException(implode(PHP_EOL, $errors));
        }
    }
}
