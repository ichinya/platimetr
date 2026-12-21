<?php

declare(strict_types=1);

namespace App\Domains;

use Illuminate\Support\Facades\File;
use LogicException;
use ReflectionClass;
use Throwable;

final class ProviderDiscovery
{
    /**
     * @template T of Cards\Contracts\CardContract|Merchants\MerchantContract
     *
     * @param  class-string<T>  $contract
     * @return array<string,class-string<T>>
     */
    public static function bySlug(string $directory, string $namespace, string $contract): array
    {
        $providers = [];
        $seen = [];
        foreach (File::allFiles($directory) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = $namespace.'\\'.str_replace(['/', '\\'], '\\', substr($file->getRelativePathname(), 0, -4));
            try {
                if (! class_exists($class) || ! is_subclass_of($class, $contract) || ! new ReflectionClass($class)->isInstantiable()) {
                    continue;
                }

                $slug = [$class, 'slug']();
                if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
                    throw new LogicException("Некорректный слаг провайдера {$class}.");
                }
                if (isset($seen[$slug])) {
                    unset($providers[$slug]);
                    throw new LogicException("Слаг провайдера {$slug} совпадает у {$seen[$slug]} и {$class}.");
                }

                $seen[$slug] = $class;
                $providers[$slug] = $class;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $providers;
    }
}
