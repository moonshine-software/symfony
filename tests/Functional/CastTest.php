<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Symfony\Tests\Fixtures\Entity\Coupon;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;
use MoonShine\Symfony\Tests\Fixtures\Entity\TicketStatus;

final class CastTest extends FunctionalTestCase
{
    private const string TICKETS = '/admin/resource/test-ticket-resource';

    private const string COUPONS = '/admin/resource/test-coupon-resource';

    protected function setUp(): void
    {
        parent::setUp();

        $this->logIn();
    }

    /** @param array<string, mixed> $data */
    private function post(string $uri, array $data): array
    {
        $this->client->request('GET', self::TICKETS . '/form-page');
        $this->client->xmlHttpRequest('POST', $uri, $data + ['_token' => $this->formToken(), '_without-redirect' => '1']);

        return json_decode($this->content(), true) ?? [];
    }

    public function testEnumTimeAndIntegerAreCast(): void
    {
        $this->post(self::TICKETS . '/crud', ['title' => 'T', 'status' => 'closed', 'startsAt' => '10:30', 'estimate' => '5']);
        self::assertResponseStatusCodeSame(201);

        $ticket = $this->em()->find(Ticket::class, 1);
        self::assertSame(TicketStatus::Closed, $ticket?->getStatus());
        self::assertSame('10:30', $ticket?->getStartsAt()?->format('H:i'));
        self::assertSame(5, $ticket?->getEstimate());

        $this->post(self::TICKETS . '/crud/1/update', ['title' => 'T', 'status' => 'open', 'startsAt' => '', 'estimate' => '']);
        self::assertResponseIsSuccessful();

        $ticket = $this->em()->find(Ticket::class, 1);
        self::assertSame(TicketStatus::Open, $ticket?->getStatus());
        self::assertNull($ticket?->getStartsAt());
        self::assertNull($ticket?->getEstimate());
    }

    public function testInvalidValuesAnswer422(): void
    {
        $this->post(self::TICKETS . '/crud', ['title' => 'T', 'status' => 'nope']);
        self::assertResponseStatusCodeSame(422);

        $this->post(self::TICKETS . '/crud', ['title' => 'T', 'status' => 'open', 'estimate' => 'abc']);
        self::assertResponseStatusCodeSame(422);

        self::assertCount(0, $this->em()->getRepository(Ticket::class)->findAll());
    }

    public function testEnumKeyAndValueRenderInThePages(): void
    {
        $this->post(self::TICKETS . '/crud', ['title' => 'Rendered', 'status' => 'closed']);

        $this->client->request('GET', self::TICKETS . '/index-page');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Rendered', $this->content());

        $this->client->request('GET', self::TICKETS . '/form-page/1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('value="closed"', $this->content());
    }

    public function testApplicationAssignedIdentifierComesFromTheForm(): void
    {
        $this->post(self::COUPONS . '/crud', ['code' => 'SAVE10', 'discount' => '10']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(10, $this->em()->find(Coupon::class, 'SAVE10')?->getDiscount());

        $this->post(self::COUPONS . '/crud/SAVE10/update', ['code' => 'OTHER', 'discount' => '15']);
        self::assertResponseStatusCodeSame(200);

        $coupon = $this->em()->find(Coupon::class, 'SAVE10');
        self::assertSame(15, $coupon?->getDiscount());
        self::assertNull($this->em()->find(Coupon::class, 'OTHER'));
    }
}
