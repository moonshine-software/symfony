<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use App\MoonShine\Pages\TestTicketFormPage;
use App\MoonShine\Pages\TestTicketIndexPage;
use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Crud\Contracts\Page\DetailPageContract;
use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Fields\Relationships\BelongsTo;
use MoonShine\Symfony\Fields\Relationships\BelongsToMany;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;
use MoonShine\Symfony\Tests\Fixtures\Entity\Ticket;
use MoonShine\Symfony\Tests\Fixtures\Entity\TicketStatus;
use MoonShine\UI\Fields\Enum;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Ticket> */
final class TestTicketResource extends DoctrineResource
{
    /** Number of category option queries, reset by the test case */
    public static int $optionsCalls = 0;

    /** @var list<Ability> abilities refused by isCan() */
    public static array $denied = [];

    /** Form relation fields search their options through the async-search endpoint when set */
    public static bool $asyncSearch = false;

    protected string $entity = Ticket::class;

    protected function pages(): array
    {
        return [TestTicketIndexPage::class, TestTicketFormPage::class, DetailPageContract::class];
    }

    protected function isCan(Ability $ability): bool
    {
        return ! \in_array($ability, self::$denied, true) && parent::isCan($ability);
    }

    private function categoryOptions(): Closure
    {
        return $this->options(Category::class, 'name', static function (QueryBuilder $builder): void {
            ++self::$optionsCalls;
            $builder->orderBy('o.name');
        });
    }

    protected function indexFields(): iterable
    {
        return [ID::make(), Text::make('Title', 'title')->updateOnPreview(), Enum::make('Status', 'status')->attach(TicketStatus::class)->updateOnPreview(), Select::make('Category', 'category')->options($this->categoryOptions())];
    }

    protected function formFields(): iterable
    {
        return [
            ID::make(),
            Text::make('Title', 'title'),
            Enum::make('Status', 'status')->attach(TicketStatus::class),
            Text::make('Starts at', 'startsAt'),
            // Text, not Number: Number applies its own numeric cast before the resource sees the value
            Text::make('Estimate', 'estimate'),
            BelongsTo::make('Category', 'category', resource: TestCategoryResource::class)->nullable()->when(self::$asyncSearch, static fn (BelongsTo $field): BelongsTo => $field->asyncSearch()),
            BelongsToMany::make('Tags', 'tags', static fn (Tag $tag): string => $tag->getName() . ' tag', TestTagResource::class)
                ->when(self::$asyncSearch, static fn (BelongsToMany $field): BelongsToMany => $field->asyncSearch()),
        ];
    }

    protected function detailFields(): iterable
    {
        return $this->formFields();
    }
}
