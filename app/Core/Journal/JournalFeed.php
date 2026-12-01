<?php

declare(strict_types = 1);

namespace Flute\Core\Journal;

use Flute\Core\Journal\Contracts\JournalSourceProvider;
use Flute\Core\Journal\Values\JournalPage;
use Flute\Core\Journal\Values\JournalQuery;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Aggregates the admin Journal; one source is active at a time, the first registered by default.
 * A viewer without admin.journal.view_all sees only their own rows, enforced inside each source's query.
 */
final class JournalFeed
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * Source filter options, in registration order (first = default).
     *
     * @return list<array{source: string, label: string}>
     */
    public function sources(): array
    {
        $out = [];
        foreach ($this->providers() as $provider) {
            try {
                $out[] = ['source' => $provider->source(), 'label' => $provider->label()];
            } catch (Throwable $e) {
                $this->warn($provider, $e);
            }
        }

        return $out;
    }

    /**
     * One page from the requested source (or the default first source).
     */
    public function page(JournalQuery $query, bool $canViewAll, ?int $viewerId): JournalPage
    {
        if (!$canViewAll && $viewerId === null) {
            return JournalPage::empty();
        }

        $scoped = $canViewAll ? $query : $query->withScope($viewerId);

        $provider = $this->pick($query->source);
        if ($provider === null) {
            return JournalPage::empty();
        }

        try {
            return $provider->page($scoped);
        } catch (Throwable $e) {
            $this->warn($provider, $e);

            return JournalPage::empty();
        }
    }

    public function defaultSource(): ?string
    {
        $providers = $this->providers();

        return $providers === [] ? null : $providers[0]->source();
    }

    private function pick(?string $source): ?JournalSourceProvider
    {
        $providers = $this->providers();
        if ($providers === []) {
            return null;
        }

        if ($source !== null && $source !== '') {
            foreach ($providers as $provider) {
                if ($provider->source() === $source) {
                    return $provider;
                }
            }
        }

        return $providers[0];
    }

    /**
     * @return list<JournalSourceProvider>
     */
    private function providers(): array
    {
        $can = function_exists('user') ? static fn(string $permission): bool => user()->can($permission) : null;

        return $this->registry->providersAs(SurfaceKeys::ADMIN_JOURNAL, JournalSourceProvider::class, $can);
    }

    private function warn(object $provider, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning('Journal source failed: ' . $e->getMessage(), ['provider' => $provider::class]);
        }
    }
}
