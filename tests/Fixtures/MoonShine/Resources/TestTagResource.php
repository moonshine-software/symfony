<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Tag> */
final class TestTagResource extends DoctrineResource
{
    protected string $entity = Tag::class;

    protected string $column = 'name';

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
