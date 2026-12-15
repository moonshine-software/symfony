<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use App\MoonShine\Resources\TestItemResource;
use App\MoonShine\Resources\TestCategoryResource;
use App\MoonShine\Resources\TestTicketResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;
use MoonShine\Symfony\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

abstract class FunctionalTestCase extends WebTestCase
{
    protected const string RESOURCE = '/admin/resource/test-item-resource';

    protected KernelBrowser $client;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        TestItemResource::$denied = [];
        TestItemResource::$actions = null;
        TestItemResource::$itemScope = null;
        TestItemResource::$hookIds = [];
        TestItemResource::$policy = false;
        TestItemResource::$saveError = null;
        TestItemResource::$saveState = false;
        TestTicketResource::$optionsCalls = 0;
        TestTicketResource::$denied = [];
        TestTicketResource::$asyncSearch = false;
        TestCategoryResource::$denied = [];

        $this->bootClient();
    }

    protected function bootClient(array $options = [], array $server = []): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient($options, $server);

        $em = $this->em();
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    protected function itemCount(): int
    {
        return \count($this->em()->getRepository(Item::class)->findAll());
    }

    /** Fresh manager: the client reboots the kernel on every request */
    protected function em(): EntityManagerInterface
    {
        /** @var EntityManagerInterface */
        return static::getContainer()->get('doctrine')->getManager();
    }

    protected function seed(int $count): void
    {
        $em = $this->em();

        for ($i = 1; $i <= $count; $i++) {
            $item = new Item();
            $item->setSubject("Item $i");
            $item->setStatus($i % 2 === 1 ? 'new' : 'open');
            // item N is created on the N-th day of 2026, at noon
            $created = (new \DateTimeImmutable('2026-01-01 12:00'))->modify('+' . ($i - 1) . ' days');
            $item->setCreatedAt($created);
            $item->setUpdatedAt($created);
            $item->setDueOn($created->setTime(0, 0));
            $em->persist($item);
        }

        $em->flush();
        $em->clear();
    }

    /** @param list<int> $tags */
    protected function ticket(string $title, ?int $category, array $tags = []): void
    {
        $em = $this->em();
        $ticket = new Ticket();
        $ticket->setCategory($category === null ? null : $em->find(Category::class, $category));
        foreach ($tags as $id) {
            $ticket->addTag($em->find(Tag::class, $id));
        }
        (new \ReflectionProperty($ticket, 'title'))->setValue($ticket, $title);
        $em->persist($ticket);
        $em->flush();
        $em->clear();
    }

    protected function logIn(string $username = TestKernel::USERNAME): void
    {
        $this->client->loginUser(
            new InMemoryUser($username, TestKernel::PASSWORD, ['ROLE_ADMIN']),
            'moonshine',
        );
    }

    protected function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function formToken(): string
    {
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $this->content(), $matches), 'No _token field');

        return $matches[1];
    }

    /** @return list<int> numbers of "Item N" rows in page order */
    protected function itemNumbers(): array
    {
        preg_match_all('/Item (\\d+)</', $this->content(), $matches);

        return array_map(intval(...), $matches[1]);
    }
}
