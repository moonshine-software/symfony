<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Support\Enums\Ability;
use App\MoonShine\Resources\TestTicketResource;

final class HandlerTest extends FunctionalTestCase
{
    private const string TICKETS = '/admin/resource/test-ticket-resource';

    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
    }

    public function testHandlerRespondsToGet(): void
    {
        $this->client->request('GET', self::TICKETS . '/ping/handler', ['echo' => 'get']);

        self::assertResponseIsSuccessful();
        self::assertSame('handled get', $this->content());
    }

    public function testHandlerRespondsToPostWithCsrfToken(): void
    {
        $this->client->request('GET', self::TICKETS . '/index-page');
        $token = $this->formToken();

        $this->client->request('POST', self::TICKETS . '/ping/handler', ['_token' => $token, 'echo' => 'post']);

        self::assertResponseIsSuccessful();
        self::assertSame('handled post', $this->content());
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->client->request('POST', self::TICKETS . '/ping/handler');

        self::assertResponseStatusCodeSame(419);
    }

    public function testIndexPageShowsTheHandlerButton(): void
    {
        $this->client->request('GET', self::TICKETS . '/index-page');

        self::assertStringContainsString(self::TICKETS . '/ping/handler', $this->content());
    }

    public function testUnknownHandlerRedirectsToTheResource(): void
    {
        $this->client->request('GET', self::TICKETS . '/missing/handler');

        self::assertResponseRedirects('http://localhost' . self::TICKETS . '/index-page');
    }

    public function testUnknownResourceIsNotFound(): void
    {
        $this->client->request('GET', '/admin/resource/nope/ping/handler');

        self::assertResponseStatusCodeSame(404);
        self::assertStringContainsString('Resource not found', $this->content());
    }

    public function testResourceWithoutIndexPageIsNotFound(): void
    {
        $this->client->request('GET', '/admin/resource/test-no-index-resource/ping/handler');

        self::assertResponseStatusCodeSame(404);
    }

    public function testHandlerNeedsAccessToTheIndexPage(): void
    {
        TestTicketResource::$denied = [Ability::VIEW_ANY];

        $this->client->request('GET', self::TICKETS . '/ping/handler');

        self::assertResponseStatusCodeSame(403);
    }
}
