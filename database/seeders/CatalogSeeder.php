<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Parsers\CatalogRefresh;
use Illuminate\Database\Seeder;
use UnexpectedValueException;

class CatalogSeeder extends Seeder
{
    public function run(CatalogRefresh $refresh): void
    {
        $errors = [];
        $refresh->run(static function (string $message, bool $error) use (&$errors): void {
            if ($error) {
                $errors[] = $message;
            }
        }, manualOnly: true);

        if ($errors !== []) {
            throw new UnexpectedValueException(implode(PHP_EOL, $errors));
        }
    }
}
