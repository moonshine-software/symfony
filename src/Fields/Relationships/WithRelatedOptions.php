<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Fields\Relationships;

use Closure;
use Illuminate\Support\Arr;
use LogicException;
use MoonShine\Symfony\Resources\DoctrineResource;
use MoonShine\UI\Fields\Select;
use Symfony\Component\PropertyAccess\PropertyAccess;

/**
 * Options of a Select field come from the entities of a DoctrineResource: the key is the identifier,
 * the label is the formatted value or the property named by the resource's getColumn().
 */
trait WithRelatedOptions
{
    /** @var class-string<DoctrineResource>|null */
    protected ?string $relatedResource = null;

    /** @var (Closure(object, static): mixed)|null */
    protected ?Closure $optionLabel = null;

    protected ?string $asyncSearchColumn = null;

    protected int $asyncSearchLimit = 15;

    /**
     * @param (Closure(object, static): mixed)|null $formatted label of an option for an entity
     * @param class-string<DoctrineResource>|null $resource
     */
    public function __construct(
        Closure|string|null $label = null,
        ?string $column = null,
        ?Closure $formatted = null,
        ?string $resource = null,
    ) {
        // the formatted callback is not passed on: it would also format the identifier the field holds as its value
        parent::__construct($label, $column);

        $this->optionLabel = $formatted;
        $this->relatedResource = $resource;

        // the options of every clone of the field (one per index row) are queried once
        $options = null;

        $this->options(static function (Select $field) use (&$options): array {
            if ($field->isAsync()) {
                return $field->loadRelatedOptions();
            }

            return $options ??= $field->loadRelatedOptions();
        });
    }

    public function getRelatedResource(): DoctrineResource
    {
        if ($this->relatedResource === null) {
            throw new LogicException(\sprintf('%s "%s" needs a resource: %s::make(label, column, resource: SomeResource::class).', static::class, $this->getColumn(), static::class));
        }

        $resource = $this->getCore()->getContainer($this->relatedResource);

        if (! $resource instanceof DoctrineResource) {
            throw new LogicException(\sprintf('"%s" of %s "%s" must be a %s.', $this->relatedResource, static::class, $this->getColumn(), DoctrineResource::class));
        }

        return $resource;
    }

    /**
     * Options are searched by the async-search endpoint: the field renders only its selected values.
     *
     * @param string|null $column searched property of the related entity, getColumn() of the related resource by default
     */
    public function asyncSearch(?string $column = null, int $limit = 15): static
    {
        $this->asyncSearchColumn = $column;
        $this->asyncSearchLimit = max(1, $limit);

        return $this->async(static function (Select $field): string {
            $core = $field->getCore();
            $crudRequest = $core->getCrudRequest();

            return $core->getRouter()->getEndpoints()->withRelation(
                'async-search',
                resourceItem: $crudRequest->getItemID(),
                relation: $field->getColumn(),
                resourceUri: $field->getNowOnResource()?->getUriKey() ?? $crudRequest->getResourceUri(),
            );
        });
    }

    public function getAsyncSearchColumn(): ?string
    {
        return $this->asyncSearchColumn;
    }

    public function getAsyncSearchLimit(): int
    {
        return $this->asyncSearchLimit;
    }

    /** Label of an option for an entity of the related resource */
    public function getOptionLabel(object $entity): string
    {
        $label = $this->optionLabel !== null
            ? ($this->optionLabel)($entity, $this)
            : PropertyAccess::createPropertyAccessor()->getValue($entity, $this->getRelatedResource()->getColumn());

        return \is_scalar($label) || $label instanceof \Stringable ? (string) $label : '';
    }

    protected function prepareBeforeRender(): void
    {
        parent::prepareBeforeRender();

        if ($this->isAsync()) {
            // the endpoint excludes the values already selected in the form
            $this->asyncSettings([
                'selectedValuesKey' => 'value',
                'withAllFields' => true,
            ]);
        }
    }

    /**
     * With async search only the selected values are options, the rest is loaded by the search endpoint.
     *
     * @return array<int|string, string>
     */
    protected function loadRelatedOptions(): array
    {
        $resource = $this->getRelatedResource();
        $metadata = $resource->getMetadata();
        $idField = $metadata->getSingleIdentifierFieldName();
        $builder = $resource->newOptionsQuery();

        if ($this->isAsync()) {
            $selected = array_values(array_filter(
                Arr::wrap($this->getValue()),
                static fn (mixed $id): bool => \is_scalar($id) && $id !== '',
            ));

            if ($selected === []) {
                return [];
            }

            $builder->andWhere("e.$idField IN (:moonshine_selected)")->setParameter('moonshine_selected', $selected);
        }

        $options = [];

        foreach ($builder->getQuery()->getResult() as $entity) {
            $options[$metadata->getIdentifierValues($entity)[$idField]] = $this->getOptionLabel($entity);
        }

        return $options;
    }
}
