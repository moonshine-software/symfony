<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use MoonShine\Contracts\Core\DependencyInjection\StorageContract;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Core\Core;
use MoonShine\Core\Storage\FileStorage;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Contracts\Service\ResetInterface;

final class MoonShine extends Core implements ResetInterface
{
    public function runningUnitTests(): bool
    {
        return $this->environment() === 'test';
    }

    /** A request in the stack means a web context even under the CLI SAPI (functional tests, sub-requests) */
    public function runningInConsole(): bool
    {
        if (! $this->container instanceof ContainerInterface) {
            return false;
        }

        return \in_array(\PHP_SAPI, ['cli', 'phpdbg'], true)
            && $this->container->get('request_stack')->getCurrentRequest() === null;
    }

    public function isLocal(): bool
    {
        return \in_array($this->environment(), ['dev', 'local'], true);
    }

    public function isProduction(): bool
    {
        return $this->container instanceof ContainerInterface && ! $this->container->getParameter('kernel.debug');
    }

    private function environment(): ?string
    {
        return $this->container instanceof ContainerInterface
            ? $this->container->getParameter('kernel.environment')
            : null;
    }

    public function getContainer(?string $id = null, mixed $default = null, ...$parameters): mixed
    {
        if($id === null) {
            return $this->container;
        }

        return $this->container->get($id);
    }

    public function getStorage(...$parameters): StorageContract
    {
        return new FileStorage();
    }

    public function autoload(?string $namespace = null): static
    {
        $namespace ??= $this->getConfig()->getNamespace();

        $pages = $this->getOptimizer()->getType(PageContract::class, $namespace);
        $resources = $this->getOptimizer()->getType(ResourceContract::class, $namespace);

        return $this
            ->pages($pages)
            ->resources($resources);
    }

    public function reset(): void
    {
        $this->flushState();
    }
}
