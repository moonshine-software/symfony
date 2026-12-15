<?php

declare(strict_types=1);

namespace App\MoonShine\Resources;

use MoonShine\Crud\Contracts\Page\FormPageContract;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;

/** A resource without an index page, so it cannot carry handlers */
final class TestNoIndexResource extends DoctrineResource
{
    protected string $entity = Category::class;

    protected function pages(): array
    {
        return [FormPageContract::class];
    }
}
