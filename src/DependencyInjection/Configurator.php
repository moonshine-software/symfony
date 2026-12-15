<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use MoonShine\ColorManager\Palettes\NeutralPalette;
use MoonShine\Contracts\Core\PageContract;
use Illuminate\Support\Arr;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\DisplayEscapingConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\FileExtensionsConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\ValueEscapingConfiguratorContract;
use MoonShine\Contracts\UI\FormBuilderContract;
use MoonShine\Symfony\Layout\AppLayout;
use MoonShine\Symfony\Security\Auth;
use Symfony\Component\DependencyInjection\Container as SymfonyContainer;
use Symfony\Component\HttpFoundation\RequestStack;

final class Configurator implements ConfiguratorContract, DisplayEscapingConfiguratorContract, FileExtensionsConfiguratorContract, ValueEscapingConfiguratorContract
{
    public function __construct(
        private SymfonyContainer $container,
        private array $items,
        private string $cacheDir,
        private RequestStack $requestStack,
    ) {}

    public function getNamespace(string $path = '', ?string $base = null): string
    {
        $base ??= $this->get('namespace');

        $path = str_replace('/', '\\', $path);

        return $base . '\\' . trim($path, '\\');
    }

    public function getTitle(): string
    {
        return $this->get('title');
    }

    public function getLogo(bool $small = false): ?string
    {
        return $small
            ? ($this->get('logo_small') ?? $this->get('logo'))
            : $this->get('logo');
    }

    public function isUseProfile(): bool
    {
        return $this->isAuthEnabled() && $this->get('use_profile', true);
    }

    public function isAuthEnabled(): bool
    {
        return $this->get('auth.enabled', true) && $this->container->get(Auth::class)->isEnabled();
    }

    public function isUseNotifications(): bool
    {
        return (bool) $this->get('use_notifications', true);
    }

    public function getLayout(): string
    {
        return $this->get('layout', AppLayout::class);
    }

    public function getForm(string $name, string $default, ...$parameters): FormBuilderContract
    {
        $class = $this->get("forms.$name") ?? $default;

        return \call_user_func(
            new $class(...$parameters)
        );
    }

    public function getPage(string $name, string $default, ...$parameters): PageContract
    {
        $class = $this->get("pages.$name") ?? $default;

        return $this->container->get($class);
    }

    /** A list of codes becomes code => code, a map keeps its labels */
    public function getLocales(): array
    {
        $locales = [];

        foreach ($this->get('locales', []) as $key => $value) {
            $locales[\is_int($key) ? $value : $key] = $value;
        }

        return $locales;
    }

    public function getDisk(): string
    {
        return (string) $this->get('disk', 'public');
    }

    public function getDiskOptions(): array
    {
        return (array) $this->get('disk_options', []);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->items, $key);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        // Compiled Blade views live inside the kernel cache dir, so cache:clear drops them
        if ($key === 'view.compiled') {
            return $this->cacheDir . '/views';
        }

        return value(
            Arr::get($this->items, $key, $default)
        );
    }

    public function set(string $key, mixed $value): self
    {
        $this->items[$key] = $value;

        return $this;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->has($offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->get($offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->set($offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->set($offset, null);
    }

    public function getPages(): array
    {
        return array_values(array_filter((array) $this->get('pages', [])));
    }

    public function getPalette(): string
    {
        return (string) $this->get('palette', NeutralPalette::class);
    }

    /** The request locale is set by LocaleSubscriber; the configured locale applies outside a request */
    public function getLocale(): string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale() ?? (string) $this->get('locale');
    }

    public function getLocaleKey(): string
    {
        return (string) $this->get('locale_key', '_lang');
    }

    public function isEscapeLabel(): bool
    {
        return $this->escapeFlag('label');
    }

    public function isEscapeHint(): bool
    {
        return $this->escapeFlag('hint');
    }

    public function isEscapePrefix(): bool
    {
        return $this->escapeFlag('prefix');
    }

    public function isEscapeSuffix(): bool
    {
        return $this->escapeFlag('suffix');
    }

    public function isEscapeBeforeRender(): bool
    {
        return $this->escapeFlag('before_render');
    }

    public function isEscapeAfterRender(): bool
    {
        return $this->escapeFlag('after_render');
    }

    public function isEscapeValue(): bool
    {
        return $this->escapeFlag('value');
    }

    public function isEscapeValueOnApply(): bool
    {
        return $this->escapeFlag('value_on_apply');
    }

    public function getAllowedExtensions(): array
    {
        return array_values((array) $this->get('allowed_extensions', []));
    }

    private function escapeFlag(string $name): bool
    {
        return (bool) $this->get('escapes.' . $name, true);
    }
}
