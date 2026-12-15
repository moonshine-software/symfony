<?php

declare(strict_types=1);

namespace MoonShine\Symfony\EventSubscriber;

use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Switches the request locale on moonshine.* routes through the configured locale key
 * (query or body, then session).
 */
final readonly class LocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(private ConfiguratorContract $config) {}

    /**
     * Priority: after RouterListener (32), which sets _route, and before LocaleListener (16)
     * and the translator's LocaleAwareListener (15), which pick up the request locale.
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 20]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || ! str_starts_with((string) $request->attributes->get('_route'), 'moonshine.')) {
            return;
        }

        $key = $this->config->getLocaleKey();
        // get('locale'), not getLocale(): the latter reflects the current request
        $configured = (string) $this->config->get('locale');

        $fromRequest = $request->query->get($key) ?? $request->request->get($key);
        $locale = strtolower((string) (
            $fromRequest
            ?? ($request->hasPreviousSession() ? $request->getSession()->get($key) : null)
            ?? $configured
        ));

        if ($locale === $configured) {
            $request->setLocale($locale);
        }

        if (! \array_key_exists($locale, $this->config->getLocales())) {
            return;
        }

        $request->setLocale($locale);

        if ($fromRequest !== null && $request->hasSession()) {
            $request->getSession()->set($key, $locale);
        }
    }
}
