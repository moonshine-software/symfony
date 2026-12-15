<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;

/** Matches the whole day of the submitted date */
class DateDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $property = self::property($builder, $field->getColumn());
            $day = self::date($field->getRequestValue())?->setTime(0, 0);

            if ($property === null || $day === null) {
                return $builder;
            }

            return $builder->andWhere(\sprintf(
                '%s >= %s AND %s < %s',
                $property,
                self::bindDate($builder, $field->getColumn(), $day),
                $property,
                self::bindDate($builder, $field->getColumn(), $day->modify('+1 day')),
            ));
        };
    }
}
