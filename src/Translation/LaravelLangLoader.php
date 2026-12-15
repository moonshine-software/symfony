<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Translation;

use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Translation\Loader\LoaderInterface;
use Symfony\Component\Translation\MessageCatalogue;

/**
 * Reads a Laravel language directory (`<dir>/<locale>/<group>.php`) into one catalogue.
 *
 * The resource is any path inside the language directory (its directory part is used); the locale comes from the
 * translator. A message `ui.php['login']['title']` gets the id `ui.login.title`, the same id scheme the
 * catalogues of the bridge use. Placeholders stay Laravel style (:name).
 */
final class LaravelLangLoader implements LoaderInterface
{
    public function load(mixed $resource, string $locale, string $domain = 'messages'): MessageCatalogue
    {
        $catalogue = new MessageCatalogue($locale);
        $directory = \dirname((string) $resource) . '/' . $locale;

        if (! is_dir($directory)) {
            return $catalogue;
        }

        $catalogue->addResource(new DirectoryResource($directory));

        $files = glob($directory . '/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            if (! is_file($file)) {
                continue;
            }

            $catalogue->addResource(new FileResource($file));
            $messages = self::read($file);

            if (\is_array($messages)) {
                $catalogue->add(self::flatten($messages, basename($file, '.php')), $domain);
            }
        }

        return $catalogue;
    }

    /** The include runs in its own scope: a language file cannot see or change the loader's variables */
    private static function read(string $file): mixed
    {
        return (static fn (): mixed => include $file)();
    }

    /**
     * @param array<array-key, mixed> $messages
     *
     * @return array<string, string>
     */
    private static function flatten(array $messages, string $prefix): array
    {
        $flat = [];

        foreach ($messages as $key => $value) {
            $id = $prefix . '.' . $key;

            if (\is_array($value)) {
                $flat += self::flatten($value, $id);
            } elseif (\is_scalar($value)) {
                $flat[$id] = (string) $value;
            }
        }

        return $flat;
    }
}
