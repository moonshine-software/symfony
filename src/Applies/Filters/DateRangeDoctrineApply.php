<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\UI\Contracts\RangeFieldContract;

/**
 * A date-only field includes the whole last day (to < the next day at 00:00);
 * a datetime-local field compares the submitted moments as they are.
 */
class DateRangeDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $column = $field->getColumn();
            $property = self::property($builder, $column);
            $values = $field->getRequestValue();

            if ($property === null || ! \is_array($values) || ! $field instanceof RangeFieldContract) {
                return $builder;
            }

            $withTime = $field->getAttribute('type') === 'datetime-local';

            $from = self::date($values[$field->getFromField()] ?? null);
            $to = self::date($values[$field->getToField()] ?? null);

            if ($from !== null) {
                $builder->andWhere("$property >= " . self::bindDate($builder, $column, $withTime ? $from : $from->setTime(0, 0)));
            }

            if ($to !== null) {
                $builder->andWhere($withTime
                    ? "$property <= " . self::bindDate($builder, $column, $to)
                    : "$property < " . self::bindDate($builder, $column, $to->setTime(0, 0)->modify('+1 day')));
            }

            return $builder;
        };
    }
}
