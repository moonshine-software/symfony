<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Translation;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Registers every `<lang dir>/<locale>` directory of the `moonshine.lang_paths` parameter as a resource of the
 * "moonshine" domain.
 *
 * The files go into the translator's `resource_files` option, in front of the files Symfony discovered. Translator::addResource()
 * is not used: its calls are applied after all discovered files, so the package directories would override the
 * application's `translations/moonshine.<locale>.php`. A resource file is named `<domain>.<locale>.<format>`; the file
 * `<lang dir>/moonshine.<locale>.laravel_lang` is virtual, LaravelLangLoader only uses its directory part.
 */
final class LangResourcesPass implements CompilerPassInterface
{
    public const string FORMAT = 'laravel_lang';

    private const string LOCALE_PATTERN = '/^[a-z0-9@_.\-]+$/i';

    private const int OPTIONS_ARGUMENT = 4;

    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition('translator.default') || ! $container->hasParameter('moonshine.lang_paths')) {
            return;
        }

        $translator = $container->getDefinition('translator.default');
        $options = $translator->getArgument(self::OPTIONS_ARGUMENT);

        $virtual = [];

        foreach ($container->getParameter('moonshine.lang_paths') as $directory) {
            foreach (scandir($directory) ?: [] as $locale) {
                if ($locale[0] !== '.' && preg_match(self::LOCALE_PATTERN, $locale) === 1 && is_dir($directory . '/' . $locale)) {
                    $virtual[$locale][] = $directory . '/moonshine.' . $locale . '.' . self::FORMAT;
                }
            }
        }

        foreach ($virtual as $locale => $files) {
            $existing = $options['resource_files'][$locale] ?? [];
            $options['resource_files'][$locale] = [...$container->getParameterBag()->escapeValue($files), ...$existing];
        }

        $translator->replaceArgument(self::OPTIONS_ARGUMENT, $options);
    }
}
