<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Validation;

use Illuminate\Contracts\Translation\Translator as TranslatorContract;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Feeds the Laravel validator messages from the "moonshine" domain of the Symfony translator.
 * Placeholders (:attribute etc.) are replaced by the validator itself.
 */
final class TranslatorBridge implements TranslatorContract
{
    private ?string $locale = null;

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    /** @param array<string, mixed> $replace */
    public function get($key, array $replace = [], $locale = null): mixed
    {
        $line = $this->translator->trans((string) $key, [], 'moonshine', $locale ?? $this->locale);

        // the bundled English catalogue is the last resort for keys a language package lacks
        return $line === $key ? $this->translator->trans((string) $key, [], 'moonshine', 'en') : $line;
    }

    /**
     * @param \Countable|int|float|array<array-key, mixed> $number
     * @param array<string, mixed> $replace
     */
    public function choice($key, $number, array $replace = [], $locale = null): string
    {
        $line = $this->get($key, $replace, $locale);

        return \is_string($line) ? $line : (string) $key;
    }

    public function getLocale(): string
    {
        return $this->locale ?? ($this->translator instanceof LocaleAwareInterface ? $this->translator->getLocale() : 'en');
    }

    public function setLocale($locale): void
    {
        $this->locale = (string) $locale;
    }
}
