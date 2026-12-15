<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The MoonShine frontend sends the token as the _token form field or, for async
 * requests, as the X-XSRF-TOKEN header that axios copies from the XSRF-TOKEN cookie.
 */
final readonly class Csrf implements EventSubscriberInterface
{
    public const string TOKEN_ID = 'moonshine';

    private const string COOKIE = 'XSRF-TOKEN';

    public function __construct(private CsrfTokenManagerInterface $tokens)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // After RouterListener (32): the check needs the _route attribute
            KernelEvents::REQUEST => ['onRequest', 16],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function token(): string
    {
        return $this->tokens->getToken(self::TOKEN_ID)->getValue();
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || ! self::isMoonShineRoute($request)) {
            return;
        }

        // Async methods run resource actions on GET as well
        if ($request->isMethodSafe() && $request->attributes->get('_route') !== 'moonshine.method') {
            return;
        }

        $value = $request->request->get('_token')
            ?? $request->headers->get('X-CSRF-TOKEN')
            ?? $request->headers->get('X-XSRF-TOKEN');

        if (! \is_string($value) || ! $this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $value))) {
            throw new HttpException(419, 'CSRF token mismatch.');
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || ! self::isMoonShineRoute($request)) {
            return;
        }

        $event->getResponse()->headers->setCookie(Cookie::create(
            self::COOKIE,
            $this->token(),
            secure: $request->isSecure(),
            httpOnly: false,
            sameSite: Cookie::SAMESITE_LAX,
        ));
    }

    private static function isMoonShineRoute(Request $request): bool
    {
        return str_starts_with((string) $request->attributes->get('_route'), 'moonshine.');
    }
}
