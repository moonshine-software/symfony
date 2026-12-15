<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use Illuminate\Support\Arr;
use LogicException;
use MoonShine\Core\AbstractRequest;
use MoonShine\Support\Enums\ToastType;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use WeakMap;

final class Request extends AbstractRequest
{
    /** Never stored as old input */
    private const array SENSITIVE_INPUT = ['_token', '_method', 'password', 'password_confirmation', 'current_password'];

    /**
     * Flash values read or written during a request. FlashBag::get() consumes a value,
     * so the first read is kept for the rest of the request.
     *
     * @var WeakMap<SymfonyRequest, array<string, mixed>>
     */
    private WeakMap $flashed;

    // Resolved on every call: the service outlives a request in workers and test clients
    public function __construct(private readonly RequestStack $requestStack)
    {
        parent::__construct(static fn (): ServerRequestInterface => RequestFactory::create($requestStack));

        $this->flashed = new WeakMap();
    }

    public function getSession(string $key, mixed $default = null): mixed
    {
        return $this->flashedValue($key) ?? $default;
    }

    public function getFormErrors(?string $bag = null): array
    {
        $errors = $this->flashedValue('errors');

        return \is_array($errors) ? ($errors[$bag ?? 'default'] ?? []) : [];
    }

    public function getOld(string $key, mixed $default = null): mixed
    {
        $old = $this->flashedValue('old');

        return Arr::get(\is_array($old) ? $old : [], $key, $default);
    }

    public function getFile(string $key): mixed
    {
        return Arr::get($this->getRequest()->getUploadedFiles(), $key);
    }

    /**
     * Replaces input values of the current request, the equivalent of Laravel's request()->merge().
     *
     * @param array<string, mixed> $input
     */
    public function merge(array $input): void
    {
        $request = $this->requestStack->getCurrentRequest() ?? throw new LogicException('There is no current request to merge input into.');

        RequestFactory::withInput($request, $input);
    }

    /** Shown by the Flash component and by the method endpoint on the next read */
    public function toast(string $message, ToastType $type = ToastType::INFO, null|int|false $duration = null): void
    {
        $this->flash('toast', [
            'type' => $type->value,
            'message' => $message,
            'duration' => $duration === false ? -1 : $duration,
        ]);
    }

    /** No-op without a session that is already started or resumed: a session is never opened for an anonymous visit */
    public function flash(string $key, mixed $value): void
    {
        $request = $this->requestStack->getCurrentRequest();
        $bag = $this->flashBag($request);

        if ($request === null || $bag === null) {
            return;
        }

        // FlashBag stores a list per key and the value is its last element
        $bag->set($key, [$value]);

        $values = $this->flashed[$request] ?? [];
        $values[$key] = $value;
        $this->flashed[$request] = $values;
    }

    /** @param array<string, list<string>> $errors */
    public function flashErrors(array $errors, string $bag): void
    {
        $this->flash('errors', [$bag => $errors]);
    }

    public function flashInput(): void
    {
        $input = $this->requestStack->getCurrentRequest()?->request->all() ?? [];

        $this->flash('old', Arr::except($input, self::SENSITIVE_INPUT));
    }

    private function flashedValue(string $key): mixed
    {
        $request = $this->requestStack->getCurrentRequest();
        $bag = $this->flashBag($request);

        if ($request === null || $bag === null) {
            return null;
        }

        $values = $this->flashed[$request] ?? [];

        if (! \array_key_exists($key, $values)) {
            $messages = $bag->get($key);
            $values[$key] = $messages === [] ? null : end($messages);
            $this->flashed[$request] = $values;
        }

        return $values[$key];
    }

    private function flashBag(?SymfonyRequest $request): ?FlashBagInterface
    {
        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        if (! $session instanceof FlashBagAwareSessionInterface || ! ($session->isStarted() || $request->hasPreviousSession())) {
            return null;
        }

        return $session->getFlashBag();
    }
}
