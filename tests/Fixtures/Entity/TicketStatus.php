<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Fixtures\Entity;

enum TicketStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
