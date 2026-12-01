<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Revisions\PageDocuments;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Skin\SkinPublisher;

/**
 * One publish for the whole site: chosen layers and pages go live in one transaction and leave a `site_versions` row.
 * Artifacts (theme sheet, caches) follow after commit and rebuild lazily if that step fails.
 */
final class SitePublisher
{
    public const VERSIONS = VersionStore::TABLE;

    public const KEEP = VersionStore::KEEP;

    private readonly VersionStore $versions;

    private readonly SiteDrafts $drafts;

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly SiteLayers $layers,
        private readonly ?SkinPublisher $skins,
        private readonly ?SectionPageService $pages,
        int $keep = self::KEEP,
        private readonly ?SkeletonHealth $health = null,
    ) {
        $this->versions = new VersionStore($db, $keep);
        $this->drafts = new SiteDrafts($layers, $pages);
    }

    /**
     * @param list<string>|null $layers null = every dirty layer
     * @param list<int>|null $pages null = every dirty published section page
     * @return int version id, 0 when there was nothing to publish
     */
    public function publish(?array $layers = null, ?array $pages = null, string $note = ''): int
    {
        $rows = $this->layers->all();
        $dirty = $this->layers->dirty();
        $layers = $layers === null ? $dirty : array_values(array_intersect(SiteLayers::LAYERS, $layers, $dirty));
        $pages = $pages === null ? array_column($this->drafts->dirtyPages(), 'id') : array_values(array_unique($pages));

        if ($layers === [] && $pages === []) {
            return 0;
        }

        $published = [];

        foreach ($layers as $layer) {
            $draft = $rows[$layer]['draft'];

            if ($layer === InsertStore::LAYER) {
                self::guardInserts($rows[$layer]['published'], $draft);
            }

            $published[$layer] =
                $layer === 'theme' && is_array($draft) && $this->skins !== null ? $this->skins->seal($draft) : $draft;
        }

        $version = $this->transaction(function () use ($rows, $published, $pages, $note): int {
            $snapshot = [];

            foreach ($rows as $layer => $row) {
                if (array_key_exists($layer, $published)) {
                    $this->layers->publish($layer, $published[$layer], $row['revision']);
                    $snapshot[$layer] = $published[$layer];
                } else {
                    $snapshot[$layer] = $row['published'];
                }
            }

            $live = [];

            foreach ($pages as $id) {
                $live[(string) $id] = $this->publishPage((int) $id);
            }

            return $this->versions->record(
                SiteVersion::PUBLISH,
                ['layers' => $snapshot, 'pages' => (object) $live, 'docs' => $this->liveDocs()],
                array_keys($published),
                $note,
            );
        });

        $theme = $published['theme'] ?? null;
        $this->after(is_array($theme) ? $theme : null);

        if (array_key_exists(SkeletonStore::LAYER, $published)) {
            $this->health?->armed($rows[SkeletonStore::LAYER]['published']);
        }

        return $version;
    }

    /**
     * New publish from a stored snapshot; the draft is left alone unless $alsoDraft. Only a version that was
     * live once: a checkpoint holds drafts nobody published.
     *
     * @param list<string>|null $layers the layers to bring back, null = every one; the rest stay as they are
     * @throws \InvalidArgumentException
     */
    public function rollback(int $versionId, bool $alsoDraft = false, ?array $layers = null): int
    {
        $snapshot = $this->snapshot($versionId, live: true);
        $rows = $this->layers->all();
        $layers ??= SiteLayers::LAYERS;
        $theme = null;

        $version = $this->transaction(function () use (
            $snapshot,
            $rows,
            $alsoDraft,
            $versionId,
            $layers,
            &$theme,
        ): int {
            $restored = [];
            $live = [];

            foreach ($rows as $layer => $row) {
                $published = $snapshot[$layer] ?? null;
                $live[$layer] = $row['published'];

                if ($published === $row['published'] || !in_array($layer, $layers, true)) {
                    continue;
                }

                if ($layer === InsertStore::LAYER) {
                    self::guardInserts($row['published'], $published);
                }

                $restored[] = $layer;
                $live[$layer] = $published;
                $draft = self::draftOf($layer, $published);

                if ($alsoDraft) {
                    $this->layers->reset($layer, $draft, $published, $row['revision']);
                } else {
                    $this->layers->publish($layer, $published, $row['revision'], $draft === $row['draft']);
                }
            }

            $theme = in_array('theme', $restored, true) ? $live['theme'] : null;

            return $this->versions->record(
                SiteVersion::ROLLBACK,
                ['layers' => $live, 'docs' => $this->liveDocs()],
                $restored,
                'rollback:' . $versionId,
            );
        });

        $this->after(is_array($theme) ? $theme : null);

        return $version;
    }

    /** Whether the version is a publish or a rollback: a checkpoint holds drafts nobody published. */
    public function wasLive(int $versionId): bool
    {
        return in_array($this->versions->kind($versionId), [SiteVersion::PUBLISH, SiteVersion::ROLLBACK], true);
    }

    /**
     * Layers a rollback to the version would change on the live site.
     *
     * @return list<string>
     * @throws \InvalidArgumentException
     */
    public function differing(int $versionId): array
    {
        $snapshot = $this->snapshot($versionId, live: true);
        $rows = $this->layers->all();

        return array_values(array_filter(
            array_keys($rows),
            static fn(string $layer): bool => ( $snapshot[$layer] ?? null ) !== $rows[$layer]['published'],
        ));
    }

    /**
     * @param list<string>|null $layers null = every dirty layer
     * @param list<int> $pages section pages whose draft goes back to the live document
     */
    public function discard(?array $layers = null, array $pages = []): void
    {
        $rows = $this->layers->all();

        foreach (array_intersect(SiteLayers::LAYERS, $layers ?? $this->layers->dirty()) as $layer) {
            $row = $rows[$layer];
            $this->layers->reset($layer, self::draftOf($layer, $row['published']), $row['published'], $row['revision']);
        }

        foreach ($pages as $id) {
            $this->pages?->discardDraft($id, $this->page($id)->revision);
        }

        $this->sweepScripts();
    }

    /**
     * Every version, checkpoints included.
     *
     * @return list<array{id: int, createdAt: string, userId: ?int, note: string, kind: string, name: string, layers: list<string>, summary: array}> newest first
     */
    public function history(int $limit = self::KEEP): array
    {
        return $this->versions->list($limit);
    }

    /**
     * What a publish would carry ({@see SiteDrafts::pending()}).
     *
     * @return array{layers: array<string, int>, pages: list<array{id: int, title: string, new: bool, blocks?: int, meta?: bool}>}
     */
    public function pending(): array
    {
        return $this->drafts->pending();
    }

    public function differsOn(?int $page): bool
    {
        return $this->drafts->differsOn($page);
    }

    private function publishPage(int $id): int
    {
        if ($this->pages === null) {
            throw new \InvalidArgumentException("Section page #{$id} cannot be published here.");
        }

        return $this->pages->publish($id, $this->page($id)->revision);
    }

    /** @mago-ignore analysis:missing-magic-method,mixed-assignment */
    private function page(int $id): SectionPage
    {
        $page = SectionPage::query()->where('id', $id)->fetchOne();

        return $page instanceof SectionPage ? $page : throw new \InvalidArgumentException("No section page #{$id}.");
    }

    /**
     * Every published section page's document as it is live now; nothing without the pages service.
     *
     * @return array<int, array{name: string, doc: array}>
     */
    private function liveDocs(): array
    {
        return $this->pages === null ? [] : PageDocuments::of($this->db, 'published');
    }

    /** @return array<string, array|string|null> */
    private function snapshot(int $versionId, bool $live = false): array
    {
        // @mago-expect analysis:mixed-assignment — decoded JSON, narrowed below
        $stored = $this->versions->state($versionId)['layers'] ?? null;

        if (!is_array($stored) || $live && !$this->wasLive($versionId)) {
            throw new \InvalidArgumentException("Site version #{$versionId} does not exist.");
        }

        $layers = [];

        foreach (SiteLayers::LAYERS as $layer) {
            $layers[$layer] = self::layerValue($stored[$layer] ?? null);
        }

        return $layers;
    }

    /** @mago-ignore analysis:mixed-method-access */
    private function after(?array $theme): void
    {
        try {
            if ($theme !== null && $this->skins !== null) {
                $this->skins->write($theme);
            }

            cache()->deleteImmediately(CacheKeys::STUDIO_SITE_PUBLISHED);
            \Flute\Core\Kernel\PageCacheStore::flush();
        } catch (\Throwable $e) {
            // Published rows are already committed; the sheet and caches rebuild lazily.
            if (function_exists('logs')) {
                logs()->warning('Studio publish: post-commit step failed — ' . $e->getMessage());
            }
        } finally {
            $this->sweepScripts();
        }
    }

    /** A script that is no longer the draft or the live one leaves no file a URL could still read. */
    private function sweepScripts(): void
    {
        try {
            ( new SiteScript($this->layers) )->sweep();
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('Studio: old site script files were not removed — ' . $e->getMessage());
            }
        }
    }

    /**
     * Cycle DBAL sits outside the analysed sources, so its calls stay in the methods below.
     *
     * @param callable(): int $work
     * @mago-ignore analysis:invalid-method-access,mixed-assignment
     */
    private function transaction(callable $work): int
    {
        // Read committed: the version row written last sees versions saved since the publish began, never error 1020.
        $result = $this->db->transaction($work, DriverInterface::ISOLATION_READ_COMMITTED);

        return self::int($result);
    }

    /** The draft a stored or published layer value comes back as. */
    /** Inserts going live are a write of every visitor's page: HTML code new to it takes the HTML right. */
    private static function guardInserts(array|string|null $live, array|string|null $next): void
    {
        InsertStore::guard(InsertStore::clean($live ?? []), InsertStore::clean($next ?? []), HtmlSection::mayWrite());
    }

    public static function draftOf(string $layer, array|string|null $published): array|string
    {
        if ($published === null) {
            return SiteLayers::blank($layer);
        }

        return is_array($published) ? SkinPublisher::strip($published) : $published;
    }

    private static function layerValue(mixed $value): array|string|null
    {
        return is_array($value) || is_string($value) ? $value : null;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
