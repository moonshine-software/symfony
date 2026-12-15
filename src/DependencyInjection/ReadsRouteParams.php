<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

/**
 * Expects `private RequestStack $requestStack` in the using class
 */
trait ReadsRouteParams
{
    /** Read from the Symfony request: the PSR copy is cached per request and knows nothing about routing */
    private function routeParam(string $name): ?string
    {
        $value = $this->requestStack->getCurrentRequest()?->attributes->get('_route_params', [])[$name] ?? null;

        return \is_int($value) || (\is_string($value) && $value !== '') ? (string) $value : null;
    }
}
