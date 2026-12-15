<?php

declare(strict_types=1);

namespace MoonShine\Symfony\TypeCast;

use Doctrine\ORM\EntityManagerInterface;
use Illuminate\Contracts\Pagination\Paginator;
use MoonShine\Contracts\Core\Paginator\PaginatorContract;
use MoonShine\Contracts\Core\TypeCasts\DataCasterContract;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Core\TypeCasts\MixedDataWrapper;
use MoonShine\Crud\TypeCasts\PaginatorCaster;

/**
 * @template T of object
 *
 * @implements DataCasterContract<T>
 */
final readonly class DoctrineCaster implements DataCasterContract
{
    public function __construct(
        /** @var class-string<T> */
        private string $class,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @return class-string<T> */
    public function getClass(): string
    {
        return $this->class;
    }

    public function cast(mixed $data): DataWrapperContract
    {
        $metadata = $this->entityManager->getClassMetadata($this->class);

        // MoonShine casts raw arrays too, e.g. filter values
        if (\is_array($data)) {
            return new MixedDataWrapper($data, $data[$metadata->getSingleIdentifierFieldName()] ?? null);
        }

        return new DoctrineDataWrapper($data, $metadata, $this->entityManager);
    }

    public function paginatorCast(mixed $data): ?PaginatorContract
    {
        if (! $data instanceof Paginator) {
            return null;
        }

        return (new PaginatorCaster($data->toArray(), $data->items(), $data->getPageName()))->cast();
    }
}
