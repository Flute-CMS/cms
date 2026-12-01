<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Events\CommentRemoved;
use Flute\Core\Support\RequestMemo;

/**
 * Reads comments only: counts, latest, by author. Writes go through CommentWriter, which checks access and limits.
 */
final class Comments
{
    public const TABLE = 'comments';

    /** Comments everyone may see, replies included. */
    public function count(string $type, string $subjectId): int
    {
        return $this->counts($type, [$subjectId])[$subjectId] ?? 0;
    }

    /**
     * The same for a whole list of objects, in one read.
     *
     * @param list<int|string> $subjectIds
     * @return array<string, int> every asked id is present
     */
    public function counts(string $type, array $subjectIds): array
    {
        $ids = array_values(array_unique(array_map(strval(...), $subjectIds)));
        if ($ids === []) {
            return [];
        }

        // A list shows the numbers, then the thread of one of its objects asks again.
        $known = RequestMemo::many(
            self::MEMO,
            array_map(static fn(string $id): string => $type . '|' . $id, $ids),
            function (array $keys) use ($type): array {
                $found = [];
                foreach ($this->read($type, array_map(static fn($k): string => substr(
                    (string) $k,
                    strlen($type) + 1,
                ), $keys)) as $id => $n) {
                    $found[$type . '|' . $id] = $n;
                }

                return $found;
            },
            0,
        );
        $counts = [];
        foreach ($ids as $id) {
            $counts[$id] = (int) $known[$type . '|' . $id];
        }

        return $counts;
    }

    /** Comment change hook: forgets the per-request counts so they are read again. */
    public static function changed(): void
    {
        RequestMemo::forget(self::MEMO);
    }

    private const MEMO = 'discussion.comment-counts';

    /**
     * @param list<string> $ids
     * @return array<string, int>
     */
    private function read(string $type, array $ids): array
    {
        $counts = array_fill_keys($ids, 0);
        $rows = db()
            ->select('subject_id', new Fragment('COUNT(*) AS total'))
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', 'IN', new Parameter($ids))
            ->where('status', Comment::PUBLISHED)
            ->where('deleted_at', null)
            ->where(static fn($q) => $q->where('parent_id', null)->orWhere(
                'parent_id',
                'IN',
                self::openParents($type, $ids),
            ))
            ->groupBy('subject_id')
            ->fetchAll();
        foreach ($rows as $row) {
            $counts[(string) $row['subject_id']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * The newest top-level comments everyone may see.
     *
     * @return list<Comment>
     */
    public function latest(string $type, string $subjectId, int $limit = 5): array
    {
        return array_values(
            Comment::query()
                ->where('subjectType', $type)
                ->where('subjectId', $subjectId)
                ->where('parentId', null)
                ->where('status', Comment::PUBLISHED)
                ->where('deletedAt', null)
                ->orderBy('id', 'DESC')
                ->limit(max(1, min($limit, 50)))
                ->fetchAll(),
        );
    }

    /**
     * What a user wrote, newest first, whatever its state: for staff screens only.
     *
     * @return list<Comment>
     */
    public function byAuthor(User $author, ?string $type = null, int $limit = 20, ?int $beforeId = null): array
    {
        $query = Comment::query()->where('userId', $author->id)->where('deletedAt', null);
        if ($type !== null) {
            $query->where('subjectType', $type);
        }
        if ($beforeId !== null) {
            $query->where('id', '<', $beforeId);
        }

        return array_values(
            $query
                ->orderBy('id', 'DESC')
                ->limit(max(1, min($limit, 100)))
                ->fetchAll(),
        );
    }

    /** The object is gone: its thread and the reactions on those comments go with it. */
    public function purge(string $type, string $subjectId): void
    {
        $rows = db()
            ->select('id', 'user_id')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', $subjectId)
            ->fetchAll();
        if ($rows === []) {
            return;
        }

        $ids = array_map(static fn(array $row): string => (string) $row['id'], $rows);
        db()->delete(self::TABLE)->where('subject_type', $type)->where('subject_id', $subjectId)->run();
        self::changed();
        db()
            ->delete(Reactions::TABLE)
            ->where('subject_type', Reactions::COMMENT)
            ->where('subject_id', 'IN', new Parameter($ids))
            ->run();
        foreach ($rows as $row) {
            events()->dispatch(
                new CommentRemoved(
                    (int) $row['id'],
                    $type,
                    $subjectId,
                    $row['user_id'] === null ? null : (int) $row['user_id'],
                    'purge',
                    'deleted',
                ),
                CommentRemoved::NAME,
            );
        }
    }

    /**
     * Top-level comments whose replies are open to everyone: a reply under a hidden or a
     * waiting parent is not counted and not shown.
     *
     * @param list<string> $subjectIds
     */
    public static function openParents(string $type, array $subjectIds): SelectQuery
    {
        return db()
            ->select('id')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', 'IN', new Parameter($subjectIds))
            ->where('parent_id', null)
            ->where('status', Comment::PUBLISHED);
    }
}
