<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use MoonShine\Contracts\Core\CrudResourceContract;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\EndpointsContract;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Core\AbstractRouter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class Router extends AbstractRouter
{
    use ReadsRouteParams;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RequestStack $requestStack,
        private readonly ConfiguratorContract $config,
    ) {}

    public function to(string $name = '', array $params = []): string
    {
        return $this->urlGenerator->generate(
            $this->getName($name),
            $this->getParams($params),
        );
    }

    public function getEndpoints(): EndpointsContract
    {
        return new Endpoints($this, $this->config, $this->urlGenerator);
    }

    public function extractPageUri(?PageContract $page = null): ?string
    {
        return $page?->getUriKey() ?? $this->routeParam('pageUri');
    }

    public function extractResourceUri(?ResourceContract $resource = null): ?string
    {
        return $resource?->getUriKey() ?? $this->routeParam('resourceUri');
    }

    public function extractResourceItem(
        int|string|null $key = null,
        ?CrudResourceContract $resource = null,
    ): string|int|null {
        return $key
            ?? $resource?->getCastedData()?->getKey()
            ?? $this->getParam('resourceItem')
            ?? $this->routeParam('resourceItem');
    }
}
