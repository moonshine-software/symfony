<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Resources;

use ArrayAccess;

/**
 * What MoonShine fields receive on apply: data_set() and array writes go to the entity
 * through DoctrineResource::writeValue(), so setters and Doctrine types are respected.
 *
 * @template T of object
 *
 * @implements ArrayAccess<string, mixed>
 */
final readonly class EntityAccess implements ArrayAccess
{
    /**
     * @param T $entity
     * @param DoctrineResource<T> $resource
     */
    public function __construct(
        private object $entity,
        private DoctrineResource $resource,
    ) {
    }

    /** @return T */
    public function getEntity(): object
    {
        return $this->entity;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->resource->readValue($this->entity, (string) $offset) !== null;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->resource->readValue($this->entity, (string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->resource->writeValue($this->entity, (string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->resource->writeValue($this->entity, (string) $offset, null);
    }

    public function __get(string $name): mixed
    {
        return $this->offsetGet($name);
    }

    public function __set(string $name, mixed $value): void
    {
        $this->offsetSet($name, $value);
    }
}
