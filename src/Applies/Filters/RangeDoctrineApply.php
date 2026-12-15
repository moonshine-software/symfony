<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\UI\Contracts\RangeFieldContract;

/** Inclusive bounds; an empty bound is skipped, zero is a bound */
class RangeDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $property = self::property($builder, $field->getColumn());
            $values = $field->getRequestValue();

            if ($property === null || ! \is_array($values) || ! $field instanceof RangeFieldContract) {
                return $builder;
            }

            foreach ([$field->getFromField() => '>=', $field->getToField() => '<='] as $key => $operator) {
                $value = $values[$key] ?? null;

                if (\is_scalar($value) && $value !== '') {
                    $builder->andWhere("$property $operator " . self::bind($builder, is_numeric($value) ? $value + 0 : $value));
                }
            }

            return $builder;
        };
    }
}
