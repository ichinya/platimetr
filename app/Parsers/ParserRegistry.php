<?php

declare(strict_types=1);

namespace App\Parsers;

use App\Parsers\Contracts\Parser;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Throwable;

final class ParserRegistry
{
    /** @var array<string, Parser> */
    private array $parsers = [];

    /** @var list<string> */
    private array $errors = [];

    public function __construct()
    {
        $seen = [];
        foreach (File::allFiles(app_path('Parsers')) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = __NAMESPACE__.'\\'.str_replace(['/', '\\'], '\\', substr($file->getRelativePathname(), 0, -4));
            try {
                if (! is_subclass_of($class, Parser::class) || ! (new ReflectionClass($class))->isInstantiable()) {
                    continue;
                }

                $parser = app($class);
                $key = $parser->key();
                if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/D', $key) || $parser->productSlug() === ''
                    || ! filter_var($parser->sourceUrl(), FILTER_VALIDATE_URL) || parse_url($parser->sourceUrl(), PHP_URL_SCHEME) !== 'https') {
                    $this->errors[] = "Проверьте ключ, сервис и URL парсера {$class}.";

                    continue;
                }

                if (isset($seen[$key])) {
                    unset($this->parsers[$key]);
                    $this->errors[] = "Повтор ключа {$key}. Проверка отключена до устранения конфликта.";

                    continue;
                }

                $seen[$key] = true;
                $this->parsers[$key] = $parser;
            } catch (Throwable $exception) {
                report($exception);
                $this->errors[] = "Не удалось загрузить {$class}. Подробности в журнале приложения.";
            }
        }

        ksort($this->parsers);
    }

    /** @return array<string, Parser> */
    public function all(): array
    {
        return $this->parsers;
    }

    /** @return array<string, array<string, Parser>> */
    public function byService(): array
    {
        $groups = [];
        foreach ($this->parsers as $key => $parser) {
            $groups[$parser->productSlug()][$key] = $parser;
        }

        return $groups;
    }

    public function find(string $key): ?Parser
    {
        return $this->parsers[$key] ?? null;
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
