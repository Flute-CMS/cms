<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\SiteVersion;

/**
 * Page documents of `site_versions` as a chain: a row stores the documents that changed since the newest row of its
 * family (`base`), the pages gone since (`removed`) and how far it is from a row holding them all (`depth`).
 */
final class VersionChain
{
    /** Every FULL_EVERY-th row of a chain holds every document, so a read walks at most that many rows. */
    private const FULL_EVERY = 10;

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
    ) {
    }

    /**
     * The stored form of a state: the documents that differ from the newest row of the same chain, ids of the pages
     * gone since, and that row's id. A row with no documents to compare against, or the FULL_EVERY-th, keeps them all.
     * The base row stays locked until the caller's transaction ends, so retention cannot delete it before the new
     * row is there to be found.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    public function delta(string $kind, array $state): array
    {
        if (!is_array($state['docs'] ?? null)) {
            return $state;
        }

        $newest = $this->db
            ->select('id')
            ->from(VersionStore::TABLE)
            ->where('kind', 'IN', new \Cycle\Database\Injection\Parameter(self::chain($kind)))
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->run()
            ->fetchColumn();
        $base = is_numeric($newest) ? $this->snapshot((int) $newest, lock: true) : [];
        $depth = is_int($base['depth'] ?? null) ? $base['depth'] + 1 : 1;
        $previous = is_array($base['docs'] ?? null) && $depth < self::FULL_EVERY ? $this->resolve($base, $kind) : null;

        if ($previous === null) {
            unset($state['base'], $state['removed'], $state['depth']);

            return $state;
        }

        $before = self::docsOf($previous);
        $now = self::docsOf($state);
        $docs = [];

        foreach ($now as $id => $page) {
            if (( $before[$id] ?? null ) !== $page) {
                $docs[$id] = $page;
            }
        }

        return [
            'docs' => (object) $docs,
            'removed' => array_values(array_diff(array_keys($before), array_keys($now))),
            'base' => (int) $newest,
            'depth' => $depth,
        ] + $state;
    }

    /**
     * The stored row with every document back: walks `base` to a row that holds them all and applies each delta.
     *
     * @return array|null null when a row of the walk is gone: the documents cannot be put back
     */
    public function resolve(array $snapshot, string $kind): ?array
    {
        if (!isset($snapshot['base'])) {
            return $snapshot;
        }

        $rows = $this->walk(self::int($snapshot['base']), $kind, self::int($snapshot['depth'] ?? self::FULL_EVERY));
        $deltas = [];
        $row = $snapshot;

        while (isset($row['base'])) {
            if (count($deltas) >= self::FULL_EVERY) {
                return null;
            }

            $deltas[] = $row;
            $base = self::int($row['base']);
            $row = $rows[$base] ?? $this->snapshot($base);

            if ($row === []) {
                return null;
            }
        }

        $docs = self::docsOf($row);

        foreach (array_reverse($deltas) as $delta) {
            foreach (is_array($delta['removed'] ?? null) ? $delta['removed'] : [] as $gone) {
                unset($docs[self::int($gone)]);
            }

            $docs = self::docsOf($delta) + $docs;
        }

        ksort($docs);
        unset($snapshot['base'], $snapshot['removed'], $snapshot['depth']);
        $snapshot['docs'] = $docs;

        return $snapshot;
    }

    /**
     * The rows a walk from `$base` reads, in one query: a base is the newest row of its family below the row, so the
     * chain is the family's newest rows from there down. Two rows written at once on one base leave a gap the walk
     * reads on its own.
     *
     * @return array<int, array> id => snapshot
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    private function walk(int $base, string $kind, int $depth): array
    {
        $rows = [];

        foreach ($this->db
            ->select(['id', 'snapshot'])
            ->from(VersionStore::TABLE)
            ->where('id', '<=', $base)
            ->where('kind', 'IN', new \Cycle\Database\Injection\Parameter(self::chain($kind)))
            ->orderBy('id', 'DESC')
            ->limit(min(max($depth, 1), self::FULL_EVERY) + 1)
            ->fetchAll() as $row) {
            if (is_array($row)) {
                $rows[self::int($row['id'] ?? null)] = self::json($row['snapshot'] ?? null);
            }
        }

        return $rows;
    }

    /**
     * @return array<int, mixed> page id => its stored entry
     * @mago-ignore analysis:mixed-assignment
     */
    private static function docsOf(array $snapshot): array
    {
        $out = [];

        foreach (is_array($snapshot['docs'] ?? null) ? $snapshot['docs'] : [] as $id => $page) {
            $out[(int) $id] = $page;
        }

        return $out;
    }

    /**
     * Publishes and rollbacks hold live documents, checkpoints drafts: each family is a chain of its own.
     *
     * @return list<string>
     */
    private static function chain(string $kind): array
    {
        return (
            $kind === SiteVersion::PUBLISH || $kind === SiteVersion::ROLLBACK
                ? [SiteVersion::PUBLISH, SiteVersion::ROLLBACK]
                : [SiteVersion::CHECKPOINT, SiteVersion::AUTO]
        );
    }

    public static function encode(array $snapshot): string
    {
        return (string) json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Locks the rows about to go and writes every document into each other row that builds on one of them: two
     * versions written at once may share a base, so every row naming it is found, not only the next one.
     *
     * @param list<int> $ids
     * @return list<int> the ids still there, safe to delete in the same transaction
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    public function detach(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // Locking the rows waits for every writer that took one of them as its base, so its row is committed below.
        $gone = $kinds = [];
        foreach ($this->db
            ->select(['id', 'kind'])
            ->from(VersionStore::TABLE)
            ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($ids))
            ->forUpdate()
            ->fetchAll() as $row) {
            $gone[self::int(is_array($row) ? $row['id'] ?? null : null)] = true;
            $kinds = [...$kinds, ...self::chain(is_array($row) && is_string($row['kind'] ?? null) ? $row['kind'] : '')];
        }

        if ($gone === []) {
            return [];
        }

        // ponytail: one LIKE scan of the newer rows of these chains per trim; a `base_id` column with an index when it shows up
        $query = $this->db
            ->select(['id', 'kind', 'snapshot'])
            ->from(VersionStore::TABLE)
            ->where('id', '>', min(array_keys($gone)))
            ->where('kind', 'IN', new \Cycle\Database\Injection\Parameter(array_values(array_unique($kinds))))
            ->where(static function ($q) use ($gone): void {
                foreach (array_keys($gone) as $id) {
                    $q->orWhere('snapshot', 'LIKE', '%"base":' . $id . ',%');
                }
            });

        foreach ($query->orderBy('id')->forUpdate()->fetchAll() as $child) {
            $next = is_array($child) ? self::int($child['id'] ?? null) : 0;
            $snapshot = is_array($child) ? self::json($child['snapshot'] ?? null) : [];

            if (!isset($gone[$next]) && isset($gone[self::int($snapshot['base'] ?? null)])) {
                $this->materialize($next, $snapshot, is_string($child['kind'] ?? null) ? $child['kind'] : '');
            }
        }

        return array_keys($gone);
    }

    /**
     * Writes every document into a delta row. A row whose chain is already broken stays as it is.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access
     */
    public function materialize(int $id, array $snapshot, string $kind): bool
    {
        $full = $this->resolve($snapshot, $kind);

        if ($full === null) {
            return false;
        }

        $full['docs'] = (object) self::docsOf($full);
        $this->db
            ->update(VersionStore::TABLE, ['snapshot' => self::encode($full)])
            ->where('id', $id)
            ->run();

        return true;
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    private function snapshot(int $id, bool $lock = false): array
    {
        $query = $this->db->select('snapshot')->from(VersionStore::TABLE)->where('id', $id);
        $row = ( $lock ? $query->forUpdate() : $query )->run()->fetch();

        return is_array($row) ? self::json($row['snapshot'] ?? null) : [];
    }

    private static function json(mixed $raw): array
    {
        $value = is_string($raw) ? json_decode($raw, true) : null; // @mago-expect analysis:mixed-assignment — narrowed below

        return is_array($value) ? $value : [];
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
