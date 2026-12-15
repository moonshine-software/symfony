<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\DependencyInjection\RequestContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Crud\Exceptions\UnauthorizedException;
use MoonShine\Crud\JsonResponse;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\Enums\ToastType;
use MoonShine\UI\Enums\HtmlMode;
use MoonShine\Symfony\Validation\FormValidator;
use Symfony\Component\HttpFoundation\JsonResponse as SymfonyJsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

#[AsController]
final class CrudController extends MoonShineController
{
    private FormValidator $formValidator;

    #[Required]
    public function setFormValidator(FormValidator $formValidator): void
    {
        $this->formValidator = $formValidator;
    }

    #[Route('/%moonshine.resource_prefix%/{resourceUri}/crud/mass-delete', name: 'moonshine.crud.massDelete', methods: ['POST', 'DELETE'])]
    public function massDelete(CrudRequestContract $crudRequest, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return $this->resourceNotFound();
        }

        if ($denied = $this->denyUnlessAllowed($resource, Action::MASS_DELETE, Ability::MASS_DELETE)) {
            return $denied;
        }

        $resource->setActivePage(
            $resource->getIndexPage(),
        );

        $ids = $request->get('ids');
        $ids = \is_array($ids) ? array_values(array_filter($ids, \is_scalar(...))) : $ids;

        if ($ids === null || $ids === [] || $ids === '') {
            return $this->invalidIds('The ids field is required.');
        }

        if (! \is_array($ids)) {
            return $this->invalidIds('The ids field must be an array.');
        }

        try {
            $resource->massDelete($ids);
        } catch (UnauthorizedException) {
            return $this->accessDenied();
        } catch (Throwable $e) {
            return $this->failed($resource, $e, $this->isAsync($request), $this->deleteRedirect($request, $resource), $symfonyRequest);
        }

        if ($this->isAsync($request)) {
            return $resource->modifyMassDeleteResponse($this->deletedResponse($request));
        }

        return $this->redirectAfterDelete($request, $resource);
    }

    #[Route('/%moonshine.resource_prefix%/{resourceUri}/crud', name: 'moonshine.crud.store', methods: ['POST'])]
    public function store(CrudRequestContract $crudRequest, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return $this->resourceNotFound();
        }

        // an item id in the query or body never turns creation into an update
        $resource->setItemID(false)->setItem(null);

        if ($denied = $this->denyUnlessAllowed($resource, Action::CREATE, Ability::CREATE)) {
            return $denied;
        }

        return $this->save($resource, $resource->getDataInstance(), $request, $symfonyRequest);
    }

    #[Route('/%moonshine.resource_prefix%/{resourceUri}/crud/{resourceItem}/update', name: 'moonshine.crud.update', methods: ['POST', 'PUT', 'PATCH'])]
    public function update(CrudRequestContract $crudRequest, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return $this->resourceNotFound();
        }

        // the permission check comes first, so a denied user cannot probe item ids through 404 responses
        if ($denied = $this->denyUnlessAllowed($resource, Action::UPDATE, Ability::UPDATE)) {
            return $denied;
        }

        // a missing or scoped-out item is a 404, never a new row
        return $this->save($resource, $resource->getItemOrFail(), $request, $symfonyRequest);
    }

    #[Route('/%moonshine.resource_prefix%/{resourceUri}/crud/{resourceItem}/delete', name: 'moonshine.crud.destroy', methods: ['POST', 'DELETE'])]
    public function destroy(CrudRequestContract $crudRequest, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return $this->resourceNotFound();
        }

        $resource->setActivePage(
            $resource->getIndexPage(),
        );

        if ($denied = $this->denyUnlessAllowed($resource, Action::DELETE, Ability::DELETE)) {
            return $denied;
        }

        $item = $resource->getItemOrFail();

        try {
            $resource->delete($resource->getCaster()->cast($item));
        } catch (Throwable $e) {
            return $this->failed($resource, $e, $this->isAsync($request), $this->deleteRedirect($request, $resource), $symfonyRequest);
        }

        if ($this->isAsync($request)) {
            return $resource->modifyDestroyResponse($this->deletedResponse($request));
        }

        return $this->redirectAfterDelete($request, $resource);
    }

    private function isAsync(RequestContract $request): bool
    {
        return $request->isAjax() || $request->isWantsJson();
    }

    private function deleteRedirect(RequestContract $request, CrudResource $resource): string
    {
        return $this->safeRedirect($request->get('_redirect')) ?? $resource->getRedirectAfterDelete();
    }

    private function redirectAfterDelete(RequestContract $request, CrudResource $resource): RedirectResponse
    {
        $this->toast($this->trans('moonshine::ui.deleted'), ToastType::SUCCESS);

        return new RedirectResponse($this->deleteRedirect($request, $resource));
    }

    /** The list refreshes by event, so the client is redirected only to an explicitly requested, local target */
    private function deletedResponse(RequestContract $request): JsonResponse
    {
        $redirect = $this->safeRedirect($request->get('_redirect'));

        return JsonResponse::make()
            ->toast($this->trans('moonshine::ui.deleted'), ToastType::SUCCESS)
            ->when($redirect !== null, static fn (JsonResponse $response): JsonResponse => $response->redirect((string) $redirect));
    }

    private function save(CrudResource $resource, object $item, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource->setActivePage(
            $resource->getFormPage(),
        );

        $errors = $this->formValidator->validate($resource);

        if ($errors !== [] && ! $this->isAsync($request)) {
            $this->flashErrors($errors, $resource->getUriKey());
            $this->flashInput();

            return $this->redirectBack($symfonyRequest, $resource->getFormPageUrl($resource->getCastedData()));
        }

        if ($errors !== []) {
            return new SymfonyJsonResponse([
                'message' => array_values($errors)[0][0],
                'errors' => $errors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $redirectRoute = static function (CrudResource $resource) use ($request): ?string {
            if ($request->has('_without-redirect')) {
                return null;
            }

            $redirect = $request->get('_redirect', $resource->getRedirectAfterSave());

            if (\is_null($redirect) && ! $resource->isCreateInModal() && $resource->isRecentlyCreated()) {
                return $resource->getFormPageUrl($resource->getCastedData());
            }

            return $redirect;
        };

        try {
            $item = $resource->save(
                $resource->getCaster()->cast(
                    $item,
                ),
            );
        } catch (Throwable $e) {
            return $this->failed($resource, $e, $this->isAsync($request), $redirectRoute($resource), $symfonyRequest);
        }

        $resource->setItem($item->getOriginal());

        if ($this->isAsync($request)) {
            $data = [];
            $castedData = $resource->getCastedData();

            $resource
                ->getFormFields()
                ->onlyFields()
                ->refreshFields()
                ->fillCloned($castedData?->toArray() ?? [], $castedData)
                ->each(function (FieldContract $field) use (&$data): void {
                    $data['htmlData'][] = [
                        'html' => (string)$field
                            ->resolveRefreshAfterApply()
                            ->render(),
                        'selector' => "[data-field-selector='{$field->getNameDot()}']",
                        'htmlMode' => HtmlMode::OUTER_HTML->value,
                    ];
                });

            $redirect = $redirectRoute($resource);

            return $resource->modifySaveResponse(
                JsonResponse::make($data)
                    ->toast($this->trans('moonshine::ui.saved'), ToastType::SUCCESS)
                    ->when(
                        $redirect,
                        static fn(JsonResponse $response): JsonResponse => $response->redirect($redirect),
                    )
                    ->setStatusCode($resource->isRecentlyCreated() ? Response::HTTP_CREATED : Response::HTTP_OK),
            );
        }

        $this->toast($this->trans('moonshine::ui.saved'), ToastType::SUCCESS);

        if (\is_null($redirectRoute($resource))) {
            return new RedirectResponse(
                $resource->getFormPageUrl($resource->getCastedData()),
            );
        }

        return new RedirectResponse(
            $redirectRoute($resource),
        );
    }

    private function invalidIds(string $message): Response
    {
        return new SymfonyJsonResponse(['message' => $message, 'errors' => ['ids' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
