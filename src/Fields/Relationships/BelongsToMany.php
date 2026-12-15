<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Fields\Relationships;

use Closure;
use MoonShine\UI\Fields\Select;

/**
 * Collection-valued association (ManyToMany without pivot columns) as a multiple Select over the entities of a DoctrineResource.
 */
class BelongsToMany extends Select
{
    use WithRelatedOptions {
        __construct as private constructWithOptions;
    }

    public function __construct(
        Closure|string|null $label = null,
        ?string $column = null,
        ?Closure $formatted = null,
        ?string $resource = null,
    ) {
        $this->constructWithOptions($label, $column, $formatted, $resource);

        $this->multiple();
    }

    /** A browser sends nothing when every option is deselected, so an absent value empties the collection */
    protected function resolveOnApply(): ?Closure
    {
        return function (mixed $item): mixed {
            $value = $this->getRequestValue();

            data_set($item, $this->getColumn(), $value === false ? [] : $value);

            return $item;
        };
    }
}
