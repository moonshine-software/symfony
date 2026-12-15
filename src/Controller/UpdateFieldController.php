<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\DependencyInjection\RequestContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use MoonShine\Symfony\DependencyInjection\Request as MoonShineRequest;
use MoonShine\Symfony\Validation\FormValidator;
use MoonShine\UI\Contracts\FieldsWrapperContract;
use MoonShine\UI\Contracts\HasUpdateOnPreviewContract;
use LogicException;
use Symfony\Component\HttpFoundation\JsonResponse as SymfonyJsonResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * Saves one index field of an item (fields with updateOnPreview()). The client sends `{value, field}` as JSON or form data.
 */
#[AsController]
#[Route('/update-field/column/{resourceUri}/{resourceItem}', name: 'moonshine.update-field.through-column', methods: ['PUT', 'POST'])]
final class UpdateFieldController extends MoonShineController
{
    private FormValidator $formValidator;

    #[Required]
    public function setFormValidator(FormValidator $formValidator): void
    {
        $this->formValidator = $formValidator;
    }

    public function __invoke(CrudRequestContract $crudRequest, RequestContract $request, SymfonyRequest $symfonyRequest): Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return $this->resourceNotFound();
        }

        $resource->setActivePage($resource->getIndexPage());

        if ($denied = $this->denyUnlessAllowed($resource, Action::UPDATE, Ability::UPDATE)) {
            return $denied;
        }

        // a missing or scoped-out item is a 404
        $item = $resource->getItemOrFail();

        $column = (string) $request->getScalar('field');
        $field = $this->findField($resource, $column);

        if (! $field instanceof HasUpdateOnPreviewContract || ! $field->isUpdateOnPreview()) {
            return $this->accessDenied();
        }

        $input = $this->core->getRequest();

        if (! $input instanceof MoonShineRequest) {
            throw new LogicException('The update-field endpoint needs the Symfony bridge request.');
        }

        // the form validation and the field apply read the value from the request input under the field column
        $input->merge([$column => $request->get('value')]);

        $errors = $this->formValidator->validate($resource, only: $column);

        if ($errors !== []) {
            return new SymfonyJsonResponse([
                'message' => array_values($errors)[0][0],
                'errors' => $errors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $resource->save(
                $resource->getCaster()->cast($item),
                $this->core->getFieldsCollection([$field]),
            );
        } catch (Throwable $e) {
            return $this->failed($resource, $e, true, null, $symfonyRequest);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function findField(CrudResource $resource, string $column): ?FieldContract
    {
        $data = $resource->getCastedData();
        $fields = $resource->getIndexFields();

        if ($data !== null) {
            $fields->each(static fn (FieldContract $field): FieldContract => $field instanceof FieldsWrapperContract ? $field->fillData($data) : $field);
        }

        return $fields->withoutWrappers()->findByColumn($column);
    }
}
