<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Resources;

use BackedEnum;
use Closure;
use DateTime;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator as DoctrinePaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\Core\TypeCasts\DataCasterContract;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ApplyContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Crud\Contracts\HasFiltersContract;
use MoonShine\Crud\Contracts\HasQueryTagsContract;
use MoonShine\Crud\Exceptions\UnauthorizedException;
use MoonShine\Crud\QueryTags\QueryTag;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Applies\Filters\DoctrineFilterApply;
use MoonShine\Symfony\Exception\InvalidInputException;
use MoonShine\Symfony\Security\Auth;
use MoonShine\Symfony\TypeCast\DoctrineCaster;
use ReflectionClass;
use ReflectionEnum;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\DateRange;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * CRUD resource over a Doctrine ORM entity: list with pagination, sorting, search,
 * filters and query tags, plus create, update and delete.
 *
 * @template T of object
 *
 * @extends CrudResource<T>
 */
abstract class DoctrineResource extends CrudResource
{
    /** @var class-string<T> */
    protected string $entity;

    private EntityManagerInterface $entityManager;

    private ?QueryBuilder $queryBuilder = null;

    private Auth $auth;

    #[Required]
    public function setEntityManager(EntityManagerInterface $entityManager): void
    {
        $this->entityManager = $entityManager;
    }

    #[Required]
    public function setAuth(Auth $auth): void
    {
        $this->auth = $auth;
    }

    public function getEntityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    /** @return ClassMetadata<T> */
    public function getMetadata(): ClassMetadata
    {
        return $this->entityManager->getClassMetadata($this->entity);
    }

    /**
     * With `protected bool $withPolicy = true;` every ability is decided by Symfony voters, using the ability value
     * (viewAny, view, create, update, delete, massDelete, restore, forceDelete) as the attribute and the entity as the subject
     * (a new instance for create, massDelete and viewAny; null when the item is not found).
     * Symfony denies when all voters abstain, so a voter must decide every ability for the entity.
     */
    protected function isCan(Ability $ability): bool
    {
        if (! $this->isWithPolicy()) {
            return true;
        }

        $subject = \in_array($ability, [Ability::CREATE, Ability::MASS_DELETE, Ability::VIEW_ANY], true)
            ? $this->getDataInstance()
            : $this->getItem();

        return $this->auth->allows($ability->value, $subject);
    }

    /** The saved query state is per user; the hash keeps the PSR-16 reserved characters of identifiers (e-mails) out of the key */
    protected function getQueryCacheKeySuffix(): string
    {
        return '_user_' . hash('xxh128', $this->auth->getUser()?->getUserIdentifier() ?? 'guest');
    }

    public function getCaster(): DataCasterContract
    {
        return new DoctrineCaster($this->entity, $this->entityManager);
    }

    /** @return T */
    public function getDataInstance(): mixed
    {
        $constructor = (new ReflectionClass($this->entity))->getConstructor();

        // Entities with required constructor arguments are created without the constructor
        $entity = $constructor === null || $constructor->getNumberOfRequiredParameters() === 0
            ? new ($this->entity)()
            : $this->getMetadata()->newInstance();

        $metadata = $this->getMetadata();

        foreach ($metadata->getAssociationNames() as $name) {
            $property = $metadata->getReflectionProperty($name);

            if ($metadata->isCollectionValuedAssociation($name) && $property !== null && ! $property->isInitialized($entity)) {
                $property->setValue($entity, new ArrayCollection());
            }
        }

        return $entity;
    }

    /**
     * Options for a Select over an entity: `[identifier => label]`, read from the label property. The query runs
     * once per closure, however many times Select evaluates it (per render, per index row). The query alias is `o`.
     *
     * @param class-string $entity
     * @param null|Closure(QueryBuilder): mixed $modify alters the query, e.g. orderBy or a condition
     *
     * @return Closure(): array<int|string, string>
     */
    public function options(string $entity, string $labelProperty, ?Closure $modify = null): Closure
    {
        $options = null;

        return function () use (&$options, $entity, $labelProperty, $modify): array {
            if ($options !== null) {
                return $options;
            }

            $builder = $this->entityManager->createQueryBuilder()->select('o')->from($entity, 'o');

            if ($modify !== null) {
                $modify($builder);
            }

            $accessor = PropertyAccess::createPropertyAccessor();
            $metadata = $this->entityManager->getClassMetadata($entity);
            $options = [];

            foreach ($builder->getQuery()->getResult() as $item) {
                $options[$metadata->getIdentifierValues($item)[$metadata->getSingleIdentifierFieldName()]] = (string) $accessor->getValue($item, $labelProperty);
            }

            return $options;
        };
    }

    public function getSortColumn(): string
    {
        return $this->sortColumn ?: $this->getMetadata()->getSingleIdentifierFieldName();
    }

    public function flushState(): void
    {
        parent::flushState();

        $this->queryBuilder = null;
    }

    protected function search(): array
    {
        return [$this->getMetadata()->getSingleIdentifierFieldName()];
    }

    protected function modifyQueryBuilder(QueryBuilder $builder): QueryBuilder
    {
        return $builder;
    }

    /** Single-item lookups (findItem, massDelete) use this instead of modifyQueryBuilder: list conditions do not apply to one item, so override both for a scope common to the list and the item */
    protected function modifyItemQueryBuilder(QueryBuilder $builder): QueryBuilder
    {
        return $builder;
    }

    protected function createQueryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('e')->from($this->entity, 'e');
    }

    /**
     * A fresh query of the list scope (alias `e`) without search, filters or order: the source of relation field options.
     * It does not touch the state of newQuery().
     */
    public function newOptionsQuery(): QueryBuilder
    {
        return $this->modifyQueryBuilder($this->createQueryBuilder());
    }

    public function newQuery(): QueryBuilder
    {
        return $this->queryBuilder ??= $this->modifyQueryBuilder($this->createQueryBuilder());
    }

    public function getQuery(): QueryBuilder
    {
        $this
            ->withCache()
            ->withTags()
            ->withSearch($this->getSearchQueryKey())
            ->withFilters()
            ->withOrder()
            ->withCachedQueryParams();

        return $this->newQuery();
    }

    public function getItems(): iterable
    {
        if (! $this->isPaginationUsed()) {
            return $this->getQuery()->getQuery()->getResult();
        }

        $perPage = $this->getItemsPerPage();
        $page = max(1, $this->getPaginatorPage());
        $pageName = $this->getQueryParamName('page');

        $query = $this->getQuery()
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        $items = new DoctrinePaginator($query);

        return (new LengthAwarePaginator(
            iterator_to_array($items),
            \count($items),
            $perPage,
            $page,
            [
                'path' => $this->getCore()->getRequest()->getRequest()->getUri()->getPath(),
                'pageName' => $pageName,
            ],
        ))->appends($this->getQueryParams()->except($pageName)->toArray());
    }

    public function findItem(bool $orFail = false): ?DataWrapperContract
    {
        $id = $this->getItemID();

        // no setMaxResults(1): a fetch-joined collection would be cut
        $item = $id === null
            ? null
            : $this->modifyItemQueryBuilder($this->createQueryBuilder())
                ->andWhere('e.' . $this->getMetadata()->getSingleIdentifierFieldName() . ' = :moonshine_item_id')
                ->setParameter('moonshine_item_id', $id)
                ->getQuery()
                ->getOneOrNullResult();

        if ($item === null && $orFail) {
            throw new NotFoundHttpException();
        }

        return $item === null ? null : $this->getCaster()->cast($item);
    }

    /**
     * Hooks receive only the keys that passed the item query, not the raw request input.
     *
     * @throws UnauthorizedException when any found item may not be deleted; nothing is deleted then
     */
    public function massDelete(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $idField = $this->getMetadata()->getSingleIdentifierFieldName();
        $items = $this->modifyItemQueryBuilder($this->createQueryBuilder())
            ->andWhere("e.$idField IN (:moonshine_ids)")
            ->setParameter('moonshine_ids', $ids)
            ->getQuery()
            ->getResult();

        $current = $this->item;

        try {
            foreach ($items as $item) {
                if (! $this->setItem($item)->can(Ability::DELETE)) {
                    throw new UnauthorizedException();
                }
            }
        } finally {
            $this->setItem($current);
        }

        $keys = array_map(fn (object $item): int|string|null => $this->getCaster()->cast($item)->getKey(), $items);

        $this->beforeMassDeleting($keys);

        // either all selected items are deleted or none
        $this->entityManager->wrapInTransaction(function () use ($items): void {
            foreach ($items as $item) {
                $this->delete($this->getCaster()->cast($item));
            }
        });

        $this->afterMassDeleted($keys);
    }

    public function delete(DataWrapperContract $item, ?FieldsContract $fields = null): bool
    {
        $fields ??= $this->getFormFields()->onlyFields(withApplyWrappers: true);
        $fields->fill($item->toArray(), $item);

        $item = $this->beforeDeleting($item);

        $fields->each(static fn (FieldContract $field): mixed => $field->afterDestroy($item->getOriginal()));

        $this->entityManager->remove($item->getOriginal());
        $this->entityManager->flush();

        $this->afterDeleted($item);

        return true;
    }

    public function save(DataWrapperContract $item, ?FieldsContract $fields = null): DataWrapperContract
    {
        $fields ??= $this->getFormFields()->onlyFields(withApplyWrappers: true);
        $fields->fill($item->toArray(), $item);

        $isNew = ! $this->entityManager->contains($item->getOriginal());

        $fields->each(static fn (FieldContract $field): mixed => $field->beforeApply($item->getOriginal()));

        $item = $isNew ? $this->beforeCreating($item) : $this->beforeUpdating($item);

        $access = new EntityAccess($item->getOriginal(), $this);

        $fields->withoutOutside()->each(
            fn (FieldContract $field): mixed => $field->apply($this->fieldApply($field), $access),
        );

        // both flushes are one unit of work: a failing afterApply must not leave the first write behind
        $this->entityManager->wrapInTransaction(function () use ($item, $fields): void {
            $this->entityManager->persist($item->getOriginal());
            $this->entityManager->flush();

            $fields->each(static fn (FieldContract $field): mixed => $field->afterApply($item->getOriginal()));
            $this->entityManager->flush();
        });

        $this->isRecentlyCreated = $isNew;

        $item = $this->getCaster()->cast($item->getOriginal());
        $item = $isNew ? $this->afterCreated($item) : $this->afterUpdated($item);

        $this->setItem($item->getOriginal());

        return $item;
    }

    /** @return Closure(EntityAccess<T>): EntityAccess<T> */
    public function fieldApply(FieldContract $field): Closure
    {
        return static function (EntityAccess $item) use ($field): EntityAccess {
            if (! $field->hasRequestValue() && ! $field->getDefaultIfExists()) {
                return $item;
            }

            $item[$field->getColumn()] = $field->getRequestValue() !== false ? $field->getRequestValue() : null;

            return $item;
        };
    }

    /** Getter or public property first, then the mapped property itself */
    public function readValue(object $entity, string $column): mixed
    {
        $accessor = PropertyAccess::createPropertyAccessor();

        if ($accessor->isReadable($entity, $column)) {
            return $accessor->getValue($entity, $column);
        }

        $metadata = $this->getMetadata();

        return $metadata->hasField($column) ? $metadata->getFieldValue($entity, $column) : null;
    }

    /**
     * Setter or public property first, then the mapped property itself. A generated or already persisted
     * identifier is never written; an identifier without a generator is written once, on create.
     */
    public function writeValue(object $entity, string $column, mixed $value): void
    {
        $metadata = $this->getMetadata();

        // the ID form field sends an empty value on create and bypasses fieldApply
        if ($metadata->isIdentifier($column) && (
            $metadata->usesIdGenerator()
            || $this->entityManager->contains($entity)
            || $value === ''
            || $value === null
        )) {
            return;
        }

        if ($metadata->hasAssociation($column)) {
            $value = $this->castAssociation($column, $value);
        } elseif ($metadata->hasField($column)) {
            $value = $this->castValue($column, $value);
        }

        $accessor = PropertyAccess::createPropertyAccessor();

        if ($accessor->isWritable($entity, $column)) {
            $accessor->setValue($entity, $column, $value);

            return;
        }

        if ($metadata->hasField($column) || $metadata->hasAssociation($column)) {
            $metadata->setFieldValue($entity, $column, $metadata->isCollectionValuedAssociation($column) ? new ArrayCollection($value) : $value);
        }
    }

    /**
     * Identifiers from the form become managed entities. Collection-valued associations are written through the
     * adder and remover (addTag/removeTag) when the entity has them, else through the property.
     * An inverse-side OneToMany without adder and remover is not persisted: Doctrine writes the owning side only.
     *
     * @return object|list<object>|null
     *
     * @throws InvalidInputException when an identifier does not match an entity
     */
    protected function castAssociation(string $field, mixed $value): object|array|null
    {
        $metadata = $this->getMetadata();
        $target = $metadata->getAssociationTargetClass($field);

        if ($metadata->isSingleValuedAssociation($field)) {
            return $value === '' || $value === null || $value === false ? null : $this->findAssociated($target, $value);
        }

        $ids = match (true) {
            $value === '' || $value === null || $value === false => [],
            \is_array($value) => array_values(array_filter($value, static fn (mixed $id): bool => $id !== '' && $id !== null)),
            default => [$value],
        };

        return array_map(fn (mixed $id): object => $this->findAssociated($target, $id), $ids);
    }

    /** @param class-string $class */
    private function findAssociated(string $class, mixed $id): object
    {
        $entity = \is_scalar($id) ? $this->entityManager->find($class, $id) : null;

        return $entity ?? throw new InvalidInputException(\sprintf('Unknown identifier "%s".', \is_scalar($id) ? $id : get_debug_type($id)));
    }

    /**
     * Form values arrive as strings; the type, nullability and enum class come from the field mapping.
     * An empty value becomes null on a nullable column, false on a boolean and '' on a string column.
     *
     * @throws InvalidInputException when the value cannot be converted
     */
    protected function castValue(string $field, mixed $value): mixed
    {
        $mapping = $this->getMetadata()->getFieldMapping($field);
        $type = $mapping->type;

        if ($value === '' || $value === null) {
            return match (true) {
                $mapping->nullable === true => null,
                $type === 'boolean' => false,
                \in_array($type, ['string', 'text', 'ascii_string', 'guid'], true) => '',
                default => throw new InvalidInputException(\sprintf('The "%s" value is required.', $field)),
            };
        }

        if (isset($mapping->enumType)) {
            return \is_array($value)
                ? array_map(fn (mixed $item): mixed => $this->castEnum($mapping->enumType, $item), $value)
                : $this->castEnum($mapping->enumType, $value);
        }

        if (! \is_scalar($value)) {
            return $value;
        }

        return match ($type) {
            'integer', 'smallint' => filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : $this->invalid($value),
            'bigint' => $this->bigint($value),
            'decimal' => is_numeric($value) ? (string) $value : $this->invalid($value),
            'float' => is_numeric($value) ? (float) $value : $this->invalid($value),
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'date_immutable', 'datetime_immutable', 'datetimetz_immutable', 'time_immutable' => $this->date(DateTimeImmutable::class, (string) $value),
            'date', 'datetime', 'datetimetz', 'time' => $this->date(DateTime::class, (string) $value),
            default => $value,
        };
    }

    /** @param class-string<BackedEnum> $enum */
    private function castEnum(string $enum, mixed $value): BackedEnum
    {
        if ($value instanceof $enum) {
            return $value;
        }

        $integerBacked = (string) (new ReflectionEnum($enum))->getBackingType() === 'int';

        $case = match (true) {
            ! \is_scalar($value) => null,
            $integerBacked => filter_var($value, FILTER_VALIDATE_INT) === false ? null : $enum::tryFrom((int) $value),
            default => $enum::tryFrom((string) $value),
        };

        return $case ?? throw new InvalidInputException(\sprintf('Invalid value "%s".', \is_scalar($value) ? $value : get_debug_type($value)));
    }

    private function bigint(int|float|string|bool $value): int|string
    {
        if (filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        // digits beyond PHP_INT_MAX stay a string, which is how Doctrine hydrates bigint
        return preg_match('/^[+-]?\d+$/', (string) $value) === 1 ? (string) $value : $this->invalid($value);
    }

    private function invalid(int|float|string|bool $value): never
    {
        throw new InvalidInputException(\sprintf('Invalid number "%s".', $value));
    }

    /** @param class-string<DateTime|DateTimeImmutable> $class */
    private function date(string $class, string $value): DateTime|DateTimeImmutable
    {
        try {
            return new $class($value);
        } catch (\Exception) {
            throw new InvalidInputException(\sprintf('Invalid date "%s".', $value));
        }
    }

    protected function withTags(): static
    {
        $page = $this->getIndexPage();

        if (! $page instanceof HasQueryTagsContract || ! $page->hasQueryTags()) {
            return $this;
        }

        foreach ($page->getQueryTags() as $tag) {
            if ($tag instanceof QueryTag && $tag->isActive()) {
                $tag->apply($this->newQuery());

                break;
            }
        }

        return $this;
    }

    protected function resolveSearch(string $terms, ?iterable $fullTextColumns = null): static
    {
        $metadata = $this->getMetadata();
        $builder = $this->newQuery();
        $conditions = [];
        // LIKE is case-sensitive only on PostgreSQL, and its LOWER() handles Unicode
        $caseInsensitive = $this->entityManager->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform;

        foreach ($this->getSearchColumns() as $column) {
            // Only mapped fields: the column name goes into DQL
            if (! $metadata->hasField($column)) {
                continue;
            }

            $conditions[] = $caseInsensitive
                ? $builder->expr()->like("LOWER(CONCAT(e.$column, ''))", ':moonshine_search')
                : $builder->expr()->like("CONCAT(e.$column, '')", ':moonshine_search');
        }

        if ($conditions !== []) {
            $builder
                ->andWhere($builder->expr()->orX(...$conditions))
                ->setParameter('moonshine_search', '%' . ($caseInsensitive ? mb_strtolower($terms) : $terms) . '%');
        }

        return $this;
    }

    /** Unparsable dates are dropped: the Date and DateRange fields throw while rendering them, and no filter can use them */
    public function getFilterParams(): array
    {
        $params = parent::getFilterParams();
        $page = $this->getIndexPage();

        if ($params === [] || ! $page instanceof HasFiltersContract) {
            return $params;
        }

        foreach ($page->getFilters()->onlyFields() as $filter) {
            $column = $filter->getColumn();

            if ($filter instanceof DateRange && \is_array($params[$column] ?? null)) {
                foreach ([$filter->getFromField(), $filter->getToField()] as $key) {
                    if (isset($params[$column][$key]) && DoctrineFilterApply::date($params[$column][$key]) === null) {
                        unset($params[$column][$key]);
                    }
                }
            } elseif ($filter instanceof Date && isset($params[$column]) && DoctrineFilterApply::date($params[$column]) === null) {
                unset($params[$column]);
            }
        }

        return $params;
    }

    protected function withFilters(): static
    {
        $filters = $this->prepareFilters();

        if ($filters === null) {
            return $this;
        }

        $metadata = $this->getMetadata();

        $filters->each(function (FieldContract $filter) use ($metadata): void {
            if ($this->isSaveQueryState()) {
                $filter->onRequestValue(
                    static fn (mixed $value): mixed => $value === false ? $filter->getValue() : $value,
                );
            }

            if ($filter->getRequestValue() === false) {
                return;
            }

            $filterApply = $filter->getApplyClass('filters', self::class);

            // equality for a scalar, IN for a non-empty array (MEMBER OF for associations); unmapped columns are ignored
            $default = function (QueryBuilder $builder) use ($filter, $metadata): QueryBuilder {
                $column = $filter->getColumn();
                $value = $filter->getRequestValue();

                if ($value === [] || (! \is_array($value) && ! \is_scalar($value))) {
                    return $builder;
                }

                if ($metadata->hasAssociation($column)) {
                    return DoctrineFilterApply::association($builder, $column, $value);
                }

                if (! $metadata->hasField($column)) {
                    return $builder;
                }

                $parameter = 'moonshine_filter_' . $builder->getParameters()->count();

                return $builder
                    ->andWhere(\is_array($value) ? "e.$column IN (:$parameter)" : "e.$column = :$parameter")
                    ->setParameter($parameter, $value);
            };

            if ($filterApply instanceof ApplyContract) {
                $filter->onApply($filterApply->apply($filter));
            } elseif (! $filter->hasOnApply()) {
                $filter->onApply($default);
            }

            $filter->apply($default, $this->newQuery());
        });

        return $this;
    }

    protected function withOrder(): static
    {
        [$column, $direction, $callback] = $this->prepareOrder();

        return $this->resolveOrder($column, $direction, $callback);
    }

    /** @param 'asc'|'desc' $direction */
    protected function resolveOrder(string $column, string $direction, ?Closure $callback): static
    {
        if ($callback instanceof Closure) {
            $callback($this->newQuery(), $column, $direction);
        } elseif ($this->getMetadata()->hasField($column)) {
            $this->newQuery()->orderBy("e.$column", $direction);
        }

        return $this;
    }
}
