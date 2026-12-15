<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use App\MoonShine\Pages\UniqueItemFormPage;
use MoonShine\Crud\Contracts\Page\DetailPageContract;
use MoonShine\Crud\Contracts\Page\IndexPageContract;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Item;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Text;

/** @extends DoctrineResource<Item> */
final class TestUniqueItemResource extends DoctrineResource
{
    protected string $entity = Item::class;

    protected function pages(): array
    {
        return [IndexPageContract::class, UniqueItemFormPage::class, DetailPageContract::class];
    }

    protected function indexFields(): iterable
    {
        return [ID::make(), Text::make('Subject', 'subject')];
    }

    protected function formFields(): iterable
    {
        return [ID::make(), Text::make('Subject', 'subject'), Text::make('Status', 'status')];
    }

    protected function detailFields(): iterable
    {
        return $this->formFields();
    }
}
