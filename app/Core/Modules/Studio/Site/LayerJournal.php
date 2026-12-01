<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Site;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Content\EditSurface;
use Flute\Core\Support\ElapsedTime;

/**
 * Every draft a layer has had, by revision, so undo can go back to one. Undo never takes a draft from the client.
 * Stored in `studio_journal` (not the cache) so undo survives `cache:clear` and deploys; pruned on write.
 */
final class LayerJournal
{
    public const TABLE = 'studio_journal';

    public const TTL = 43200;

    /** Revisions kept per layer: the client's undo stack is ≤ 100 steps of before/after pairs. */
    public const KEEP = 200;

    /** A larger draft is not journaled: undo past it is unavailable, editing is not. */
    public const MAX_BYTES = 4_000_000;

    /** @var array<string, array|string> */
    private array $memo = [];

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly bool $shared = true,
        private readonly ?DatabaseInterface $db = null,
    ) {
    }

    /** The journal key of a page or zone document. */
    public static function key(EditSurface $target): string
    {
        return $target->zone() !== '' ? 'zone.' . $target->zone() : 'page.' . $target->id();
    }

    public function remember(string $layer, int $revision, array|string $draft): void
    {
        $this->memo[$layer . '#' . $revision] = $draft;

        if (!$this->shared || $this->db === null) {
            return;
        }

        // A worker keeps this object for its whole life: the table holds the rest.
        if (count($this->memo) > self::KEEP) {
            $this->memo = array_slice($this->memo, -50, null, true);
        }

        try {
            $json = json_encode(
                $draft,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
            );

            if (strlen($json) > self::MAX_BYTES) {
                return;
            }

            $this->store($layer, $revision, $json);
            $this->prune($layer, $revision);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — DB hiccup: undo past this request is lost, editing is not
        }
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,non-existent-class-like */
    public function recall(string $layer, int $revision): array|string|null
    {
        $key = $layer . '#' . $revision;

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        if (!$this->shared || $this->db === null) {
            return null;
        }

        try {
            $row = $this->db
                ->select('draft')
                ->from(self::TABLE)
                ->where('layer', $layer)
                ->where('revision', $revision)
                ->where('created_at', '>=', self::edge())
                ->limit(1)
                ->run()
                ->fetch();
            $value = is_array($row) && is_string($row['draft'] ?? null) ? json_decode($row['draft'], true) : null;
        } catch (\Throwable) {
            return null;
        }

        return is_array($value) || is_string($value) ? $value : null;
    }

    /**
     * A revision holds one content (layer writes are CAS'd); a rewrite of the same pair refreshes it.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,non-existent-class-like
     */
    private function store(string $layer, int $revision, string $json): void
    {
        $now = new \DateTimeImmutable();
        $updated = $this->db?->update(
            self::TABLE,
            ['draft' => $json, 'created_at' => $now],
            [
                'layer' => $layer,
                'revision' => $revision,
            ],
        )->run();

        if ($updated > 0) {
            return;
        }

        try {
            $this->db
                ?->insert(self::TABLE)
                ->values([
                    'layer' => $layer,
                    'revision' => $revision,
                    'draft' => $json,
                    'created_at' => $now,
                ])
                ->run();
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a concurrent writer stored this pair first (or MySQL saw an unchanged row)
        }
    }

    /** @mago-ignore analysis:invalid-method-access,mixed-method-access,non-existent-class-like */
    private function prune(string $layer, int $revision): void
    {
        $this->db?->delete(self::TABLE, ['created_at' => ['<' => self::edge()]])->run();
        $this->db?->delete(self::TABLE, ['layer' => $layer, 'revision' => ['<=' => $revision - self::KEEP]])->run();
    }

    private static function edge(): \DateTimeImmutable
    {
        return ElapsedTime::shift(new \DateTimeImmutable(), -self::TTL);
    }
}
