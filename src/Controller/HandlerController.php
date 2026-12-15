<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Core\Exceptions\ResourceException;
use MoonShine\Crud\Contracts\HasHandlersContract;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\Enums\Ability;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Runs a handler (import, export, ...) declared on the index page of a resource.
 * POST carries uploaded files for import handlers; an unknown handler redirects to the resource.
 */
#[AsController]
final class HandlerController extends MoonShineController
{
    #[Route('/%moonshine.resource_prefix%/{resourceUri}/{handlerUri}/handler', name: 'moonshine.handler', methods: ['GET', 'POST'])]
    public function __invoke(string $handlerUri, CrudRequestContract $crudRequest): Response
    {
        $resource = $crudRequest->getResource();

        if ($resource === null) {
            return $this->resourceNotFound();
        }

        $page = $resource->getIndexPage();

        if (! $page instanceof HasHandlersContract) {
            throw new NotFoundHttpException(ResourceException::handlerContractRequired()->getMessage());
        }

        // Handlers are listed on the index page, so they need the same access to it
        if ($resource instanceof CrudResource && ! $resource->can(Ability::VIEW_ANY)) {
            return $this->accessDenied();
        }

        $handler = $page->getHandlers()->findByUri($handlerUri);

        return $handler?->handle() ?? new RedirectResponse($resource->getUrl());
    }
}
