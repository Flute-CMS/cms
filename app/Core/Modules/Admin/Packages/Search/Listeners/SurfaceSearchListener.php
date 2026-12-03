<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Core\Players\Actor;
use Flute\Core\Surfaces\Contracts\SearchProvider;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Bridges registered SearchProvider surfaces into the ⌘K pipeline, so providers need no event listener.
 */
class SurfaceSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        $query = trim($event->getValue());

        if (mb_strlen($query, 'UTF-8') < 2) {
            return;
        }

        $registry = app(SurfaceRegistry::class);
        $actor = Actor::fromUser(user()->getCurrentUser());

        $can = static fn(string $permission): bool => $actor->can($permission);

        foreach ($registry->providersAs(SurfaceKeys::SEARCH_PROVIDER, SearchProvider::class, $can) as $provider) {
            if (!$event->wants($provider->type())) {
                continue;
            }

            try {
                $hits = $provider->search($query, $actor);
            } catch (Throwable $e) {
                logs()->warning('Search provider failed: ' . $e->getMessage(), [
                    'provider' => $provider::class,
                ]);

                continue;
            }

            foreach ($hits as $hit) {
                $event->add(
                    ( new AdminSearchResult(
                        $hit->title,
                        $hit->url,
                        $hit->icon !== '' ? $hit->icon : null,
                        $hit->category !== '' ? $hit->category : $provider->type(),
                        $hit->relevance,
                    ) )->setGroup($provider->type()),
                );
            }
        }
    }
}
