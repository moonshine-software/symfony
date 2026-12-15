<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Applies\Filters;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use MoonShine\Contracts\UI\ApplyContract;
use MoonShine\Contracts\UI\FieldContract;

/**
 * Filter applies work on the root entity of the query and touch mapped fields only:
 * the column name goes into DQL, values are always bound as parameters.
 *
 * @implements ApplyContract<FieldContract, QueryBuilder>
 */
abstract class DoctrineFilterApply implements ApplyContract
{
    /** The alias-qualified property, or null when the root entity has no mapped field with this name */
    protected static function property(QueryBuilder $builder, string $column): ?string
    {
        $metadata = self::metadata($builder);

        return $metadata?->hasField($column) ? $builder->getRootAliases()[0] . '.' . $column : null;
    }

    /**
     * Condition for a single-valued association (= or IN on the identifier) or a collection-valued one
     * (MEMBER OF, an OR of them for an array); the builder is returned unchanged for any other column.
     */
    public static function association(QueryBuilder $builder, string $column, mixed $value): QueryBuilder
    {
        $metadata = self::metadata($builder);
        $values = array_values(array_filter((array) $value, static fn (mixed $item): bool => \is_scalar($item) && $item !== ''));

        if ($metadata === null || ! $metadata->hasAssociation($column) || $values === []) {
            return $builder;
        }

        $property = $builder->getRootAliases()[0] . '.' . $column;

        if ($metadata->isSingleValuedAssociation($column)) {
            return $builder->andWhere("$property IN (" . self::bind($builder, $values) . ')');
        }

        $conditions = array_map(static fn (mixed $item): string => self::bind($builder, $item) . " MEMBER OF $property", $values);

        return $builder->andWhere($builder->expr()->orX(...$conditions));
    }

    protected static function fieldType(QueryBuilder $builder, string $column): ?string
    {
        return self::metadata($builder)?->getTypeOfField($column);
    }

    /** Binds the value to a parameter with a name that is unique within the query and returns its placeholder */
    protected static function bind(QueryBuilder $builder, mixed $value): string
    {
        $name = 'moonshine_filter_' . $builder->getParameters()->count();
        $builder->setParameter($name, $value);

        return ':' . $name;
    }

    /** LIKE is case-sensitive only on PostgreSQL, and its LOWER() handles Unicode */
    protected static function isCaseSensitiveLike(QueryBuilder $builder): bool
    {
        return $builder->getEntityManager()->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform;
    }

    /** Unparsable values are ignored, so a garbage query string never breaks the list; only string input is accepted */
    public static function date(mixed $value): ?DateTimeImmutable
    {
        if (! \is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /** A date column is bound with its own Doctrine type, so a DATE column compares as Y-m-d and not as a datetime string */
    protected static function bindDate(QueryBuilder $builder, string $column, DateTimeImmutable $date): string
    {
        $type = self::fieldType($builder, $column);
        $name = 'moonshine_filter_' . $builder->getParameters()->count();
        $builder->setParameter($name, $date, \in_array($type, self::DATE_TYPES, true) ? $type : Types::DATETIME_IMMUTABLE);

        return ':' . $name;
    }

    private const array DATE_TYPES = [
        Types::DATE_MUTABLE, Types::DATE_IMMUTABLE,
        Types::DATETIME_MUTABLE, Types::DATETIME_IMMUTABLE,
        Types::DATETIMETZ_MUTABLE, Types::DATETIMETZ_IMMUTABLE,
    ];

    private static function metadata(QueryBuilder $builder): ?ClassMetadata
    {
        $entity = $builder->getRootEntities()[0] ?? null;

        return $entity === null || ! isset($builder->getRootAliases()[0])
            ? null
            : $builder->getEntityManager()->getClassMetadata($entity);
    }
}
