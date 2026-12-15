<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\DependencyInjection\RequestContract;
use MoonShine\Support\Enums\Ability;
use MoonShine\Symfony\Fields\Relationships\BelongsTo;
use MoonShine\Symfony\Fields\Relationships\BelongsToMany;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Options for BelongsTo and BelongsToMany fields with asyncSearch(): a list of `{label, value, properties}`.
 * The request carries the search term (`query`), the paging offset (`offset`) and the form inputs;
 * values already selected under the field column are left out.
 */
#[AsController]
#[Route('/async-search/{pageUri}/{resourceUri?}/{resourceItem?}', name: 'moonshine.async-search', methods: ['GET'])]
final class AsyncSearchController extends MoonShineController
{
    public function __invoke(CrudRequestContract $crudRequest, RequestContract $request): Response
    {
        if ($denied = $this->authorizeResourcePage($crudRequest)) {
            return $denied;
        }

        $column = (string) $request->getScalar('_relation');
        $field = $this->core
            ->getFieldsCollection($crudRequest->getPage()->getComponents()->onlyFields()->all())
            ->withoutWrappers()
            ->findByColumn($column);

        if (! ($field instanceof BelongsTo || $field instanceof BelongsToMany) || ! $field->isAsync()) {
            return new JsonResponse([]);
        }

        $related = $field->getRelatedResource();

        if (! $related->can(Ability::VIEW_ANY)) {
            return new JsonResponse([]);
        }

        $metadata = $related->getMetadata();
        $idField = $metadata->getSingleIdentifierFieldName();
        $builder = $related->newOptionsQuery();
        $searchColumn = $field->getAsyncSearchColumn() ?? $related->getColumn();
        $term = (string) $request->getScalar('query');

        // only mapped properties: the name goes into DQL
        if ($term !== '' && $metadata->hasField($searchColumn)) {
            // LIKE is case-sensitive only on PostgreSQL, and its LOWER() handles Unicode
            $caseInsensitive = $related->getEntityManager()->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform;

            $builder
                ->andWhere($builder->expr()->like($caseInsensitive ? "LOWER(CONCAT(e.$searchColumn, ''))" : "CONCAT(e.$searchColumn, '')", ':moonshine_search'))
                ->setParameter('moonshine_search', '%' . ($caseInsensitive ? mb_strtolower($term) : $term) . '%');
        }

        $selected = $this->selectedIds($request->get($column));

        if ($selected !== []) {
            $builder->andWhere("e.$idField NOT IN (:moonshine_selected)")->setParameter('moonshine_selected', $selected);
        }

        // a stable order keeps offset paging consistent unless the resource scope orders the list
        if ($builder->getDQLPart('orderBy') === []) {
            $builder->orderBy("e.$idField");
        }

        $offset = filter_var($request->get('offset'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'default' => 0]]);

        $builder->setFirstResult($offset)->setMaxResults($field->getAsyncSearchLimit());

        $options = [];

        foreach ($builder->getQuery()->getResult() as $entity) {
            $options[] = [
                'label' => $field->getOptionLabel($entity),
                'value' => (string) $metadata->getIdentifierValues($entity)[$idField],
                'properties' => [],
            ];
        }

        return new JsonResponse($options);
    }

    /** @return list<int|string> */
    private function selectedIds(mixed $value): array
    {
        $values = \is_array($value) ? $value : explode(',', \is_string($value) ? $value : '');

        return array_values(array_filter($values, static fn (mixed $id): bool => (\is_string($id) || \is_int($id)) && $id !== ''));
    }
}
