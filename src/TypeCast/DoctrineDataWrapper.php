<?php

declare(strict_types=1);

namespace MoonShine\Symfony\TypeCast;

use BackedEnum;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use Stringable;

/**
 * @template T of object
 *
 * @implements DataWrapperContract<T>
 */
final readonly class DoctrineDataWrapper implements DataWrapperContract
{
    /**
     * @param T $entity
     * @param ClassMetadata<T> $metadata
     */
    public function __construct(
        private object $entity,
        private ClassMetadata $metadata,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return T */
    public function getOriginal(): object
    {
        return $this->entity;
    }

    public function getKey(): int|string|null
    {
        return $this->keyOf($this->entity, $this->metadata);
    }

    /** @return array<string, mixed> mapped fields; associations as the identifier (single-valued) or a list of identifiers (collection-valued), never as entities */
    public function toArray(): array
    {
        $data = [];

        foreach ($this->metadata->getFieldNames() as $field) {
            $value = $this->metadata->getFieldValue($this->entity, $field);
            $data[$field] = \is_array($value) ? array_map($this->scalar(...), $value) : $this->scalar($value);
        }

        foreach ($this->metadata->getAssociationNames() as $name) {
            $value = $this->metadata->getFieldValue($this->entity, $name);
            $target = $this->entityManager->getClassMetadata($this->metadata->getAssociationTargetClass($name));

            $data[$name] = match (true) {
                $this->metadata->isSingleValuedAssociation($name) => \is_object($value) ? $this->keyOf($value, $target) : null,
                default => array_values(array_map(
                    fn (object $related): int|string|null => $this->keyOf($related, $target),
                    $value instanceof Collection ? $value->toArray() : (array) $value,
                )),
            };
        }

        return $data;
    }

    /** @param ClassMetadata<object> $metadata */
    private function keyOf(object $entity, ClassMetadata $metadata): int|string|null
    {
        $id = array_map($this->scalar(...), $metadata->getIdentifierValues($entity));

        // shortcut: composite keys are joined, MoonShine routes expect a scalar key
        return $id === [] ? null : (\count($id) === 1 ? reset($id) : implode('-', $id));
    }

    /** Backed enums become their value and Stringable identifiers (UUID, ULID) their string form */
    private function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            default => $value,
        };
    }
}
