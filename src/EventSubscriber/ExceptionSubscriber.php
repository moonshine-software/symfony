<?php

declare(strict_types=1);

namespace MoonShine\Symfony\EventSubscriber;

use MoonShine\Crud\Exceptions\NotFoundException;
use MoonShine\Crud\Exceptions\UnauthorizedException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/** Maps MoonShine page exceptions to HTTP status codes */
final readonly class ExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 64]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        $mapped = match (true) {
            $exception instanceof NotFoundException => new NotFoundHttpException($exception->getMessage(), $exception),
            $exception instanceof UnauthorizedException => new AccessDeniedHttpException($exception->getMessage(), $exception),
            default => null,
        };

        if ($mapped !== null) {
            $event->setThrowable($mapped);
        }
    }
}
