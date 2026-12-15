<?php

declare(strict_types=1);

namespace MoonShine\Symfony\DependencyInjection;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use WeakMap;

final class RequestFactory
{
    /** @var WeakMap<SymfonyRequest, ServerRequestInterface>|null */
    private static ?WeakMap $converted = null;

    public static function create(RequestStack $requestStack): ServerRequestInterface
    {
        // The current request, not the globals: functional tests and sub-requests have no globals
        return self::fromSymfony($requestStack->getCurrentRequest() ?? SymfonyRequest::createFromGlobals());
    }

    /**
     * Overrides input values of the request: later reads of the parsed body (and the Symfony request bag) see them.
     * shortcut: a query parameter with the same name still wins in Request::getAll(), revisit if merge() must override the query string
     *
     * @param array<string, mixed> $input
     */
    public static function withInput(SymfonyRequest $request, array $input): void
    {
        $psr = self::fromSymfony($request);
        $body = $psr->getParsedBody();

        $request->request->add($input);
        self::$converted[$request] = $psr->withParsedBody(array_replace(\is_array($body) ? $body : [], $input));
    }

    public static function fromSymfony(SymfonyRequest $request): ServerRequestInterface
    {
        self::$converted ??= new WeakMap();

        if (! isset(self::$converted[$request])) {
            $psr17Factory = new Psr17Factory();

            self::$converted[$request] = (new PsrHttpFactory($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory))
                ->createRequest($request);
        }

        return self::$converted[$request];
    }
}
