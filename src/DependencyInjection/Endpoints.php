<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\RouterContract;
use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Core\AbstractEndpoints;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class Endpoints extends AbstractEndpoints
{
    public function __construct(
        RouterContract $router,
        private ConfiguratorContract $config,
        private UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct($router);
    }

    public function toPage(
        string|PageContract|null $page = null,
        ResourceContract|string|null $resource = null,
        array $params = [],
        array $extra = [],
    ): string|RedirectResponse {
        $redirect = $extra['redirect'] ?? false;
        $fragment = $extra['fragment'] ?? null;

        if (\is_array($fragment)) {
            $fragment = implode(',', array_map(
                static fn ($key, $value): string => "$key:$value",
                array_keys($fragment),
                $fragment
            ));
        }

        if ($fragment !== null && $fragment !== '') {
            $params += ['_fragment-load' => $fragment];
        }

        $url = $this->router->to($resource === null ? 'page' : 'resource.page', [
            'pageUri' => $this->router->getParam('pageUri', $this->router->extractPageUri($page)),
            'resourceUri' => $this->router->getParam('resourceUri', $this->router->extractResourceUri($resource)),
            ...$params,
            ...$extra,
        ]);

        if($redirect) {
            return new RedirectResponse($url);
        }

        return $url;
    }

    public function home(): string
    {
        $url = $this->config->get('home_url');

        if (\is_string($url) && $url !== '') {
            return $url;
        }

        $route = (string) $this->config->get('home_route', 'moonshine.index');

        if (str_starts_with($route, 'moonshine.')) {
            return $this->router->to(substr($route, \strlen('moonshine.')));
        }

        return $this->urlGenerator->generate($route);
    }
}
