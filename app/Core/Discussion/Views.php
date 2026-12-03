<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Expression;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Exceptions\TooManyRequestsException;

final class Views
{
    public const TABLE = 'subject_views';

    /** Seconds in which one visitor counts once per object. */
    public const WINDOW = 1800;

    /** @param string $visitor who opened it: an account id or an address */
    public function count(string $type, string|int $id, string $visitor): bool
    {
        $id = (string) $id;
        try {
            // A rule of the counter, not a rate limit: it holds even where throttling is switched off.
            throttler()->throttle(['views', $type, $id, $visitor], 1, self::WINDOW, 1, force: true);
        } catch (TooManyRequestsException) {
            return false;
        }
        $where = ['subject_type' => $type, 'subject_id' => $id];
        $one = ['views' => new Expression('views + 1')];
        if (db()->update(self::TABLE, $one, $where)->run() > 0) {
            return true;
        }
        try {
            db()
                ->insert(self::TABLE)
                ->values($where + ['views' => 1])
                ->run();
        } catch (ConstrainException) {
            // Another first view inserted the row between the two statements.
            db()->update(self::TABLE, $one, $where)->run();
        }

        return true;
    }

    /**
     * @param list<string|int> $ids
     * @return array<string, int> id => views, one read; an object never opened is absent
     */
    public function counts(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (db()
            ->select('subject_id', 'views')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', 'IN', new Parameter(array_map('strval', $ids)))
            ->fetchAll() as $row) {
            $out[(string) $row['subject_id']] = (int) $row['views'];
        }

        return $out;
    }

    public function purge(string $type, string|int $id): void
    {
        db()->delete(self::TABLE, ['subject_type' => $type, 'subject_id' => (string) $id])->run();
    }
}
