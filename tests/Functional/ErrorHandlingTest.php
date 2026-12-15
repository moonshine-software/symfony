<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestItemResource;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Symfony\Controller\MoonShineController;
use MoonShine\Symfony\Instances;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ErrorHandlingTest extends FunctionalTestCase
{
    private function create(): array
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');
        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud', ['subject' => 'Valid subject', 'status' => 'new', '_token' => $this->formToken()]);

        return json_decode($this->content(), true);
    }

    public function testFailureShowsItsMessageInDebugMode(): void
    {
        $this->logIn();
        TestItemResource::$saveError = new \RuntimeException('boom');

        $json = $this->create();

        self::assertResponseStatusCodeSame(500);
        self::assertSame('boom', $json['message']);
        self::assertSame('error', $json['messageType']);
        self::assertSame(0, $this->itemCount());
    }

    public function testFailureIsGenericInProduction(): void
    {
        $this->bootClient(['debug' => false]);
        $this->logIn();
        TestItemResource::$saveError = new \RuntimeException('secret details');

        $json = $this->create();

        self::assertResponseStatusCodeSame(500);
        self::assertSame('Error', $json['message']);
    }

    public function testNonAjaxFailureInProductionFlashesAnErrorAndRedirectsBack(): void
    {
        $this->bootClient(['debug' => false]);
        $this->logIn();
        TestItemResource::$saveError = new \RuntimeException('secret details');

        $this->client->request('GET', self::RESOURCE . '/form-page');
        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'Kept value', 'status' => 'new', '_token' => $this->formToken()], [], ['HTTP_REFERER' => 'http://localhost' . self::RESOURCE . '/form-page']);

        self::assertResponseRedirects('http://localhost' . self::RESOURCE . '/form-page');

        $this->client->followRedirect();
        self::assertStringContainsString('Error', $this->content());
        self::assertStringNotContainsString('secret details', $this->content());
        self::assertStringContainsString('Kept value', $this->content());
    }

    public function testNonAjaxFailureInDebugModeIsRethrown(): void
    {
        $this->logIn();
        TestItemResource::$saveError = new \RuntimeException('boom');

        $this->client->request('GET', self::RESOURCE . '/form-page');
        $token = $this->formToken();
        $this->client->catchExceptions(false);

        $this->expectExceptionMessage('boom');
        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'Valid subject', 'status' => 'new', '_token' => $token]);
    }

    public function testUnknownResourceIsA404Json(): void
    {
        $this->logIn();
        $this->client->request('GET', self::RESOURCE . '/form-page');
        $this->client->xmlHttpRequest('POST', '/admin/resource/nope/crud', ['_token' => $this->formToken()]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('Resource not found', json_decode($this->content(), true)['message']);
    }

    private function controller(?RequestStack $stack = null): object
    {
        $container = static::getContainer();

        $controller = new class($container->get(CoreContract::class), $container->get(Instances::class)) extends MoonShineController {
            public function safe(mixed $url): ?string
            {
                return $this->safeRedirect($url);
            }

            public function back(Request $request, string $fallback): string
            {
                return $this->redirectBack($request, $fallback)->getTargetUrl();
            }
        };
        $controller->setRequestStack($stack ?? $container->get(RequestStack::class));

        return $controller;
    }

    public function testSafeRedirectKeepsLocalTargetsOnly(): void
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://panel.test/admin'));
        $controller = $this->controller($stack);

        foreach (['/admin', '/admin/resource/x?a=1', 'https://panel.test/x', 'HTTP://PANEL.TEST/x'] as $url) {
            self::assertSame($url, $controller->safe($url), $url);
        }

        foreach (['//evil.test', '/\\evil.test', "/\t/evil.test", 'https://evil.test/x', 'https://panel.test@evil.test/', 'javascript:alert(1)', 'admin', '', null, ['/x'], 5] as $url) {
            self::assertNull($controller->safe($url), var_export($url, true));
        }
    }

    public function testRedirectBackFollowsTheRefererOfTheSameHostOnly(): void
    {
        $controller = $this->controller();

        $same = Request::create('https://panel.test/x', server: ['HTTP_REFERER' => 'https://panel.test/admin/form']);
        $foreign = Request::create('https://panel.test/x', server: ['HTTP_REFERER' => 'https://evil.test/admin/form']);
        $none = Request::create('https://panel.test/x');

        self::assertSame('https://panel.test/admin/form', $controller->back($same, '/fallback'));
        self::assertSame('/fallback', $controller->back($foreign, '/fallback'));
        self::assertSame('/fallback', $controller->back($none, '/fallback'));
    }
}
