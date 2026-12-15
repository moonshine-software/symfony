<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestTicketResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;
use MoonShine\Symfony\Tests\Fixtures\Entity\TicketStatus;

final class UpdateFieldTest extends FunctionalTestCase
{
    private const string TICKETS = '/admin/resource/test-ticket-resource';

    private string $csrf = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket('First', null);
        $this->logIn();
        $this->client->request('GET', self::TICKETS . '/index-page');
        $this->csrf = (string) $this->client->getCookieJar()->get('XSRF-TOKEN')?->getValue();
    }

    /** @param array<string, mixed> $body */
    private function put(string $id, array $body, ?string $csrf = null, string $method = 'PUT'): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        if (($csrf ?? $this->csrf) !== '') {
            $server['HTTP_X_XSRF_TOKEN'] = $csrf ?? $this->csrf;
        }

        $this->client->request($method, "/admin/update-field/column/test-ticket-resource/$id", [], [], $server, json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function ticketRow(): Ticket
    {
        $this->em()->clear();

        return $this->em()->find(Ticket::class, 1) ?? self::fail('No ticket');
    }

    public function testIndexRendersUpdateOnPreviewFields(): void
    {
        $this->client->request('GET', self::TICKETS . '/index-page');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/admin/update-field/column/test-ticket-resource/1', $this->content());
    }

    public function testPutJsonSavesTheField(): void
    {
        $this->put('1', ['field' => 'title', 'value' => 'Renamed']);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('Renamed', $this->ticketRow()->getTitle());
    }

    public function testPostSavesTheEnumField(): void
    {
        $this->put('1', ['field' => 'status', 'value' => 'closed'], method: 'POST');

        self::assertResponseStatusCodeSame(204);
        self::assertSame(TicketStatus::Closed, $this->ticketRow()->getStatus());
    }

    public function testOtherFieldsAreNotTouched(): void
    {
        $this->put('1', ['field' => 'status', 'value' => 'closed']);

        self::assertSame('First', $this->ticketRow()->getTitle());
    }

    public function testDeniedUpdateIsForbidden(): void
    {
        TestTicketResource::$denied = [Ability::UPDATE];

        $this->put('1', ['field' => 'title', 'value' => 'Renamed']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('First', $this->ticketRow()->getTitle());
    }

    public function testFieldWithoutUpdateOnPreviewIsForbidden(): void
    {
        $this->put('1', ['field' => 'category', 'value' => '1']);
        self::assertResponseStatusCodeSame(403);

        $this->put('1', ['field' => 'unknown', 'value' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnknownItemIsNotFound(): void
    {
        $this->put('99', ['field' => 'title', 'value' => 'Renamed']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidValueIsRejected(): void
    {
        $this->put('1', ['field' => 'status', 'value' => 'bogus']);

        self::assertResponseStatusCodeSame(422);
        $json = json_decode($this->content(), true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('status', $json['errors']);
        self::assertNotSame('', $json['message']);
        self::assertSame(TicketStatus::Open, $this->ticketRow()->getStatus());

        // only the rules of the submitted field apply
        $this->put('1', ['field' => 'title', 'value' => str_repeat('x', 21)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('First', $this->ticketRow()->getTitle());
    }

    public function testMissingCsrfTokenIsRejected(): void
    {
        $this->put('1', ['field' => 'title', 'value' => 'Renamed'], csrf: '');

        self::assertResponseStatusCodeSame(419);
        self::assertSame('First', $this->ticketRow()->getTitle());
    }
}
