<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Symfony\Routing;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

final class RoutingTest extends FunctionalTestCase
{
    private const string HOST = 'admin.example.test';

    private const string PREFIX = '/backoffice/panel';

    /** @return array<string, Route> */
    private function bridgeRoutes(): array
    {
        $routes = [];

        foreach (static::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (str_starts_with((string) $route->getDefault('_controller'), 'MoonShine\\Symfony\\Controller\\')) {
                $routes[$name] = $route;
            }
        }

        return $routes;
    }

    private function bootPrefixed(): void
    {
        $this->bootClient(['environment' => 'prefixed'], ['HTTP_HOST' => self::HOST]);
    }

    public function testBridgeRoutesLiveUnderThePrefix(): void
    {
        $routes = $this->bridgeRoutes();

        self::assertNotSame([], $routes);
        self::assertSame('/admin', $routes['moonshine.index']->getPath());

        foreach ($routes as $name => $route) {
            self::assertStringStartsWith('/admin', $route->getPath(), $name);
        }
    }

    public function testConfiguredPrefixesAndDomain(): void
    {
        $this->bootPrefixed();
        $routes = $this->bridgeRoutes();

        self::assertNotSame([], $routes);

        // A route outside the prefix would mean the controllers are imported a second time through routing.controllers
        foreach ($routes as $name => $route) {
            self::assertStringStartsWith(self::PREFIX, $route->getPath(), $name);
        }

        self::assertSame(self::PREFIX . '/p/{pageUri}', $routes['moonshine.page']->getPath());
        self::assertStringStartsWith(self::PREFIX . '/r/', $routes['moonshine.resource.page']->getPath());
        self::assertSame(self::HOST, $routes['moonshine.index']->getHost());
    }

    public function testPrefixedPanelIsServed(): void
    {
        $this->bootPrefixed();
        $this->logIn();

        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', self::PREFIX);
        self::assertResponseIsSuccessful();
    }

    public function testPrefixedResourcePagesReadRouteParameters(): void
    {
        $this->bootPrefixed();
        $this->seed(3);
        $this->logIn();

        $this->client->request('GET', self::PREFIX . '/r/test-item-resource/index-page');
        self::assertResponseIsSuccessful();
        self::assertSame([3, 2, 1], $this->itemNumbers());

        $this->client->request('GET', self::PREFIX . '/r/test-item-resource/form-page/1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Item 1', $this->content());
    }

    public function testPrefixAndDomainAreTakenFromEnvironmentVariables(): void
    {
        putenv('MOONSHINE_TEST_PREFIX=envpanel');
        putenv('MOONSHINE_TEST_DOMAIN=env.example.test');

        try {
            $this->bootClient(['environment' => 'envprefix'], ['HTTP_HOST' => 'env.example.test']);
            $this->logIn();

            $routes = $this->bridgeRoutes();
            self::assertSame('/envpanel', $routes['moonshine.index']->getPath());
            self::assertSame('env.example.test', $routes['moonshine.index']->getHost());

            $this->client->request('GET', '/envpanel');
            self::assertResponseIsSuccessful();

            $this->client->request('GET', '/admin');
            self::assertResponseStatusCodeSame(404);
        } finally {
            putenv('MOONSHINE_TEST_PREFIX');
            putenv('MOONSHINE_TEST_DOMAIN');
        }
    }

    public function testPageUriIsNullOnCrudRoutes(): void
    {
        $router = static::getContainer()->get('router');
        $router->getContext()->setMethod('POST');
        $params = $router->match('/admin/resource/test-item-resource/crud');

        $request = Request::create('/admin/resource/test-item-resource/crud', 'POST');
        $request->attributes->set('_route', $params['_route']);
        $request->attributes->set('_route_params', array_diff_key($params, ['_route' => 1, '_controller' => 1]));
        static::getContainer()->get('request_stack')->push($request);

        $crudRequest = static::getContainer()->get(CrudRequestContract::class);

        self::assertSame('moonshine.crud.store', $params['_route']);
        self::assertSame('test-item-resource', $crudRequest->getResourceUri());
        self::assertNull($crudRequest->getPageUri());
    }

    public function testDisabledRoutesAreEmpty(): void
    {
        self::assertCount(0, (new Routing('admin', null, false))->load('.', 'moonshine.routes'));
    }
}
