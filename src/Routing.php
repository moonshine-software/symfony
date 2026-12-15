<?php

declare(strict_types=1);

namespace MoonShine\Symfony;

use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\RouteCollection;

final class Routing extends Loader
{
    public function __construct(
        private string $prefix = 'admin',
        private ?string $domain = null,
        private bool $enabled = true,
    ) {
        parent::__construct();
    }

    public function load($resource, ?string $type = null): RouteCollection
    {
        if (! $this->enabled) {
            return new RouteCollection();
        }

        $routes = $this->import(__DIR__ . '/Controller/', 'attribute');
        $routes->addPrefix(trim($this->prefix, '/'));

        // addPrefix() turns the root path '/' into '/prefix/'
        foreach ($routes as $route) {
            $path = $route->getPath();

            if ($path !== '/' && str_ends_with($path, '/')) {
                $route->setPath(rtrim($path, '/'));
            }
        }

        if ($this->domain !== null && $this->domain !== '') {
            $routes->setHost($this->domain);
        }

        return $routes;
    }

    public function supports($resource, ?string $type = null): bool
    {
        return 'moonshine.routes' === $type;
    }
}
