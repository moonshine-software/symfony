<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\UI\Fields\Select;

/** Equality for a single Select, IN for a multiple one (an array or a comma-separated string) */
class SelectDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $property = self::property($builder, $field->getColumn());
            $value = $field->getRequestValue();

            if (\is_string($value) && $field instanceof Select && $field->isMultiple()) {
                $value = explode(',', $value);
            }

            if ($property === null) {
                return self::association($builder, $field->getColumn(), $value);
            }

            if (\is_array($value)) {
                $value = array_values(array_filter($value, static fn (mixed $item): bool => \is_scalar($item) && $item !== ''));

                return $value === [] ? $builder : $builder->andWhere("$property IN (" . self::bind($builder, $value) . ')');
            }

            return \is_scalar($value) && $value !== ''
                ? $builder->andWhere("$property = " . self::bind($builder, $value))
                : $builder;
        };
    }
}
