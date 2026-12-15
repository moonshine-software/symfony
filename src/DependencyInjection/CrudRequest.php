<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;


use Illuminate\Support\Str;
use MoonShine\Contracts\Core\CrudResourceContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\PageContract;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CrudRequest implements CrudRequestContract
{
    use ReadsRouteParams;

    public function __construct(
        private CoreContract $core,
        private RequestStack $requestStack,
    ) {}

    public function getResource(): ?CrudResourceContract
    {
        $uri = $this->getResourceUri();

        if($uri === null) {
            return null;
        }

        return $this->core->getResources()->findByUri($uri);
    }

    public function getResourceUri(): ?string
    {
        return $this->routeParam('resourceUri');
    }

    public function hasResource(): bool
    {
        return $this->getResource() !== null;
    }

    public function findPage(): ?PageContract
    {
        $uri = $this->getPageUri();

        if($uri === null) {
            return null;
        }

        if ($this->hasResource()) {
            return $this->getResource()
                ?->getPages()
                ?->findByUri($uri);
        }

        return $this->core->getPages()->findByUri($uri);
    }

    public function getPage(): PageContract
    {
        $page = $this->findPage();

        if($page === null) {
            throw new NotFoundHttpException();
        }

        return $page;
    }

    public function getPageUri(): ?string
    {
        return $this->routeParam('pageUri');
    }

    public function getItemID(): int|string|null
    {
        $id = $this->routeParam('resourceItem') ?? $this->core->getRequest()->get('resourceItem');

        return \is_int($id) || (\is_string($id) && $id !== '') ? $id : null;
    }

    public function getComponentName(): string
    {
        return Str::of($this->core->getRequest()->get('_component_name'))
            ->before('-unique-')
            ->value();
    }

    public function getFragmentLoad(): ?string
    {
        return $this->core->getRequest()->getScalar('_fragment-load');
    }

    public function isFragmentLoad(?string $name = null): bool
    {
        $fragment = $this->getFragmentLoad();

        if (! \is_null($fragment) && ! \is_null($name)) {
            return $fragment === $name;
        }

        return ! \is_null($fragment);
    }

    public function isMoonShineRequest(): bool
    {
        return str_starts_with(
            (string) $this->requestStack->getCurrentRequest()?->attributes->get('_route'),
            'moonshine.',
        );
    }

    public function getParentResourceId(): ?string
    {
        return $this->core->getRequest()->getScalar('_parentId');
    }

    public function getParentRelationName(): ?string
    {
        if (\is_null($parentResource = $this->getParentResourceId())) {
            return null;
        }

        return Str::of($parentResource)
            ->replace('-' . $this->getParentRelationId(), '')
            ->camel()
            ->value();
    }

    public function getParentRelationId(): int|string|null
    {
        return
            \is_null($parentResource = $this->getParentResourceId())
                ? null
                : Str::of($parentResource)->after('-')->value();
    }
}