<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Studio\Revisions\PageDocuments;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;

/**
 * Watches a freshly published site template: when visitors keep getting the theme's default, the previous value comes back.
 * The draft stays for fixing. Not final: the renderer's tests observe it.
 */
class SkeletonHealth
{
    public const LIMIT = 3;

    public const WINDOW = 600;

    public const NOTE = 'skeleton-health';

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SiteView $view,
        private readonly DatabaseInterface $db,
        private readonly ?CacheInterface $cache = null,
    ) {
    }

    /** Called right after a publish that carried the layer; `$previous` is what was live before it. */
    public function armed(array|string|null $previous): void
    {
        try {
            $this->cache()->set(
                CacheKeys::STUDIO_SKELETON_HEALTH,
                [
                    'previous' => $previous,
                    'until' => time() + self::WINDOW,
                    'count' => 0,
                    'rev' => $this->layers->get(SkeletonStore::LAYER)['publishedRevision'],
                ],
                self::WINDOW,
            );
        } catch (\Throwable $e) {
            self::warn('studio.skeleton_health: ' . $e->getMessage());
        }
    }

    // ponytail: nothing to do on success; count ok renders here if a success rate is ever needed
    public function ok(): void
    {
    }

    /** Runs inside a visitor's render: never throws. Draft and frozen renders are not what visitors see. */
    public function fallback(string $why): void
    {
        try {
            if (!$this->view->current() instanceof PublishedSite) {
                return;
            }

            // @mago-expect analysis:mixed-assignment — cache payload, narrowed below
            $state = $this->cache()->get(CacheKeys::STUDIO_SKELETON_HEALTH);

            if (!is_array($state)) {
                return;
            }

            $row = $this->layers->get(SkeletonStore::LAYER);

            // Someone published or rolled back since: that publish armed its own watch, or needs none.
            $left = ( is_int($state['until'] ?? null) ? $state['until'] : 0 ) - time();

            if ($left <= 0 || ( $state['rev'] ?? null ) !== $row['publishedRevision']) {
                $this->cache()->delete(CacheKeys::STUDIO_SKELETON_HEALTH);

                return;
            }

            // ponytail: get/set, no atomic increment in the cache contract; a race costs one extra fallback before the revert
            $state['count'] = ( is_int($state['count'] ?? null) ? $state['count'] : 0 ) + 1;

            if ($state['count'] < self::LIMIT) {
                $this->cache()->set(CacheKeys::STUDIO_SKELETON_HEALTH, $state, $left);

                return;
            }

            $this->cache()->delete(CacheKeys::STUDIO_SKELETON_HEALTH);
            $previous = $state['previous'] ?? null;
            $this->revert(is_array($previous) || is_string($previous) ? $previous : null, $row['revision']);
            SkeletonRevertNotice::send($this->db, $why);
        } catch (\Throwable $e) {
            self::warn('studio.skeleton_health: ' . $e->getMessage());
        }
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access — Cycle DBAL and the cache sit outside the analysed sources */
    private function revert(array|string|null $previous, int $revision): void
    {
        $this->db->transaction(function () use ($previous, $revision): void {
            $this->layers->publish(SkeletonStore::LAYER, $previous, $revision, clean: false);

            ( new VersionStore($this->db) )->record(
                SiteVersion::ROLLBACK,
                [
                    'layers' => array_map(
                        static fn(array $row): array|string|null => $row['published'],
                        $this->layers->all(),
                    ),
                    'docs' => PageDocuments::of($this->db, 'published'),
                ],
                [SkeletonStore::LAYER],
                self::NOTE,
            );
        }, DriverInterface::ISOLATION_READ_COMMITTED);

        // The same drop a publish does: without it visitors keep the broken entry up to PublishedSite::TTL.
        $this->cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);
        \Flute\Core\Kernel\PageCacheStore::flush($this->cache());
        self::warn('studio.skeleton_reverted');
    }

    private static function warn(string $message): void
    {
        if (function_exists('logs')) {
            logs()->warning($message);
        }
    }

    private function cache(): CacheInterface
    {
        return $this->cache ?? cache();
    }
}
