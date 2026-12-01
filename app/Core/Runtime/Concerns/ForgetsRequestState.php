<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime\Concerns;

use DI\Container;
use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Events\RoutingStartedEvent;
use Flute\Core\Modules\Translation\Events\LangChangedEvent;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Router\Router;
use Flute\Core\Services\SessionService;
use Flute\Core\Support\FluteEventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/**
 * Drops what a served request left in shared services: cache memory, the services it built, listeners copied from the boot, the language, Blade section pushes.
 */
trait ForgetsRequestState
{
    /**
     * The cache epoch and the driver's L1 memory are per-process: left alone, a
     * `cache:clear` or an invalidation done by another worker never reaches this one.
     */
    private function resetCacheMemory(): void
    {
        unset($GLOBALS['flute_cache_epoch']);

        try {
            $cache = cache();

            if ($cache instanceof \Flute\Core\Cache\AbstractCacheDriver) {
                $cache->flushMemory();
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a cache outage must not fail the request.
        }
    }

    /**
     * A process that serves one request forgets everything with it, and the code relies on that: the admin
     * registers the packages, routes and listeners of the user in front of it. Here the same is done by hand —
     * every container entry first built during the last request is dropped, with the routes and the listeners
     * it registered. What the boot built stays; of that, only the entries in {@see definitions()} are rebuilt.
     *
     * The first call runs before any request: what exists then is what the boot left.
     */
    private function forgetWhatTheRequestBuilt(Container $container): void
    {
        // PHP-DI 7 keeps its singletons in this array and offers no way to drop one.
        $entries = new \ReflectionProperty(Container::class, 'resolvedEntries');
        $resolved = $entries->getValue($container);

        $first = $this->builtAtBoot === null;

        if ($first) {
            $this->builtAtBoot = array_fill_keys(array_keys($resolved), true);
        } else {
            $entries->setValue($container, array_intersect_key($resolved, $this->builtAtBoot));
        }

        // Built at boot, so it outlives requests: a run left attached would journal the next request's writes.
        $capabilities = $resolved[CapabilityRegistry::class] ?? null;
        if ($capabilities instanceof CapabilityRegistry) {
            $capabilities->journal(null);
        }

        try {
            $events = $container->get(EventDispatcher::class);

            if ($events instanceof FluteEventDispatcher) {
                if ($first) {
                    $this->unsubscribeBootCopies($events);
                }

                $events->forgetRequestListeners();
            }

            $router = $container->get(RouterInterface::class);

            if ($router instanceof Router) {
                $router->restoreBootRoutes();
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the request is served with what the last one left.
        }
    }

    /**
     * The translator and the session subscribe themselves when built, and the boot builds one of each. Those two
     * are replaced for every request; left subscribed, they would go on answering every request's events.
     */
    private function unsubscribeBootCopies(FluteEventDispatcher $events): void
    {
        foreach ([LangChangedEvent::NAME, RoutingStartedEvent::NAME] as $name) {
            foreach ($events->getListeners($name) as $listener) {
                $owner = is_array($listener) ? $listener[0] : null;

                if ($owner instanceof TranslationService || $owner instanceof SessionService) {
                    $events->removeListener($name, $listener);
                }
            }
        }
    }

    /** The last visitor's language is not a candidate for this one: the translator starts from cookie and config. */
    private function forgetLanguage(): void
    {
        try {
            ( new \ReflectionProperty(\Flute\Core\App::class, 'lang') )->setValue(app(), null);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the translator then starts from the language in use.
        }
    }

    private function clearSectionPushes(Container $container): void
    {
        try {
            $template = $container->get(\Flute\Core\Template\Template::class);

            if ($template instanceof \Flute\Core\Template\Template) {
                $template->clearSectionPushes();
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a worker without the template has no pushes to clear.
        }
    }
}
