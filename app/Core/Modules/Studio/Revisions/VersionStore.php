<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Flute\Core\Database\Entities\SiteVersion;

/**
 * `site_versions`: every publish and checkpoint of the draft, immutable. A row holds every layer, but only the page
 * documents that changed since the previous row of its chain (`base`); state() and latest() put the whole site back
 * together. Rows written before that hold every document and read as they are.
 * Keeps the newest KEEP rows of each family (see trim()).
 * Plain DBAL: no ORM heap between the publish CAS writes.
 */
final class VersionStore
{
    public const TABLE = 'site_versions';

    public const KEEP = 50;

    public const NAME_MAX = 120;

    private const LOCK_SECONDS = 10;

    private readonly VersionChain $chain;

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly int $keep = self::KEEP,
    ) {
        $this->chain = new VersionChain($db);
    }

    /**
     * @param array $state `{layers, docs?, pages?}`: the whole site at this moment
     * @param list<string> $changed layers this publish moved
     */
    public function record(
        string $kind,
        array $state,
        array $changed = [],
        string $note = '',
        ?string $name = null,
    ): int {
        $previous = $this->latest($kind === SiteVersion::PUBLISH || $kind === SiteVersion::ROLLBACK);
        $name = $name === null ? null : mb_substr(trim($name), 0, self::NAME_MAX);

        $changed = array_values($changed);
        $summary = VersionSummary::of($state, $previous);

        return $this->transaction(function () use ($kind, $state, $changed, $summary, $note, $name): int {
            // Without the writers' lock nothing guarantees a base or a trim: the row holds every document, trims none.
            $serial = $this->lock();
            $snapshot = ( $serial ? $this->chain->delta($kind, $state) : $state )
            + ['changed' => $changed, 'summary' => $summary];

            $id = $this->insert([
                'created_at' => new \DateTimeImmutable(),
                'user_id' => self::actor(),
                'note' => mb_substr($note, 0, 255),
                'kind' => $kind,
                'name' => $name === '' ? null : $name,
                'snapshot' => VersionChain::encode($snapshot),
                'changed' => VersionChain::encode($changed),
                'summary' => VersionChain::encode($summary),
            ]);

            if ($serial) {
                $this->trim();
            }

            return $id;
        });
    }

    /**
     * @return list<array{id: int, createdAt: string, userId: ?int, note: string, kind: string, name: string, layers: list<string>, summary: array}> newest first
     */
    public function list(int $limit = self::KEEP): array
    {
        $out = [];
        $rows = $this->rows(max(1, $limit));
        $legacy = $this->legacyMeta($rows);

        foreach ($rows as $row) {
            $snapshot = $legacy[self::int($row['id'] ?? null)] ?? [
                'changed' => self::json($row['changed'] ?? null),
                'summary' => self::json($row['summary'] ?? null),
            ];

            $out[] = [
                'id' => self::int($row['id'] ?? null),
                'createdAt' => is_scalar($row['created_at'] ?? null) ? (string) $row['created_at'] : '',
                'userId' => is_numeric($row['user_id'] ?? null) ? (int) $row['user_id'] : null,
                'note' => is_string($row['note'] ?? null) ? $row['note'] : '',
                'kind' => is_string($row['kind'] ?? null) ? $row['kind'] : SiteVersion::PUBLISH,
                'name' => is_string($row['name'] ?? null) ? $row['name'] : '',
                'layers' => self::strings($snapshot['changed'] ?? null),
                'summary' => is_array($snapshot['summary'] ?? null) ? $snapshot['summary'] : [],
            ];
        }

        return $out;
    }

    /** @return array|null the stored site (`{layers, docs?, pages?, changed, summary}`), null when the version is gone */
    public function state(int $id): ?array
    {
        return $this->resolved($this->db->select(['kind', 'snapshot'])->from(self::TABLE)->where('id', $id));
    }

    /**
     * The newest stored site: of the publish family (publish/rollback) or of any kind.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,non-existent-class — Cycle DBAL sits outside the analysed sources
     */
    public function latest(bool $published): ?array
    {
        $query = $this->db->select(['kind', 'snapshot'])->from(self::TABLE);

        if ($published) {
            $query->where(
                'kind',
                'IN',
                new \Cycle\Database\Injection\Parameter([SiteVersion::PUBLISH, SiteVersion::ROLLBACK]),
            );
        }

        return $this->resolved($query->orderBy('id', 'DESC')->limit(1));
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,non-existent-class */
    private function resolved(\Cycle\Database\Query\SelectQuery $query): ?array
    {
        $row = $query->run()->fetch();
        $snapshot = is_array($row) ? self::json($row['snapshot'] ?? null) : [];
        $kind = is_array($row) && is_string($row['kind'] ?? null) ? $row['kind'] : '';

        return is_array($snapshot['layers'] ?? null) ? $this->chain->resolve($snapshot, $kind) : null;
    }

    /**
     * Version writers one at a time: each picks its base and trims only after the previous one is done. A MySQL
     * named lock is the connection's, so it is let go when the write is; PostgreSQL holds its own to the commit.
     *
     * @param callable(): int $work
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    private function transaction(callable $work): int
    {
        try {
            // Read committed: retention locks rows other writers committed after this transaction's first read.
            return self::int($this->db->transaction($work, DriverInterface::ISOLATION_READ_COMMITTED));
        } finally {
            if ($this->db->getDriver()->getType() === 'MySQL') {
                $this->db->query('SELECT RELEASE_LOCK(MD5(CONCAT(DATABASE(), ?)))', [$this->lockName()]);
            }
        }
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    private function lock(): bool
    {
        $type = $this->db->getDriver()->getType();

        if ($type === 'Postgres') {
            // A lock_timeout error would abort the caller's whole transaction, so the wait is polled instead.
            $deadline = microtime(true) + self::LOCK_SECONDS;

            do {
                $row = $this->db
                    ->query('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired', [$this->lockName()])
                    ->fetch();

                if (is_array($row) && in_array($row['acquired'] ?? null, [true, 't', '1', 1], true)) {
                    return true;
                }

                usleep(50_000);
            } while (microtime(true) < $deadline);

            return false;
        }

        if ($type !== 'MySQL') {
            return true;
        }

        $row = $this->db
            ->query('SELECT GET_LOCK(MD5(CONCAT(DATABASE(), ?)), ' . self::LOCK_SECONDS . ') AS acquired', [
                $this->lockName(),
            ])
            ->fetch();

        return is_array($row) && self::int($row['acquired'] ?? null) === 1;
    }

    private function lockName(): string
    {
        return '.' . $this->db->getPrefix() . self::TABLE . '.write';
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access */
    private function insert(array $values): int
    {
        return self::int($this->db->insert(self::TABLE)->values($values)->run());
    }

    /**
     * Each family keeps its newest KEEP rows: unnamed publishes and checkpoints; automatic ones (a starter or a
     * translation names its own, named or not, so they never push out a publish). A version a person named stays.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    private function trim(): void
    {
        $families = [
            [
                ['name', '=',  null],
                ['kind', '!=', SiteVersion::AUTO],
            ],
            [['kind', '=', SiteVersion::AUTO]],
        ];

        $ids = [];

        foreach ($families as $where) {
            $edge = $this->db->select('id')->from(self::TABLE);
            $doomed = $this->db->select('id')->from(self::TABLE);

            foreach ($where as [$column, $operator, $value]) {
                $edge->where($column, $operator, $value);
                $doomed->where($column, $operator, $value);
            }

            $row = $edge->orderBy('id', 'DESC')->offset($this->keep)->limit(1)->fetchAll()[0] ?? null;

            if (!isset($row['id'])) {
                continue;
            }

            foreach ($doomed->where('id', '<=', self::int($row['id']))->fetchAll() as $old) {
                $ids[] = self::int(is_array($old) ? $old['id'] ?? null : null);
            }
        }

        $gone = $this->chain->detach($ids);

        if ($gone !== []) {
            $this->db
                ->delete(self::TABLE)
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($gone))
                ->run();
        }
    }

    /**
     * @return list<array<array-key, mixed>>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    private function rows(int $limit): array
    {
        $query = $this->db->select([
            'id',
            'created_at',
            'user_id',
            'note',
            'kind',
            'name',
            'changed',
            'summary',
        ])->from(self::TABLE);
        $rows = [];

        foreach ($query->orderBy('id', 'DESC')->limit($limit)->fetchAll() as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Rows written before `changed`/`summary` had columns keep them only inside the snapshot.
     *
     * @param list<array<array-key, mixed>> $rows
     * @return array<int, array> id → snapshot
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    private function legacyMeta(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (( $row['changed'] ?? null ) === null) {
                $ids[] = self::int($row['id'] ?? null);
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach ($this->db
            ->select(['id', 'snapshot'])
            ->from(self::TABLE)
            ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($ids))
            ->fetchAll() as $row) {
            if (is_array($row)) {
                $out[self::int($row['id'] ?? null)] = self::json($row['snapshot'] ?? null);
            }
        }

        return $out;
    }

    /**
     * @return string|null the version's kind, null when it is gone
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    public function kind(int $id): ?string
    {
        $row = $this->db
            ->select('kind')
            ->from(self::TABLE)
            ->where('id', $id)
            ->run()
            ->fetch();

        return is_array($row) && is_string($row['kind'] ?? null) ? $row['kind'] : null;
    }

    private static function json(mixed $raw): array
    {
        $value = is_string($raw) ? json_decode($raw, true) : null; // @mago-expect analysis:mixed-assignment — narrowed below

        return is_array($value) ? $value : [];
    }

    /**
     * @return list<string>
     * @mago-ignore analysis:mixed-assignment
     */
    private static function strings(mixed $values): array
    {
        $out = [];

        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value)) {
                $out[] = $value;
            }
        }

        return $out;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function actor(): ?int
    {
        try {
            return function_exists('user') && user()->isLoggedIn() ? user()->getCurrentUser()?->id : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
