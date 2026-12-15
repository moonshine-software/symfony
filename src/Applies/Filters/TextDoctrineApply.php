<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use Closure;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\FieldContract;

/** Substring match for Text and Textarea filters */
class TextDoctrineApply extends DoctrineFilterApply
{
    public function apply(FieldContract $field): Closure
    {
        return static function (QueryBuilder $builder) use ($field): QueryBuilder {
            $property = self::property($builder, $field->getColumn());
            $value = $field->getRequestValue();

            if ($property === null || ! \is_scalar($value)) {
                return $builder;
            }

            $caseSensitive = self::isCaseSensitiveLike($builder);
            $term = '%' . ($caseSensitive ? mb_strtolower((string) $value) : $value) . '%';
            $expression = $caseSensitive ? "LOWER(CONCAT($property, ''))" : "CONCAT($property, '')";

            return $builder->andWhere($builder->expr()->like($expression, self::bind($builder, $term)));
        };
    }
}
