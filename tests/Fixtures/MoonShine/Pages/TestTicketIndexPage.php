<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\MoonShine\Handlers\TestPingHandler;
use MoonShine\Crud\Pages\IndexPage;
use MoonShine\Support\ListOf;
use MoonShine\Crud\Handlers\Handler;
use MoonShine\Symfony\Tests\Fixtures\Entity\Category;
use MoonShine\Symfony\Tests\Fixtures\Entity\Tag;
use MoonShine\UI\Fields\Select;

final class TestTicketIndexPage extends IndexPage
{
    protected ?string $alias = 'index-page';

    /** @return ListOf<Handler> */
    protected function handlers(): ListOf
    {
        return new ListOf(Handler::class, [TestPingHandler::make('Ping')->alias('ping')]);
    }

    protected function filters(): iterable
    {
        $resource = $this->getResource();

        return [
            Select::make('Category', 'category')->options($resource->options(Category::class, 'name'))->nullable(),
            Select::make('Tags', 'tags')->options($resource->options(Tag::class, 'name'))->multiple(),
        ];
    }
}
