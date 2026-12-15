<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use App\MoonShine\Resources\TestCategoryResource;
use App\MoonShine\Resources\TestTicketResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;

final class AsyncSearchTest extends FunctionalTestCase
{
    private const string SEARCH = '/admin/async-search/form-page/test-ticket-resource';

    protected function setUp(): void
    {
        parent::setUp();

        TestTicketResource::$asyncSearch = true;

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

    /** @return list<array{label: string, value: string, properties: list<mixed>}> */
    private function search(string $query, string $path = self::SEARCH): array
    {
        $this->client->request('GET', $path . '?' . $query);
        self::assertResponseIsSuccessful();

        return json_decode($this->content(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testSearchReturnsLabelValueAndProperties(): void
    {
        self::assertSame(
            [['label' => 'Software', 'value' => '2', 'properties' => []]],
            $this->search('_relation=category&query=soft'),
        );

        self::assertCount(2, $this->search('_relation=category&query=ware'));
        self::assertCount(2, $this->search('_relation=category'));
        self::assertSame([], $this->search('_relation=category&query=nothing'));
    }

    public function testFormattedLabelIsUsed(): void
    {
        self::assertSame(
            [['label' => 'green tag', 'value' => '2', 'properties' => []]],
            $this->search('_relation=tags&query=gre'),
        );
    }

    public function testSelectedValuesAreExcluded(): void
    {
        self::assertSame(['3'], array_column($this->search('_relation=tags&tags[]=1&tags[]=2'), 'value'));
        self::assertSame(['1', '3'], array_column($this->search('_relation=tags&tags=2'), 'value'));
        self::assertSame(['1'], array_column($this->search('_relation=category&category=2'), 'value'));
    }

    public function testOffsetPagesTheResult(): void
    {
        self::assertSame(['2', '3'], array_column($this->search('_relation=tags&offset=1'), 'value'));
        self::assertSame([], $this->search('_relation=tags&offset=3'));
    }

    public function testFieldWithoutAsyncSearchAnswersAnEmptyList(): void
    {
        self::assertSame([], $this->search('_relation=title'));
        self::assertSame([], $this->search('_relation=unknown'));

        TestTicketResource::$asyncSearch = false;
        self::assertSame([], $this->search('_relation=category'));
    }

    public function testRelatedResourceWithoutViewAnyAnswersAnEmptyList(): void
    {
        TestCategoryResource::$denied = [Ability::VIEW_ANY];

        self::assertSame([], $this->search('_relation=category'));
        self::assertCount(3, $this->search('_relation=tags'));
    }

    public function testFormPageAccessIsChecked(): void
    {
        $this->ticket('A', 1);

        TestTicketResource::$denied = [Ability::UPDATE];
        $this->client->request('GET', self::SEARCH . '/1?_relation=category');
        self::assertResponseStatusCodeSame(403);

        TestTicketResource::$denied = [Ability::CREATE];
        $this->client->request('GET', self::SEARCH . '?_relation=category');
        self::assertResponseStatusCodeSame(403);
    }

    public function testFormRendersTheSearchUrlAndOnlySelectedOptions(): void
    {
        $this->ticket('A', 2, [1]);

        $this->client->request('GET', '/admin/resource/test-ticket-resource/form-page/1');
        self::assertResponseIsSuccessful();

        // the URL sits in an x-data attribute as JSON, so its slashes are escaped
        self::assertStringContainsString('\\/admin\\/async-search\\/form-page\\/test-ticket-resource\\/1?_relation=tags', $this->content());
        self::assertStringContainsString('_relation=category', $this->content());
        self::assertStringContainsString('red tag', $this->content());
        self::assertStringContainsString('Software', $this->content());
        self::assertStringNotContainsString('green tag', $this->content());
        self::assertStringNotContainsString('Hardware', $this->content());
    }
}
