<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use MoonShine\Crud\Pages\IndexPage;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\DateRange;
use MoonShine\UI\Fields\Range;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;

final class TestItemIndexPage extends IndexPage
{
    protected ?string $alias = 'index-page';

    protected function filters(): iterable
    {
        return [
            Text::make('Subject', 'subject'),
            Select::make('Status', 'status')->options(['new' => 'New', 'open' => 'Open', 'closed' => 'Closed'])->multiple(),
            Range::make('Priority', 'priority'),
            DateRange::make('Created', 'createdAt'),
            DateRange::make('Updated', 'updatedAt')->withTime(),
            Date::make('Due', 'dueOn'),
        ];
    }
}
