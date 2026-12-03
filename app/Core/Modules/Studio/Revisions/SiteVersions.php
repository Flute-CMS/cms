<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Studio\Wire\StudioContentSurface;

/**
 * Checkpoints of the draft and restores of any version. A restore only writes the draft, after a checkpoint, so it can be undone.
 * Restored texts and inserts go back through their own validation, CSS through the sanitizer.
 */
final class SiteVersions
{
    /** The reason of a layer left alone because this editor may not write it. */
    public const DENIED = 'denied';

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly SiteLayers $layers,
        private readonly VersionStore $store,
        private readonly TextOverrides $texts,
        private readonly InsertStore $inserts,
        private readonly ?SectionPageService $pages = null,
        private readonly ?BlockOverrideStore $blocks = null,
        private readonly ?SkeletonStore $skeleton = null,
    ) {
    }

    public function store(): VersionStore
    {
        return $this->store;
    }

    /** The draft as it is now: every layer and every section page's draft document. */
    public function checkpoint(string $kind = SiteVersion::CHECKPOINT, ?string $name = null, string $note = ''): int
    {
        return $this->store->record($kind, $this->draftState(), [], $note, $name);
    }

    /** An automatic checkpoint (before Flute AI acts on its own); none when the draft equals the last version. */
    public function auto(string $note): int
    {
        $state = $this->draftState();
        $summary = VersionSummary::of($state, $this->store->latest(false));

        if (!$summary['first'] && $summary['layers'] === [] && $summary['pages'] === []) {
            return 0;
        }

        return $this->store->record(SiteVersion::AUTO, $state, [], $note);
    }

    /**
     * @param callable(string): bool $canLayer whether this editor may write the layer
     * @param array<string, int> $expected per layer, the revision the write must still find (a newer one is skipped); default = the current one
     * @return array{checkpoint: int, layers: list<string>, pages: list<int>, skipped: list<string>, reasons: array<string, string>}|null null = no such version
     * @mago-ignore analysis:mixed-assignment — a stored version is untyped JSON, narrowed where read
     */
    public function restore(
        int $id,
        callable $canLayer,
        bool $canPages,
        bool $checkpoint = true,
        array $expected = [],
    ): ?array {
        $state = $this->store->state($id);

        if ($state === null) {
            return null;
        }

        $stored = is_array($state['layers'] ?? null) ? $state['layers'] : [];
        $rows = $this->layers->all();
        $same = true;
        // One read for the comparison and the checkpoint: a page edited after it is not overwritten (restorePages()).
        $now = $canPages || $checkpoint ? $this->draftState() : null;
        $current = $canPages && $now !== null ? VersionSummary::docs($now) : [];

        // Not `$stored`: that is the layers, read again below.
        foreach ($canPages ? VersionSummary::docs($state) : [] as $page => $version) {
            $same = $same && ( !isset($current[$page]) || $current[$page]['doc'] === $version['doc'] );
        }

        foreach ($stored as $layer => $value) {
            $same =
                $same
                && (
                    !isset($rows[(string) $layer])
                    || !$canLayer((string) $layer)
                    || SitePublisher::draftOf((string) $layer, is_array($value) || is_string($value) ? $value : null)
                    === $rows[(string) $layer]['draft']
                );
        }

        if (!$same && HtmlSection::mayWrite()) {
            $this->confirmHtml($stored, $rows, $canLayer, $canPages ? VersionSummary::docs($state) : [], $current);
        }

        // Nothing would change: no write, and no checkpoint that would only repeat the draft.
        $before =
            $checkpoint && !$same && $now !== null
                ? $this->store->record(SiteVersion::AUTO, $now, [], 'restore:' . $id)
                : 0;
        $result = ['checkpoint' => $before, 'layers' => [], 'pages' => [], 'skipped' => [], 'reasons' => []];

        foreach (SiteLayers::LAYERS as $layer) {
            if (!array_key_exists($layer, $stored)) {
                continue;
            }

            $value = $stored[$layer];
            $draft = SitePublisher::draftOf($layer, is_array($value) || is_string($value) ? $value : null);

            if ($draft === $rows[$layer]['draft']) {
                continue;
            }

            // Said, not silent: "restored" must not read as if the whole version came back.
            if (!$canLayer($layer)) {
                $result['skipped'][] = 'layer:' . $layer;
                $result['reasons']['layer:' . $layer] = self::DENIED;

                continue;
            }

            try {
                $this->rewind($layer, $draft, $expected[$layer] ?? $rows[$layer]['revision']);
                $result['layers'][] = $layer;
            } catch (ElevationRequiredException $e) {
                throw $e;
            } catch (\Throwable $e) {
                self::skip($result, 'layer:' . $layer, $e);
            }
        }

        if ($canPages && $this->pages !== null) {
            $this->restorePages(VersionSummary::docs($state), $current, $result);
        }

        return $result;
    }

    /**
     * Which of `$layers` a restore of version `$id` would change in the draft.
     *
     * @param list<string> $layers
     * @return list<string>
     */
    public function changes(int $id, array $layers): array
    {
        $stored = $this->store->state($id)['layers'] ?? [];
        $rows = $this->layers->all();

        return array_values(array_filter($layers, static function (string $layer) use ($stored, $rows): bool {
            if (!is_array($stored) || !array_key_exists($layer, $stored) || !isset($rows[$layer])) {
                return false;
            }

            $value = $stored[$layer];

            return (
                SitePublisher::draftOf($layer, is_array($value) || is_string($value) ? $value : null)
                !== $rows[$layer]['draft']
            );
        }));
    }

    /**
     * A stored version as a read-only site; null when it is gone.
     *
     * @mago-ignore analysis:mixed-assignment — a stored version is untyped JSON, narrowed below
     */
    public function frozen(int $id, bool $shared = false): ?FrozenSite
    {
        $state = $this->store->state($id);

        if ($state === null) {
            return null;
        }

        $layers = [];

        foreach (SiteLayers::LAYERS as $layer) {
            $value = $state['layers'][$layer] ?? null;
            $layers[$layer] = is_array($value) || is_string($value) ? $value : SiteLayers::blank($layer);
        }

        return new FrozenSite(
            $layers,
            array_map(static fn(array $page): array => $page['doc'], VersionSummary::docs($state)),
            $shared,
            $id,
        );
    }

    /** The live draft as a read-only site (a share link without a pinned version). */
    public function frozenDraft(): FrozenSite
    {
        $docs = [];

        foreach (PageDocuments::of($this->db, 'draft') as $id => $page) {
            $docs[(int) $id] = $page['doc'];
        }

        return new FrozenSite($this->layers->drafts(), $docs, true);
    }

    /** @return array{layers: array<string, array|string>, docs: array<int, array{name: string, doc: array}>} */
    public function draftState(): array
    {
        return [
            'layers' => $this->layers->drafts(),
            'docs' => $this->pages === null ? [] : PageDocuments::of($this->db, 'draft'),
        ];
    }

    /**
     * HTML code the restore would bring back asks for a confirmed login before the checkpoint and the
     * first write, not halfway through them.
     *
     * @param array<array-key, mixed> $stored the version's layers
     * @param array<string, array{draft: array|string}> $rows
     * @param callable(string): bool $canLayer
     * @param array<int, array{name: string, doc: array}> $docs
     * @param array<int, array{name: string, doc: array}> $current
     * @throws \Flute\Core\Exceptions\ElevationRequiredException
     */
    private function confirmHtml(array $stored, array $rows, callable $canLayer, array $docs, array $current): void
    {
        $inserts = $stored[InsertStore::LAYER] ?? null;

        if (
            ( is_array($inserts) || is_string($inserts) )
            && isset($rows[InsertStore::LAYER])
            && $canLayer(InsertStore::LAYER)
        ) {
            InsertStore::guard(
                InsertStore::clean($rows[InsertStore::LAYER]['draft']),
                InsertStore::clean(SitePublisher::draftOf(InsertStore::LAYER, $inserts)),
                true,
            );
        }

        foreach ($docs as $id => $page) {
            if (isset($current[$id])) {
                HtmlSection::guard(
                    is_array($current[$id]['doc']['sections'] ?? null) ? $current[$id]['doc']['sections'] : [],
                    is_array($page['doc']['sections'] ?? null) ? $page['doc']['sections'] : [],
                    true,
                );
            }
        }
    }

    /**
     * @param array<int, array{name: string, doc: array}> $docs the version's pages
     * @param array<int, array{name: string, doc: array}> $seen the drafts the checkpoint holds
     * @param array{checkpoint: int, layers: list<string>, pages: list<int>, skipped: list<string>, reasons: array<string, string>} $result
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    private function restorePages(array $docs, array $seen, array &$result): void
    {
        $current = [];

        foreach ($this->db->select(['id', 'draft', 'revision'])->from(PageDocuments::TABLE)->fetchAll() as $row) {
            $doc = is_array($row) && is_string($row['draft'] ?? null) ? json_decode($row['draft'], true) : null;

            if (is_array($doc) && is_numeric($row['id'] ?? null)) {
                $current[(int) $row['id']] = [
                    'doc' => $doc,
                    'revision' => is_numeric($row['revision'] ?? null) ? (int) $row['revision'] : 0,
                ];
            }
        }

        foreach ($docs as $id => $page) {
            if (!isset($current[$id]) || $current[$id]['doc'] === $page['doc']) {
                continue; // a page deleted since then is not brought back
            }

            // Edited after the checkpoint: that edit is in no version, so it is not overwritten.
            if (( $seen[$id]['doc'] ?? null ) !== $current[$id]['doc']) {
                $result['skipped'][] = 'page:' . $id;

                continue;
            }

            try {
                HtmlSection::guard(
                    is_array($current[$id]['doc']['sections'] ?? null) ? $current[$id]['doc']['sections'] : [],
                    is_array($page['doc']['sections'] ?? null) ? $page['doc']['sections'] : [],
                    HtmlSection::mayWrite(),
                );
                $this->pages?->saveDraft($id, $page['doc'], $current[$id]['revision']);
                $result['pages'][] = $id;
            } catch (ElevationRequiredException $e) {
                throw $e;
            } catch (\Throwable $e) {
                self::skip($result, 'page:' . $id, $e);
            }
        }
    }

    /**
     * A refusal the editor can act on (a forked variant still in use, an invalid document) keeps its
     * reason; anything else is only named.
     *
     * @param array{checkpoint: int, layers: list<string>, pages: list<int>, skipped: list<string>, reasons: array<string, string>} $result
     */
    private static function skip(array &$result, string $key, \Throwable $e): void
    {
        $result['skipped'][] = $key;

        if ($e instanceof \InvalidArgumentException || $e instanceof SectionDocumentException) {
            $result['reasons'][$key] = StudioContentSurface::reason($e);
        }
    }

    /** @throws \Throwable whatever the layer's own write refuses */
    private function rewind(string $layer, array|string $draft, int $revision): void
    {
        match ($layer) {
            TextOverrides::LAYER => $this->texts->restore($draft, $revision),
            InsertStore::LAYER => $this->inserts->restore($draft, $revision),
            BlockOverrideStore::LAYER => $this->blocks?->restore(
                $draft,
                $revision,
            ) ?? throw new \InvalidArgumentException('the blocks layer is restored only through its store'),
            SkeletonStore::LAYER => $this->skeleton?->restore($draft, $revision) ?? throw new \InvalidArgumentException(
                'the skeleton layer is restored only through its store',
            ),
            SiteScript::LAYER => ( new SiteScript($this->layers) )->restore($draft, $revision),
            'css' => $this->layers->write(
                'css',
                CustomCssSanitizer::sanitize(is_string($draft) ? $draft : '', CustomCssSanitizer::MAX_SITE),
                $revision,
            ),
            default => $this->layers->write($layer, $draft, $revision),
        };
    }
}
