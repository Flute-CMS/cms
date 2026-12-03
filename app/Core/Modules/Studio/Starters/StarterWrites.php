<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Site\SiteLayers;

/**
 * What one starter apply wrote. A failure takes back exactly that, a publish takes live nothing of anyone else's:
 * every check is a compare on the revision this apply left.
 */
final class StarterWrites
{
    /** @var array<string, array{at: int, ours: bool}> */
    private array $layers = [];

    /** @var array<int, array{at: int, created: bool, doc: array}> */
    private array $pages = [];

    /**
     * @param array<string, int> $base layer revisions before the apply
     * @param list<string> $dirty layers with unpublished edits before the apply
     */
    public function __construct(
        private readonly array $base,
        private readonly array $dirty,
    ) {
    }

    public static function of(SiteLayers $layers): self
    {
        return new self(array_map(static fn(array $row): int => $row['revision'], $layers->all()), $layers->dirty());
    }

    /** A write that did not start where this apply last left the layer means someone else wrote in between. */
    public function layer(string $layer, int $before, int $after): void
    {
        $last = $this->layers[$layer] ?? ['at' => $this->base[$layer] ?? -1, 'ours' => true];
        $this->layers[$layer] = ['at' => $after, 'ours' => $last['ours'] && $last['at'] === $before];
    }

    /** @param array $doc the draft before this apply (unused for a page it created) */
    public function page(int $id, int $at, bool $created, array $doc = []): void
    {
        $this->pages[$id] = [
            'at' => $at,
            'created' => $created || ( $this->pages[$id]['created'] ?? false ),
            'doc' => $this->pages[$id]['doc'] ?? $doc,
        ];
    }

    /**
     * Whether the layer's draft is still exactly this apply's write; `$merged` = the write kept the rest of the draft,
     * so unpublished edits made before the apply would go live with it.
     */
    public function solely(string $layer, int $current, bool $merged): bool
    {
        $own = $this->layers[$layer] ?? null;

        return (
            $own !== null
            && $own['ours']
            && $own['at'] === $current
            && !( $merged && in_array($layer, $this->dirty, true) )
        );
    }

    /** @return list<int> */
    public function pages(): array
    {
        return array_keys($this->pages);
    }

    public function pageAt(int $id): ?int
    {
        return $this->pages[$id]['at'] ?? null;
    }

    /**
     * Layers back to the checkpoint, pages to their previous draft, created pages deleted — each only while this
     * apply's write is still the latest, so another editor's later save is never overwritten.
     *
     * @return list<string> what stays written (`layer:<name>`, `page:<id>`)
     */
    public function rewind(?SiteVersions $versions, SectionPageService $pages, int $checkpoint): array
    {
        $kept = [];
        $expected = [];

        foreach ($this->layers as $layer => $write) {
            if ($write['ours']) {
                $expected[$layer] = $write['at'];
            } else {
                $kept[] = 'layer:' . $layer;
            }
        }

        if ($expected !== []) {
            try {
                $restored = $versions?->restore(
                    $checkpoint,
                    static fn(string $layer): bool => isset($expected[$layer]),
                    false,
                    false,
                    $expected,
                );
                $skipped = $restored === null
                    ? array_keys($expected)
                    : array_map(static fn(string $key): string => substr($key, strlen('layer:')), $restored['skipped']);
            } catch (\Throwable $e) {
                logs('sections')->warning('studio.starter_rewind_failed', ['error' => $e->getMessage()]);
                $skipped = array_keys($expected);
            }

            foreach (array_intersect($skipped, array_keys($expected)) as $layer) {
                $kept[] = 'layer:' . $layer;
            }
        }

        foreach ($this->pages as $id => $page) {
            try {
                if ($page['created']) {
                    $pages->delete($id, $page['at']);
                } else {
                    $pages->revertDraft($id, $page['doc'], $page['at']);
                }
            } catch (\Throwable) {
                $kept[] = 'page:' . $id;
            }
        }

        return array_values(array_unique($kept));
    }
}
