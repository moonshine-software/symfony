<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestItemResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;

/** Write endpoints honour can() and hasAction() of the resource instead of only hiding buttons */
final class AuthorizationTest extends FunctionalTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(3);
        $this->logIn();

        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $this->token = $this->formToken();
    }

    private function send(string $uri, array $data = []): void
    {
        $this->client->xmlHttpRequest('POST', self::RESOURCE . $uri, $data + ['_token' => $this->token]);
    }

    public function testCreateRequiresAbilityAndAction(): void
    {
        TestItemResource::$denied = [Ability::CREATE];
        $this->send('/crud', ['subject' => 'Sneaky', 'status' => 'new']);
        self::assertResponseStatusCodeSame(403);

        TestItemResource::$denied = [];
        TestItemResource::$actions = [Action::VIEW, Action::UPDATE];
        $this->send('/crud', ['subject' => 'Sneaky', 'status' => 'new']);
        self::assertResponseStatusCodeSame(403);

        self::assertSame(3, $this->itemCount());
    }

    public function testUpdateRequiresAbility(): void
    {
        TestItemResource::$denied = [Ability::UPDATE];
        $this->send('/crud/1/update', ['subject' => 'Changed', 'status' => 'new']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Item 1', $this->em()->find(Item::class, 1)?->getSubject());
    }

    public function testDeleteRequiresAbilityAndAction(): void
    {
        TestItemResource::$denied = [Ability::DELETE];
        $this->send('/crud/1/delete');
        self::assertResponseStatusCodeSame(403);

        TestItemResource::$denied = [];
        TestItemResource::$actions = [Action::VIEW, Action::UPDATE, Action::CREATE];
        $this->send('/crud/1/delete');
        self::assertResponseStatusCodeSame(403);

        self::assertSame(3, $this->itemCount());
    }

    public function testMassDeleteRequiresAbility(): void
    {
        TestItemResource::$denied = [Ability::MASS_DELETE];
        $this->send('/crud/mass-delete', ['ids' => [1, 2]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(3, $this->itemCount());
    }

    public function testMassDeleteChecksEachItemAbility(): void
    {
        TestItemResource::$denied = [Ability::DELETE];
        $this->send('/crud/mass-delete', ['ids' => [1, 2]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Access Denied.', json_decode($this->content(), true)['message'] ?? null);
        self::assertSame(3, $this->itemCount());
        self::assertSame([], TestItemResource::$hookIds);
    }

    public function testMassDeleteUsesItemScopeAndFoundKeys(): void
    {
        TestItemResource::$itemScope = static fn (QueryBuilder $b): QueryBuilder => $b->andWhere('e.id <> 1');
        $this->send('/crud/mass-delete', ['ids' => [2, 1, 999999]]);

        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->itemCount());
        self::assertNotNull($this->em()->find(Item::class, 1));
        self::assertSame(['before' => [2], 'after' => [2]], TestItemResource::$hookIds);
    }

    public function testMassDeleteRejectsMalformedIds(): void
    {
        foreach ([[], ['ids' => []], ['ids' => 'abc']] as $data) {
            $this->send('/crud/mass-delete', $data);

            self::assertResponseStatusCodeSame(422);
            $json = json_decode($this->content(), true);
            self::assertArrayHasKey('ids', $json['errors'] ?? []);
            self::assertSame($json['errors']['ids'][0], $json['message']);
        }

        self::assertSame(3, $this->itemCount());
    }

    public function testDeleteOfMissingItemIsDeniedBeforeNotFound(): void
    {
        TestItemResource::$denied = [Ability::DELETE];
        $this->send('/crud/999/delete');
        self::assertResponseStatusCodeSame(403);

        TestItemResource::$denied = [];
        $this->send('/crud/999/delete');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUpdateOfScopedOutItemIsNotFoundAndCreatesNothing(): void
    {
        TestItemResource::$itemScope = static fn (QueryBuilder $b): QueryBuilder => $b->andWhere('e.id <> 1');
        $this->send('/crud/1/update', ['subject' => 'Changed', 'status' => 'new']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(3, $this->itemCount());
        self::assertSame('Item 1', $this->em()->find(Item::class, 1)?->getSubject());
    }

    public function testDeniedResponseIsAToast(): void
    {
        TestItemResource::$denied = [Ability::UPDATE];
        $this->send('/crud/1/update', ['subject' => 'Changed']);

        $json = json_decode($this->content(), true);
        self::assertSame('Access Denied.', $json['message'] ?? null);
    }

    public function testRefusedPagesAnswer403(): void
    {
        TestItemResource::$denied = [Ability::VIEW_ANY, Ability::UPDATE];

        $this->client->request('GET', self::RESOURCE . '/index-page');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAsyncComponentRequiresPageAccess(): void
    {
        TestItemResource::$denied = [Ability::VIEW_ANY];

        $this->client->request('GET', '/admin/component/index-page/test-item-resource', [
            '_component_name' => 'index-table-test-item-resource',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('Item 1', $this->content());
    }

    public function testReactiveRequiresPageAccess(): void
    {
        TestItemResource::$denied = [Ability::UPDATE];
        $this->client->xmlHttpRequest('POST', '/admin/reactive/form-page/test-item-resource/1', [
            '_component_name' => 'test-item-resource',
            'values' => ['subject' => 'Hello'],
            '_token' => $this->token,
        ]);

        self::assertResponseStatusCodeSame(403);
    }

}
