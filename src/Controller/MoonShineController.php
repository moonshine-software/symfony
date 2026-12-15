<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use MoonShine\Contracts\Core\CrudResourceContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\UI\TableBuilderContract;
use MoonShine\Contracts\UI\TableRowContract;
use MoonShine\Crud\JsonResponse;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\Enums\PageType;
use MoonShine\Support\Enums\ToastType;
use MoonShine\Symfony\DependencyInjection\Request as MoonShineRequest;
use MoonShine\Symfony\Exception\InvalidInputException;
use MoonShine\Symfony\Instances;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

abstract class MoonShineController
{
    private ?LoggerInterface $logger = null;

    private ?RequestStack $requestStack = null;

    public function __construct(
        protected readonly CoreContract $core,
        Instances $instances,
    ) {
        // $core->autoload();

        $core
            ->resources($instances->resources)
            ->pages($instances->pages);
    }

    #[Required]
    public function setLogger(?LoggerInterface $logger = null): void
    {
        $this->logger = $logger;
    }

    #[Required]
    public function setRequestStack(RequestStack $requestStack): void
    {
        $this->requestStack = $requestStack;
    }

    /**
     * Write endpoints check the same permissions that hide buttons and pages: the resource action and the ability
     */
    protected function denyUnlessAllowed(CrudResource $resource, Action $action, Ability $ability): ?Response
    {
        return $resource->hasAction($action) && $resource->can($ability) ? null : $this->accessDenied();
    }

    /**
     * Async page requests (components, reactive fields) require access to the page itself
     */
    protected function authorizeResourcePage(CrudRequestContract $crudRequest): ?Response
    {
        $resource = $crudRequest->getResource();

        if (! $resource instanceof CrudResource) {
            return null;
        }

        $ability = match ($crudRequest->getPage()->getPageType()) {
            PageType::DETAIL => Ability::VIEW,
            PageType::FORM => $resource->getItemID() === null ? Ability::CREATE : Ability::UPDATE,
            default => Ability::VIEW_ANY,
        };

        $action = match ($ability) {
            Ability::VIEW_ANY => null,
            Ability::CREATE => Action::CREATE,
            Ability::UPDATE => Action::UPDATE,
            default => Action::VIEW,
        };

        return ($action === null || $resource->hasAction($action)) && $resource->can($ability)
            ? null
            : $this->accessDenied();
    }

    /** Flashed for the next page render; a no-op without a session */
    protected function toast(string $message, ToastType $type = ToastType::INFO): void
    {
        $request = $this->core->getRequest();

        if ($request instanceof MoonShineRequest) {
            $request->toast($message, $type);
        }
    }

    /** Keeps the submitted values for the next form render; a no-op without a session */
    protected function flashInput(): void
    {
        $request = $this->core->getRequest();

        if ($request instanceof MoonShineRequest) {
            $request->flashInput();
        }
    }

    /** @param array<string, list<string>> $errors */
    protected function flashErrors(array $errors, string $bag): void
    {
        $request = $this->core->getRequest();

        if ($request instanceof MoonShineRequest) {
            $request->flashErrors($errors, $bag);
        }
    }

    protected function resourceNotFound(): Response
    {
        return JsonResponse::make()
            ->toast('Resource not found', ToastType::ERROR)
            ->setStatusCode(Response::HTTP_NOT_FOUND);
    }

    protected function trans(string $key): string
    {
        return $this->core->getTranslator()->getString($key);
    }

    /** The Referer is followed only when it points to the current host: it is client-controlled */
    protected function redirectBack(SymfonyRequest $request, string $fallback): RedirectResponse
    {
        $referer = $request->headers->get('Referer');

        if (\is_string($referer) && self::isCurrentHost($referer, $request->getHost())) {
            return new RedirectResponse($referer);
        }

        return new RedirectResponse($fallback);
    }

    /** Returns a client-supplied redirect target only when it stays on this site, else null */
    protected function safeRedirect(mixed $url): ?string
    {
        // Control characters are dropped by browsers inside URLs, so "/\t/host" would become "//host"
        if (! \is_string($url) || $url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return null;
        }

        if ($url[0] === '/') {
            return str_starts_with($url, '//') || str_starts_with($url, '/\\') ? null : $url;
        }

        $host = $this->requestStack?->getCurrentRequest()?->getHost();

        return $host !== null && self::isCurrentHost($url, $host) ? $url : null;
    }

    private static function isCurrentHost(string $url, string $host): bool
    {
        $parts = parse_url($url);

        return \is_array($parts)
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && isset($parts['host'])
            && strcasecmp($parts['host'], $host) === 0;
    }

    /**
     * Invalid input is a 422 with its own message. Anything else is a 500 whose text is generic in production.
     * Outside production a non-ajax failure is rethrown so the debug page shows it.
     */
    protected function failed(
        CrudResource $resource,
        Throwable $e,
        bool $ajax = true,
        ?string $redirect = null,
        ?SymfonyRequest $request = null,
    ): Response {
        $invalid = $e instanceof InvalidInputException;

        if ($invalid) {
            $this->logger?->warning($e->getMessage(), ['exception' => $e]);
        } else {
            $this->logger?->error($e->getMessage(), ['exception' => $e]);
        }

        $message = $invalid || ! $this->core->isProduction()
            ? $e->getMessage()
            : $this->trans('moonshine::ui.saved_error');

        if ($ajax) {
            return $resource->modifyErrorResponse(
                JsonResponse::make()
                    ->toast($message, ToastType::ERROR)
                    ->setStatusCode($invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_INTERNAL_SERVER_ERROR),
                $e,
            );
        }

        if (! $invalid && ! $this->core->isProduction()) {
            throw $e;
        }

        $this->toast($message, ToastType::ERROR);
        $this->flashInput();

        $fallback = $resource->getIndexPageUrl();

        return $resource->modifyErrorResponse(
            $redirect === null && $request !== null
                ? $this->redirectBack($request, $fallback)
                : new RedirectResponse($redirect ?? $fallback),
            $e,
        );
    }

    protected function accessDenied(): Response
    {
        return JsonResponse::make()
            ->toast('Access Denied.', ToastType::ERROR)
            ->setStatusCode(Response::HTTP_FORBIDDEN);
    }

    /**
     * @throws \Throwable
     */
    protected function responseWithTable(TableBuilderContract $table, int|string|null $key = null, ?CrudResourceContract $resource = null): TableBuilderContract|TableRowContract|string
    {
        if ($key === null) {
            return $table;
        }

        // TODO
        return $table;
    }
}