<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestItemResource;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;

final class DoctrineResourceTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(30);
        $this->logIn();
    }

    public function testListIsPaginated(): void
    {
        $this->client->request('GET', self::RESOURCE . '/index-page');
        self::assertResponseIsSuccessful();
        self::assertSame(range(30, 6), $this->itemNumbers());
        self::assertStringContainsString('page=2', $this->content());

        $this->client->request('GET', self::RESOURCE . '/index-page?page=2');
        self::assertSame(range(5, 1), $this->itemNumbers());
    }

    public function testSortAndSearch(): void
    {
        $this->client->request('GET', self::RESOURCE . '/index-page?sort=subject');
        self::assertSame([1, 10, 11], \array_slice($this->itemNumbers(), 0, 3));

        $this->client->request('GET', self::RESOURCE . '/index-page?search=' . urlencode('Item 7'));
        self::assertSame([7], $this->itemNumbers());
    }

    public function testCreateAndUpdate(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');
        self::assertResponseIsSuccessful();
        $token = $this->formToken();

        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'Created', 'status' => 'new', 'priority' => '5', '_token' => $token]);
        self::assertResponseRedirects(self::RESOURCE . '/form-page/31');

        $created = $this->em()->getRepository(Item::class)->findOneBy(['subject' => 'Created']);
        self::assertSame(5, $created?->getPriority());

        $this->client->request('POST', self::RESOURCE . '/crud/1/update', ['subject' => 'Updated', 'status' => 'closed', '_token' => $token]);
        self::assertResponseRedirects();

        $updated = $this->em()->find(Item::class, 1);
        self::assertSame(['Updated', 'closed'], [$updated?->getSubject(), $updated?->getStatus()]);
    }

    public function testCreateIgnoresIdentifierField(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');
        $token = $this->formToken();

        // a browser form sends an empty id on create
        $this->client->request('POST', self::RESOURCE . '/crud', ['id' => '', 'subject' => 'From form', 'status' => 'new', '_token' => $token]);
        self::assertResponseRedirects();

        self::assertNotNull($this->em()->getRepository(Item::class)->findOneBy(['subject' => 'From form']));
    }

    public function testDeleteAndMassDelete(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();

        $this->client->request('POST', self::RESOURCE . '/crud/2/delete', ['_token' => $token]);
        self::assertResponseRedirects(self::RESOURCE . '/index-page');

        $this->client->request('POST', self::RESOURCE . '/crud/mass-delete', ['ids' => [3, 4], '_token' => $token]);
        self::assertResponseRedirects(self::RESOURCE . '/index-page');

        $em = $this->em();
        self::assertNull($em->find(Item::class, 2));
        self::assertNull($em->find(Item::class, 3));
        self::assertNull($em->find(Item::class, 4));
        self::assertCount(27, $em->getRepository(Item::class)->findAll());
    }

    private function ajax(string $method, string $uri, array $data = []): array
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');
        $this->client->xmlHttpRequest($method, self::RESOURCE . $uri, $data + ['_token' => $this->formToken()]);

        return json_decode($this->content(), true) ?? [];
    }

    public function testNonAjaxDeleteShowsTheToastOnTheNextPageAndHonoursLocalRedirect(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();

        $this->client->request('POST', self::RESOURCE . '/crud/1/delete', ['_token' => $token, '_redirect' => '/admin']);
        self::assertResponseRedirects('/admin');

        $this->client->request('POST', self::RESOURCE . '/crud/2/delete', ['_token' => $token, '_redirect' => '//evil.test']);
        self::assertResponseRedirects(self::RESOURCE . '/index-page');

        $this->client->followRedirect();
        self::assertStringContainsString('Deleted', $this->content());
    }

    public function testNonAjaxCreateRedirectsAndFlashesTheSavedToast(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page');

        $this->client->request('POST', self::RESOURCE . '/crud', ['subject' => 'Flashed', 'status' => 'new', '_token' => $this->formToken()]);
        self::assertResponseRedirects();

        $this->client->followRedirect();
        self::assertStringContainsString("text: 'Saved'", $this->content());

        $this->client->request('GET', self::RESOURCE . '/index-page');
        self::assertStringNotContainsString("text: 'Saved'", $this->content());
    }

    public function testAjaxSaveAnswersWithATranslatedSuccessToast(): void
    {
        $json = $this->ajax('POST', '/crud', ['subject' => 'Toasted', 'status' => 'new', '_without-redirect' => '1']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Saved', 'success'], [$json['message'], $json['messageType']]);
    }

    public function testAjaxDeleteRedirectsOnlyToARequestedLocalTarget(): void
    {
        $json = $this->ajax('POST', '/crud/1/delete');
        self::assertResponseIsSuccessful();
        self::assertSame(['Deleted', 'success'], [$json['message'], $json['messageType']]);
        self::assertArrayNotHasKey('redirect', $json);

        $json = $this->ajax('POST', '/crud/2/delete', ['_redirect' => '/admin']);
        self::assertSame('/admin', $json['redirect']);

        foreach (['//evil.test', 'https://evil.test/admin'] as $target) {
            $json = $this->ajax('POST', '/crud/3/delete', ['_redirect' => $target]);
            self::assertArrayNotHasKey('redirect', $json);
        }
    }

    public function testAjaxMassDeleteAnswersWithTheDeletedToast(): void
    {
        $json = $this->ajax('POST', '/crud/mass-delete', ['ids' => [1, 2]]);

        self::assertResponseIsSuccessful();
        self::assertSame('Deleted', $json['message']);
        self::assertArrayNotHasKey('redirect', $json);

        $json = $this->ajax('POST', '/crud/mass-delete', ['ids' => [3], '_redirect' => '/admin/resource/test-item-resource/index-page']);
        self::assertSame('/admin/resource/test-item-resource/index-page', $json['redirect']);
    }

    public function testPutUpdateAndDeleteMethodsAreAccepted(): void
    {
        $this->ajax('PUT', '/crud/1/update', ['subject' => 'Put update', 'status' => 'open']);
        self::assertResponseIsSuccessful();
        self::assertSame('Put update', $this->em()->find(Item::class, 1)?->getSubject());

        $this->ajax('PATCH', '/crud/2/update', ['subject' => 'Patch update', 'status' => 'open']);
        self::assertResponseIsSuccessful();
        self::assertSame('Patch update', $this->em()->find(Item::class, 2)?->getSubject());

        $this->ajax('DELETE', '/crud/1/delete');
        self::assertResponseIsSuccessful();
        self::assertNull($this->em()->find(Item::class, 1));

        $this->ajax('DELETE', '/crud/mass-delete', ['ids' => [2]]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->em()->find(Item::class, 2));
    }

    public function testItemIdInQueryOrBodyNeverTurnsCreateIntoUpdate(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();

        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud?resourceItem=1', ['subject' => 'Via query', 'status' => 'new', '_token' => $token]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(31, $this->itemCount());

        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud', ['resourceItem' => '1', 'subject' => 'Via body', 'status' => 'new', '_token' => $token]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(32, $this->itemCount());

        self::assertSame('Item 1', $this->em()->find(Item::class, 1)?->getSubject());
    }

    public function testUpdateUsesRouteItemNotBodyItem(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();

        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud/2/update', ['resourceItem' => '1', 'subject' => 'Changed', 'status' => 'new', '_token' => $token]);
        self::assertResponseIsSuccessful();

        self::assertSame('Changed', $this->em()->find(Item::class, 2)?->getSubject());
        self::assertSame('Item 1', $this->em()->find(Item::class, 1)?->getSubject());
        self::assertSame(30, $this->itemCount());
    }

    public function testRouteItemWinsOverQueryItem(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/2?resourceItem=1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('value="Item 2"', $this->content());
        self::assertStringNotContainsString('value="Item 1"', $this->content());
    }

    public function testMalformedQueryItemIsIgnored(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page?resourceItem[]=x');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', self::RESOURCE . '/form-page/2?resourceItem[]=x');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('value="Item 2"', $this->content());
    }

    public function testItemScopeHidesItemFromPagesAndDelete(): void
    {
        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        $token = $this->formToken();

        TestItemResource::$itemScope = static fn (QueryBuilder $b): QueryBuilder => $b->andWhere('e.id <> 1');

        $this->client->request('GET', self::RESOURCE . '/detail-page/1');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', self::RESOURCE . '/form-page/1');
        self::assertResponseStatusCodeSame(404);

        $this->client->xmlHttpRequest('POST', self::RESOURCE . '/crud/1/delete', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        self::assertNotNull($this->em()->find(Item::class, 1));

        $this->client->request('GET', self::RESOURCE . '/form-page/2');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('value="Item 2"', $this->content());
    }

    public function testDetailAndMissingItem(): void
    {
        $this->client->request('GET', self::RESOURCE . '/detail-page/5');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Item 5', $this->content());

        $this->client->request('GET', self::RESOURCE . '/detail-page/999');
        self::assertResponseStatusCodeSame(404);
    }
}
