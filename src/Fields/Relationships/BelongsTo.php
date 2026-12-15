<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Fields\Relationships;

use MoonShine\UI\Fields\Select;

/**
 * Single-valued association (ManyToOne, OneToOne) as a Select over the entities of a DoctrineResource.
 */
class BelongsTo extends Select
{
    use WithRelatedOptions;
}
