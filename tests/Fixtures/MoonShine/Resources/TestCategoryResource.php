<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Category> */
final class TestCategoryResource extends DoctrineResource
{
    /** @var list<Ability> abilities refused by isCan() */
    public static array $denied = [];

    protected string $entity = Category::class;

    protected string $column = 'name';

    protected function isCan(Ability $ability): bool
    {
        return ! \in_array($ability, self::$denied, true) && parent::isCan($ability);
    }

    protected function indexFields(): iterable
    {
        return [ID::make(), Text::make('Name', 'name')];
    }

    protected function formFields(): iterable
    {
        return [ID::make(), Text::make('Name', 'name')];
    }

    protected function detailFields(): iterable
    {
        return $this->formFields();
    }
}
