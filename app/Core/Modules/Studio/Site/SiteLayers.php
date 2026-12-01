<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Runtime\RequestMark;

/**
 * One row per layer with its own CAS revision, so a text edit never conflicts with a theme edit.
 * Dirty = revision != published_revision. Plain DBAL: no ORM heap to go stale between CAS writes.
 */
final class SiteLayers
{
    public const LAYERS = ['theme', 'frame', 'inserts', 'texts', 'css', 'components', 'blocks', 'skeleton', 'scripts'];

    public const TABLE = 'site_layers';

    private const STRING_LAYERS = ['css', 'scripts'];

    /** @var array{layer: string, draft: array|string, start: int, at: int}|null the layer {@see once()} is holding */
    private ?array $held = null;

    /**
     * The table as this request read it; a Studio page asks for its layers dozens of times.
     * Kept only inside one request, and dropped by every write made through this object.
     * @var array<string, array{draft: array|string, published: array|string|null, revision: int, publishedRevision: int}>|null
     */
    private ?array $read = null;

    private bool $inRequest = false;

    private readonly RequestMark $request;

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly ?LayerJournal $journal = null,
    ) {
        $this->request = new RequestMark();
    }

    public static function blank(string $layer): array|string
    {
        return in_array($layer, self::STRING_LAYERS, true) ? '' : [];
    }

    /** @return array{draft: array|string, published: array|string|null, revision: int, publishedRevision: int} */
    public function get(string $layer): array
    {
        $layer = self::known($layer);
        $row = $this->all()[$layer] ?? self::empty($layer);

        return $this->held !== null && $this->held['layer'] === $layer
            ? ['draft' => $this->held['draft'], 'revision' => $this->held['at']] + $row
            : $row;
    }

    /**
     * Every write `$work` makes to `$layer` lands as ONE revision — one compare-and-set, one journal step — or,
     * when it throws or the layer moved meanwhile, not at all. Inside, the layer reads as written so far.
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     * @throws StaleRevisionException
     */
    public function once(string $layer, \Closure $work): mixed
    {
        if ($this->held !== null) {
            return $work();
        }

        $row = $this->get($layer);
        $this->held = [
            'layer' => self::known($layer),
            'draft' => $row['draft'],
            'start' => $row['revision'],
            'at' => $row['revision'],
        ];

        try {
            $result = $work();
            $held = $this->held;
        } finally {
            $this->held = null;
        }

        if ($held['at'] !== $held['start']) {
            $this->write($layer, $held['draft'], $held['start']);
        }

        return $result;
    }

    /** @return array<string, array{draft: array|string, published: array|string|null, revision: int, publishedRevision: int}> */
    public function all(): array
    {
        if ($this->request->changed()) {
            $this->inRequest = true;
            $this->read = null;
        }

        if ($this->inRequest && $this->read !== null) {
            return $this->read;
        }

        $rows = [];

        foreach ($this->rows() as $row) {
            $layer = is_string($row['layer'] ?? null) ? $row['layer'] : '';

            if (in_array($layer, self::LAYERS, true)) {
                $rows[$layer] = [
                    'draft' => self::decode($layer, $row['draft'] ?? null) ?? self::blank($layer),
                    'published' => self::decode($layer, $row['published'] ?? null),
                    'revision' => self::int($row['revision'] ?? null),
                    'publishedRevision' => self::int($row['published_revision'] ?? null),
                ];
            }
        }

        $out = [];

        foreach (self::LAYERS as $layer) {
            $out[$layer] = $rows[$layer] ?? self::empty($layer);
        }

        if ($this->inRequest) {
            $this->read = $out;
        }

        return $out;
    }

    /** @return array<string, array|string> */
    public function drafts(): array
    {
        $drafts = [];

        foreach ($this->all() as $layer => $row) {
            $drafts[$layer] = $row['draft'];
        }

        return $drafts;
    }

    /** @return array{revision: string, layers: array<string, array|string>} */
    public function published(): array
    {
        $layers = [];

        foreach ($this->all() as $layer => $row) {
            $layers[$layer] = $row['published'] ?? self::blank($layer);
        }

        return ['revision' => substr(md5(self::encode($layers)), 0, 12), 'layers' => $layers];
    }

    /** @return list<string> */
    public function dirty(): array
    {
        $dirty = [];

        foreach ($this->all() as $layer => $row) {
            if ($row['revision'] !== $row['publishedRevision']) {
                $dirty[] = $layer;
            }
        }

        return $dirty;
    }

    /**
     * Permission checks live in the layer's own editor, not here.
     *
     * @throws StaleRevisionException
     */
    public function write(string $layer, array|string $draft, int $expectedRevision): int
    {
        if ($this->held !== null && $this->held['layer'] === $layer) {
            if ($expectedRevision !== $this->held['at']) {
                throw new StaleRevisionException();
            }

            self::typed($layer, $draft);
            $this->held['draft'] = $draft;

            return ++$this->held['at'];
        }

        $before = $this->journal === null ? null : $this->get($layer);

        $this->apply(self::typed($layer, $draft), $expectedRevision, [
            'draft' => self::encode($draft),
            'revision' => $expectedRevision + 1,
        ]);

        if ($before !== null && $before['revision'] === $expectedRevision) {
            $this->journal?->remember($layer, $expectedRevision, $before['draft']);
        }

        $this->journal?->remember($layer, $expectedRevision + 1, $draft);

        return $expectedRevision + 1;
    }

    /** The draft this layer had at `$revision`, while the journal still holds it. */
    public function recall(string $layer, int $revision): array|string|null
    {
        return $this->journal?->recall(self::known($layer), $revision);
    }

    /**
     * `$clean` = the published value equals the current draft, so the layer
     * stops being dirty; a rollback that leaves the draft alone passes false.
     *
     * @throws StaleRevisionException
     */
    public function publish(
        string $layer,
        array|string|null $published,
        int $expectedRevision,
        bool $clean = true,
    ): void {
        $this->apply(self::known($layer), $expectedRevision, [
            'published' => $published === null ? null : self::encode($published),
            'published_revision' => $clean ? $expectedRevision : -1,
        ]);
    }

    /**
     * Draft and published set together: the layer ends clean.
     *
     * @throws StaleRevisionException
     */
    public function reset(string $layer, array|string $draft, array|string|null $published, int $expectedRevision): int
    {
        $this->apply(self::typed($layer, $draft), $expectedRevision, [
            'draft' => self::encode($draft),
            'published' => $published === null ? null : self::encode($published),
            'revision' => $expectedRevision + 1,
            'published_revision' => $expectedRevision + 1,
        ]);

        $this->journal?->remember($layer, $expectedRevision + 1, $draft);

        return $expectedRevision + 1;
    }

    /**
     * The layer as its owner left it is put aside and the one `$to` left is brought back (blank the first time).
     * The owner is recorded, so a repeated or late swap never parks one theme's layer as another's.
     *
     * @param string $from the owner while none is recorded yet
     * @throws StaleRevisionException
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment
     */
    public function swap(string $layer, string $from, string $to): void
    {
        $this->db->transaction(function () use ($layer, $from, $to): void {
            $owner = $this->parked(self::slot($layer, ''))['draft'] ?? null;
            $from = is_string($owner) ? $owner : $from;

            if ($from === $to) {
                return;
            }

            $this->read = null;
            $row = $this->get($layer);
            $back = $this->parked(self::slot($layer, $to));
            $draft = self::decode($layer, $back['draft'] ?? null) ?? self::blank($layer);
            $published = self::decode($layer, $back['published'] ?? null);
            $revision = $this->reset($layer, $draft, $published, $row['revision']);

            if (self::int($back['published_revision'] ?? null) !== 0) {
                $this->publish($layer, $published, $revision, clean: false);
            }

            $this->park(self::slot($layer, $from), [
                'draft' => self::encode($row['draft']),
                'published' => $row['published'] === null ? null : self::encode($row['published']),
                'published_revision' => $row['revision'] === $row['publishedRevision'] ? 0 : -1,
                'updated_at' => new \DateTimeImmutable(),
            ]);
            $this->park(self::slot($layer, ''), ['draft' => $to, 'published_revision' => 0]);
        });
        $this->read = null;
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    private function parked(string $slot): array
    {
        $row = $this->db
            ->select('draft', 'published', 'published_revision')
            ->from(self::TABLE)
            ->where('layer', $slot)
            ->run()
            ->fetch();

        return is_array($row) ? $row : [];
    }

    private function park(string $slot, array $values): void
    {
        $this->db->delete(self::TABLE, ['layer' => $slot])->run();
        $this->insert($values + ['layer' => $slot, 'revision' => 0]);
    }

    private static function slot(string $layer, string $name): string
    {
        return $layer . '@' . substr(md5($name), 0, 16);
    }

    private function apply(string $layer, int $expectedRevision, array $values): void
    {
        $values['updated_at'] = new \DateTimeImmutable();
        $values['updated_by'] = self::actor();
        $this->read = null;

        if ($this->update($layer, $expectedRevision, $values) > 0) {
            return;
        }

        // MySQL reports 0 affected rows for an UPDATE that changes nothing.
        $current = $this->revisionOf($layer);

        if ($current === $expectedRevision) {
            return;
        }

        if ($current !== null || $expectedRevision !== 0) {
            throw new StaleRevisionException();
        }

        try {
            $this->insert($values + ['layer' => $layer, 'draft' => self::encode(self::blank($layer))]);
        } catch (\Throwable) {
            throw new StaleRevisionException(); // a concurrent first write created the row
        }
    }

    /**
     * Cycle DBAL sits outside the analysed sources, so its calls stay in these four methods.
     *
     * @return list<array<array-key, mixed>>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    private function rows(): array
    {
        $rows = [];

        foreach ($this->db->select()->from(self::TABLE)->fetchAll() as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    private function update(string $layer, int $expectedRevision, array $values): int
    {
        $affected = $this->db->update(self::TABLE, $values, [
            'layer' => $layer,
            'revision' => $expectedRevision,
        ])->run();

        return self::int($affected);
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access */
    private function insert(array $values): void
    {
        $this->db->insert(self::TABLE)->values($values)->run();
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment */
    private function revisionOf(string $layer): ?int
    {
        $row = $this->db
            ->select('revision')
            ->from(self::TABLE)
            ->where('layer', $layer)
            ->run()
            ->fetch();

        return is_array($row) ? self::int($row['revision'] ?? null) : null;
    }

    /** @return array{draft: array|string, published: null, revision: int, publishedRevision: int} */
    private static function empty(string $layer): array
    {
        return ['draft' => self::blank($layer), 'published' => null, 'revision' => 0, 'publishedRevision' => 0];
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function known(string $layer): string
    {
        if (!in_array($layer, self::LAYERS, true)) {
            throw new \InvalidArgumentException("Unknown site layer '{$layer}'.");
        }

        return $layer;
    }

    private static function typed(string $layer, array|string $value): string
    {
        if (is_string($value) !== in_array(self::known($layer), self::STRING_LAYERS, true)) {
            throw new \InvalidArgumentException("Wrong value type for site layer '{$layer}'.");
        }

        return $layer;
    }

    private static function decode(string $layer, mixed $raw): array|string|null
    {
        if (!is_string($raw)) {
            return null;
        }

        $value = json_decode($raw, true); // @mago-expect analysis:mixed-assignment — JSON column, shape checked below

        if (in_array($layer, self::STRING_LAYERS, true)) {
            return is_string($value) ? $value : '';
        }

        return is_array($value) ? $value : [];
    }

    private static function encode(array|string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
