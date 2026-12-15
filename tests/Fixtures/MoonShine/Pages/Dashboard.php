<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use MoonShine\Crud\Pages\Page;
use MoonShine\UI\Components\Heading;

final class Dashboard extends Page
{
    protected function components(): iterable
    {
        return [Heading::make('Dashboard')];
    }
}
