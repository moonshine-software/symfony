<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;

/** Equality with the submitted value; a boolean column receives a real boolean */
class CheckboxDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $property = self::property($builder, $field->getColumn());
            $value = $field->getRequestValue();

            if ($property === null || ! \is_scalar($value)) {
                return $builder;
            }

            if (self::fieldType($builder, $field->getColumn()) === 'boolean') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }

            return $builder->andWhere("$property = " . self::bind($builder, $value));
        };
    }
}
