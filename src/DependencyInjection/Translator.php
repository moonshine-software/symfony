<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use Countable;
use Illuminate\Support\Arr;
use MoonShine\Contracts\Core\DependencyInjection\TranslatorContract;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use UnexpectedValueException;

final class Translator implements TranslatorContract
{
    private const string DOMAIN = 'moonshine';

    private const string NAMESPACE = 'moonshine::';

    public function __construct(private TranslatorInterface $translator)
    {

    }

    public function get(string $key, array $replace = [], ?string $locale = null): mixed
    {
        return $this->replace($this->line($key, [], $locale), $replace);
    }

    // shortcut: Laravel interval syntax ([2,*]) is not translated, use "a|b" forms
    public function choice(
        string $key,
        Countable|float|int|array $number,
        array $replace = [],
        ?string $locale = null
    ): string {
        $count = \is_array($number) || $number instanceof Countable ? \count($number) : $number;

        return $this->replace($this->line($key, ['%count%' => $count], $locale), ['count' => $count] + $replace);
    }

    public function getString(string $key, array $replace = [], ?string $locale = null): string
    {
        $translation = $this->get($key, $replace, $locale);

        if (! \is_string($translation)) {
            throw new UnexpectedValueException("Translation [$key] must be a string.");
        }

        return $translation;
    }

    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * The "ui." messages of the moonshine domain as a nested array, the shape the front end reads
     * (`translates.select.max_item`).
     */
    public function all(?string $locale = null): array
    {
        if (! $this->translator instanceof TranslatorBagInterface) {
            return [];
        }

        $catalogues = [];

        for ($catalogue = $this->translator->getCatalogue($locale ?? $this->translator->getLocale()); $catalogue !== null; $catalogue = $catalogue->getFallbackCatalogue()) {
            $catalogues[] = $catalogue;
        }

        // the bundled English catalogue is the last resort for keys a language package lacks
        if (! \in_array('en', array_map(static fn ($catalogue): string => $catalogue->getLocale(), $catalogues), true)) {
            $catalogues[] = $this->translator->getCatalogue('en');
        }

        $messages = [];

        // far to near: a nearer locale overrides its fallbacks
        foreach (array_reverse($catalogues) as $catalogue) {
            $messages = array_replace($messages, $catalogue->all(self::DOMAIN));
        }

        $ui = [];

        foreach ($messages as $key => $message) {
            if (str_starts_with((string) $key, 'ui.')) {
                $ui[substr((string) $key, 3)] = $message;
            }
        }

        return Arr::undot($ui);
    }

    /** A missing translation yields the original key, namespace included */
    private function line(string $key, array $parameters, ?string $locale): string
    {
        $id = str_starts_with($key, self::NAMESPACE) ? substr($key, \strlen(self::NAMESPACE)) : $key;
        $line = $this->translator->trans($id, $parameters, self::DOMAIN, $locale);

        // the bundled English catalogue is the last resort for keys a language package lacks
        if ($line === $id) {
            $line = $this->translator->trans($id, $parameters, self::DOMAIN, 'en');
        }

        return $line === $id ? $key : $line;
    }

    /** MoonShine placeholders are Laravel style (:name, :Name, :NAME) while Symfony replaces %name% */
    private function replace(string $line, array $replace): string
    {
        if ($replace === []) {
            return $line;
        }

        $pairs = [];

        foreach ($replace as $name => $value) {
            $value = (string) $value;
            $name = (string) $name;
            $pairs[':' . $name] = $value;
            $pairs[':' . mb_strtoupper($name)] = mb_strtoupper($value);
            $pairs[':' . ucfirst($name)] = ucfirst($value);
        }

        return strtr($line, $pairs);
    }
}
