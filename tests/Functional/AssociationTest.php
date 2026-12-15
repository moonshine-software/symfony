<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestTicketResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;

final class AssociationTest extends FunctionalTestCase
{
    private const string TICKETS = '/admin/resource/test-ticket-resource';

    protected function setUp(): void
    {
        parent::setUp();

        $em = $this->em();
        // categories 1-2, tags 1-3
        foreach (['Hardware', 'Software'] as $name) {
            $em->persist(new Category($name));
        }
        foreach (['red', 'green', 'blue'] as $name) {
            $em->persist(new Tag($name));
        }
        $em->flush();
        $em->clear();

        $this->logIn();
    }

    /** @param array<string, mixed> $data */
    private function post(string $uri, array $data): void
    {
        $this->client->request('GET', self::TICKETS . '/form-page');
        $this->client->xmlHttpRequest('POST', $uri, $data + ['_token' => $this->formToken(), '_without-redirect' => '1']);
    }

    /** @return list<string> */
    private function tagNames(int $ticketId): array
    {
        $names = $this->em()->find(Ticket::class, $ticketId)?->getTags()->map(static fn (Tag $tag): string => $tag->getName())->toArray() ?? [];
        sort($names);

        return $names;
    }

    private function isSelected(string $value, string $label): bool
    {
        return preg_match('/<option selected\s+value="' . $value . '"[^>]*>\s*' . $label . '\s/', $this->content()) === 1;
    }

    public function testEditFormShowsTheSelectedCategoryAndTags(): void
    {
        $this->ticket('A', 2, [1, 3]);

        $this->client->request('GET', self::TICKETS . '/form-page/1');
        self::assertResponseIsSuccessful();

        self::assertTrue($this->isSelected('2', 'Software'));
        self::assertTrue($this->isSelected('1', 'red'));
        self::assertTrue($this->isSelected('3', 'blue'));
        self::assertFalse($this->isSelected('2', 'green'));
    }

    public function testCategoryAndTagsAreCreatedUpdatedAndCleared(): void
    {
        $this->post(self::TICKETS . '/crud', ['title' => 'A', 'category' => '1', 'tags' => ['1', '2']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Hardware', $this->em()->find(Ticket::class, 1)?->getCategory()?->getName());
        self::assertSame(['green', 'red'], $this->tagNames(1));

        $this->post(self::TICKETS . '/crud/1/update', ['title' => 'A', 'category' => '2', 'tags' => ['2', '3']]);
        self::assertResponseIsSuccessful();
        self::assertSame('Software', $this->em()->find(Ticket::class, 1)?->getCategory()?->getName());
        self::assertSame(['blue', 'green'], $this->tagNames(1));

        $this->post(self::TICKETS . '/crud/1/update', ['title' => 'A', 'category' => '', 'tags' => '']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->em()->find(Ticket::class, 1)?->getCategory());
        self::assertSame([], $this->tagNames(1));
    }

    public function testFormRendersOptionsFromTheRelatedResources(): void
    {
        $this->client->request('GET', self::TICKETS . '/form-page');
        self::assertResponseIsSuccessful();

        foreach (['Hardware', 'Software', 'red tag', 'green tag', 'blue tag'] as $label) {
            self::assertStringContainsString($label, $this->content());
        }
        self::assertStringContainsString('multiple', $this->content());
    }

    public function testAbsentTagsValueEmptiesTheCollection(): void
    {
        $this->ticket('A', 1, [1, 2]);

        // a browser sends no key when every option of a multiple select is deselected
        $this->post(self::TICKETS . '/crud/1/update', ['title' => 'A', 'category' => '1']);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->tagNames(1));
        self::assertSame('Hardware', $this->em()->find(Ticket::class, 1)?->getCategory()?->getName());
    }

    public function testUnknownIdentifierAnswers422(): void
    {
        $this->post(self::TICKETS . '/crud', ['title' => 'A', 'category' => '99']);
        self::assertResponseStatusCodeSame(422);

        $this->post(self::TICKETS . '/crud', ['title' => 'A', 'tags' => ['1', '99']]);
        self::assertResponseStatusCodeSame(422);

        self::assertCount(0, $this->em()->getRepository(Ticket::class)->findAll());
    }

    public function testFiltersByCategoryAndByTag(): void
    {
        $this->ticket('First', 1, [1]);
        $this->ticket('Second', 2, [1, 2]);
        $this->ticket('Third', 2, []);

        $titles = function (string $query): array {
            $this->client->request('GET', self::TICKETS . '/index-page?' . $query);
            self::assertResponseIsSuccessful();
            // the title renders as plain text or, with updateOnPreview(), as an input value
            preg_match_all('/(First|Second|Third)[<"]/', $this->content(), $matches);

            return $matches[1];
        };

        self::assertSame(['First'], $titles('filter[category]=1'));
        self::assertEqualsCanonicalizing(['Second', 'Third'], $titles('filter[category]=2'));
        self::assertEqualsCanonicalizing(['First', 'Second'], $titles('filter[tags][]=1'));
        self::assertSame(['Second'], $titles('filter[tags][]=2'));
        self::assertEqualsCanonicalizing(['First', 'Second'], $titles('filter[tags][]=1&filter[tags][]=2'));
        self::assertEqualsCanonicalizing(['Second'], $titles('filter[category]=2&filter[tags][]=1'));
        self::assertCount(3, $titles(''));
    }

    public function testCategoryOptionsAreQueriedOncePerIndexRender(): void
    {
        $this->ticket('First', 1);
        $this->ticket('Second', 2);
        $this->ticket('Third', 2);

        $this->client->request('GET', self::TICKETS . '/index-page');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Software', $this->content());
        self::assertSame(1, TestTicketResource::$optionsCalls);
    }
}
