<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Validation;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\QuoteStrategy;
use Illuminate\Validation\PresenceVerifierInterface;
use LogicException;

/**
 * Backs the "unique:" and "exists:" rules of illuminate/validation with the Doctrine connection.
 * The table is a table name ("unique:item,subject") or a mapped entity class (Rule::unique(Item::class, 'subject'));
 * for an entity class field names are mapped to column names, other names are used as column names as they are.
 */
final class DoctrinePresenceVerifier implements PresenceVerifierInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = []): int
    {
        [$table, $metadata] = $this->table((string) $collection);

        $where = [$this->column($metadata, (string) $column) . ' = ?'];
        $params = [self::value($value)];

        if ($excludeId !== null && $excludeId !== 'NULL') {
            $where[] = $this->column($metadata, $idColumn ?: 'id') . ' <> ?';
            $params[] = self::value($excludeId);
        }

        $this->conditions($metadata, $extra, $where, $params);

        return $this->count('COUNT(*)', $table, $where, $params);
    }

    public function getMultiCount($collection, $column, array $values, array $extra = []): int
    {
        if ($values === []) {
            return 0;
        }

        [$table, $metadata] = $this->table((string) $collection);

        $quoted = $this->column($metadata, (string) $column);
        $where = [$quoted . ' IN (' . implode(', ', array_fill(0, \count($values), '?')) . ')'];
        $params = array_map(self::value(...), array_values($values));

        $this->conditions($metadata, $extra, $where, $params);

        return $this->count('COUNT(DISTINCT ' . $quoted . ')', $table, $where, $params);
    }

    /** The connection is the one of the entity manager: there is nothing to switch */
    public function setConnection($connection): void
    {
    }

    /** @return array{string, ClassMetadata|null} quoted table name and the entity metadata when the table is an entity class */
    private function table(string $collection): array
    {
        $connection = $this->connection();

        if (class_exists($collection) && ! $this->entityManager->getMetadataFactory()->isTransient($collection)) {
            $metadata = $this->entityManager->getClassMetadata($collection);

            // The quote strategy quotes exactly what the schema tool quoted: an unquoted "Item" is the table "item" on PostgreSQL
            return [$this->quoteStrategy()->getTableName($metadata, $connection->getDatabasePlatform()), $metadata];
        }

        return [$connection->quoteSingleIdentifier($collection), null];
    }

    private function column(?ClassMetadata $metadata, string $name): string
    {
        if ($metadata?->hasField($name)) {
            return $this->quoteStrategy()->getColumnName($name, $metadata, $this->connection()->getDatabasePlatform());
        }

        return $this->connection()->quoteSingleIdentifier($name);
    }

    /**
     * Extra conditions as Laravel passes them: column => value, 'NULL', 'NOT_NULL' or '!value'.
     * shortcut: closure conditions (Rule::unique()->where(fn ...)) receive a Laravel query builder and are not supported, use column => value pairs.
     *
     * @param array<array-key, mixed> $extra
     * @param list<string> $where
     * @param list<mixed> $params
     */
    private function conditions(?ClassMetadata $metadata, array $extra, array &$where, array &$params): void
    {
        foreach ($extra as $column => $condition) {
            if ($condition instanceof Closure) {
                throw new LogicException('Closure conditions of "unique" and "exists" are not supported: use column => value pairs.');
            }

            $quoted = $this->column($metadata, (string) $column);

            if ($condition === 'NULL') {
                $where[] = $quoted . ' IS NULL';
            } elseif ($condition === 'NOT_NULL') {
                $where[] = $quoted . ' IS NOT NULL';
            } elseif (\is_string($condition) && str_starts_with($condition, '!')) {
                $where[] = $quoted . ' <> ?';
                $params[] = mb_substr($condition, 1);
            } else {
                $where[] = $quoted . ' = ?';
                $params[] = self::value($condition);
            }
        }
    }

    /**
     * @param list<string> $where
     * @param list<mixed> $params
     */
    private function count(string $expression, string $table, array $where, array $params): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT ' . $expression . ' FROM ' . $table . ' WHERE ' . implode(' AND ', $where),
            $params,
        );
    }

    private static function value(mixed $value): mixed
    {
        return \is_bool($value) ? (int) $value : $value;
    }

    private function quoteStrategy(): QuoteStrategy
    {
        return $this->entityManager->getConfiguration()->getQuoteStrategy();
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
