<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Contracts\Core\DependencyInjection\AppliesRegisterContract;
use App\MoonShine\Resources\TestItemResource;
use MoonShine\Symfony\Applies\Filters\TextDoctrineApply;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\Symfony\Tests\Fixtures\TestKernel;
use MoonShine\UI\Fields\Text;

final class FilterTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // odd numbers are "new", even are "open"
        $this->seed(30);
        $this->logIn();
    }

    private function list(string $query): array
    {
        $this->client->request('GET', self::RESOURCE . '/index-page?' . $query);
        self::assertResponseIsSuccessful();

        return $this->itemNumbers();
    }

    public function testTextFilterMatchesASubstring(): void
    {
        self::assertSame([19, 18, 17, 16, 15, 14, 13, 12, 11, 10, 1], $this->list('filter[subject]=' . urlencode('Item 1')));
        self::assertSame([], $this->list('filter[subject]=nothing'));
    }

    public function testMultipleSelectFilterUsesIn(): void
    {
        self::assertSame(range(29, 1, -2), $this->list('filter[status][]=new'));
        self::assertCount(25, $this->list('filter[status][]=new&filter[status][]=open'));
        self::assertSame([], $this->list('filter[status][]=closed'));
    }

    public function testFiltersCombineAndEmptyValuesAreIgnored(): void
    {
        self::assertSame([21, 19, 17, 15, 13, 11, 1], $this->list('filter[status][]=new&filter[subject]=1'));
        self::assertCount(25, $this->list('filter[subject]=&filter[status][]='));
    }

    public function testSavedFilterBelongsToTheUser(): void
    {
        TestItemResource::$saveState = true;

        $this->list('reset=1');
        self::assertCount(11, $this->list('filter[subject]=' . urlencode('Item 1')));
        self::assertCount(11, $this->list(''), 'the saved filter is applied to the next request');

        $this->logIn(TestKernel::EDITOR);
        self::assertCount(25, $this->list(''));

        $this->logIn();
        $this->list('reset=1');
    }

    public function testRegistryResolvesTheDoctrineApplyForTextFields(): void
    {
        $register = static::getContainer()->get(AppliesRegisterContract::class);

        $apply = $register->type('filters')->for(DoctrineResource::class)->get(Text::class);
        $register->type('fields');

        self::assertInstanceOf(TextDoctrineApply::class, $apply);
    }

    private function ids(string $query): array
    {
        $this->client->request('GET', self::RESOURCE . '/index-page?' . $query);
        self::assertResponseIsSuccessful();

        return $this->itemNumbers();
    }

    public function testRangeKeepsZeroAsABound(): void
    {
        // priority = id % 4
        $this->em()->createQuery('UPDATE ' . Item::class . ' i SET i.priority = MOD(i.id, 4)')->execute();

        self::assertSame([28, 24, 20, 16, 12, 8, 4], $this->ids('filter[priority][from]=0&filter[priority][to]=0'));
        self::assertCount(15, $this->ids('filter[priority][from]=2'));
        self::assertCount(25, $this->ids('filter[priority][from]=&filter[priority][to]='));
    }

    public function testDateFilterMatchesOneDay(): void
    {
        self::assertSame([5], $this->ids('filter[dueOn]=2026-01-05'));
        self::assertSame([], $this->ids('filter[dueOn]=2027-01-05'));
    }

    public function testDateRangeIncludesTheLastDay(): void
    {
        self::assertSame([7, 6, 5], $this->ids('filter[createdAt][from]=2026-01-05&filter[createdAt][to]=2026-01-07'));
        self::assertSame([3, 2, 1], $this->ids('filter[createdAt][to]=2026-01-03'));
        self::assertSame([30, 29, 28, 27, 26], $this->ids('filter[createdAt][from]=2026-01-26'));
    }

    public function testDateTimeRangeComparesMoments(): void
    {
        // items are created at noon
        self::assertSame([7, 6, 5], $this->ids('filter[updatedAt][from]=' . urlencode('2026-01-05T12:00') . '&filter[updatedAt][to]=' . urlencode('2026-01-07T12:00')));
        self::assertSame([6, 5], $this->ids('filter[updatedAt][from]=' . urlencode('2026-01-05T12:00') . '&filter[updatedAt][to]=' . urlencode('2026-01-07T11:59')));
    }

    public function testUnparsableDatesAreIgnored(): void
    {
        self::assertCount(25, $this->ids('filter[dueOn]=garbage'));
        self::assertCount(25, $this->ids('filter[createdAt][from]=garbage&filter[createdAt][to]=also-garbage'));
        self::assertCount(25, $this->ids('filter[updatedAt][from]=garbage'));
    }
}
