<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\ORM\Select;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;

/**
 * One page of a thread as the viewer may see it: a deleted comment stays as a placeholder while it has replies.
 * The number of reads does not depend on the page length.
 */
final class Thread
{
    public const ORDER_NEW = 'new';
    public const ORDER_OLD = 'old';
    public const ORDER_TOP = 'top';

    // ponytail: "popular" ranks the newest TOP_CAP top-level comments in memory; rank in SQL when threads outgrow it
    private const TOP_CAP = 300;

    private const PINNED_CAP = 5;

    // ponytail: replies of a page come in one read capped here; page the replies when threads outgrow it
    private const REPLY_CAP = 500;

    /**
     * @param ?int $cursor id of the last comment of the previous page; for ORDER_TOP how many were already shown
     * @param ?int $focusId a comment the address points at: its branch is returned even when off the page
     * @return array{pinned: list<Comment>, top: list<Comment>, replies: array<int, list<Comment>>, cursor: ?int, focus: ?int, rest: int}
     *     `rest` = top-level comments still not shown after this page
     */
    public function page(
        string $type,
        string $subjectId,
        ?User $viewer,
        bool $moderate,
        string $order = self::ORDER_NEW,
        int $limit = 20,
        ?int $cursor = null,
        ?int $focusId = null,
    ): array {
        $limit = max(1, min($limit, 100));
        $old = $order === self::ORDER_OLD;

        $pinned = [];
        if ($cursor === null) {
            $pinned = array_values(
                $this
                    ->live($type, $subjectId, $viewer, $moderate)
                    ->where('pinnedAt', '!=', null)
                    ->orderBy('pinnedAt', 'DESC')
                    ->limit(self::PINNED_CAP)
                    ->fetchAll(),
            );
        }

        $query = Comment::query()
            ->where('subjectType', $type)
            ->where('subjectId', $subjectId)
            ->where('parentId', null)
            ->where('pinnedAt', null)
            ->where(static function ($q) use ($type, $subjectId, $viewer, $moderate): void {
                $q->where(static function ($live) use ($viewer, $moderate): void {
                    $live->where('deletedAt', null);
                    self::visibility($live, $viewer, $moderate);
                })->orWhere(static function ($gone) use ($type, $subjectId): void {
                    $gone
                        ->where('deletedAt', '!=', null)
                        ->where('status', Comment::PUBLISHED)
                        ->where(
                            'id',
                            'IN',
                            db()
                                ->select('parent_id')
                                ->from(Comments::TABLE)
                                ->where('subject_type', $type)
                                ->where('subject_id', $subjectId)
                                ->where('parent_id', '!=', null)
                                ->where('status', Comment::PUBLISHED)
                                ->where('deleted_at', null),
                        );
                });
            });
        $rest = 0;
        if ($order === self::ORDER_TOP) {
            $ranked = $this->ranked(array_values($query->orderBy('id', 'DESC')->limit(self::TOP_CAP)->fetchAll()));
            $offset = max(0, (int) $cursor);
            $top = array_slice($ranked, $offset, $limit);
            $rest = max(0, count($ranked) - $offset - count($top));
            $next = $rest > 0 ? $offset + count($top) : null;
        } else {
            if ($cursor !== null) {
                $query->where('id', $old ? '>' : '<', $cursor);
            }
            $counted = clone $query;
            $top = array_values(
                $query
                    ->orderBy('id', $old ? 'ASC' : 'DESC')
                    ->limit($limit + 1)
                    ->fetchAll(),
            );
            $more = count($top) > $limit;
            $top = array_slice($top, 0, $limit);
            $next = $more ? $top[count($top) - 1]->id : null;
            if ($more) {
                $rest = max(1, $counted->count() - $limit);
            }
        }

        $focus = null;
        $focused = $focusId === null ? null : $this->focused($type, $subjectId, $focusId, $viewer, $moderate);
        if ($focused !== null) {
            $focus = $focusId;
            $known = array_map(static fn(Comment $c): int => $c->id, [...$pinned, ...$top]);
            if (!in_array($focused->id, $known, true)) {
                array_unshift($pinned, $focused);
            }
        }

        return [
            'pinned' => $pinned,
            'top' => $top,
            'replies' => $this->replies([...$pinned, ...$top], $viewer, $moderate),
            'cursor' => $next,
            'focus' => $focus,
            'rest' => $rest,
        ];
    }

    /**
     * One top-level comment with its replies, for redrawing it in place.
     *
     * @return ?array{top: Comment, replies: list<Comment>} null when the viewer sees nothing of it
     */
    public function branch(Comment $top, ?User $viewer, bool $moderate): ?array
    {
        $replies = $this->replies([$top], $viewer, $moderate)[$top->id] ?? [];
        if ($top->deletedAt !== null ? $replies === [] : !self::visible($top, $viewer, $moderate)) {
            return null;
        }

        return ['top' => $top, 'replies' => $replies];
    }

    public static function visible(Comment $comment, ?User $viewer, bool $moderate): bool
    {
        if ($comment->deletedAt !== null) {
            return false;
        }

        return (
            $moderate
            || $comment->status === Comment::PUBLISHED
            || $viewer !== null
            && $comment->userId === $viewer->id
        );
    }

    /** The top-level comment of the branch a comment belongs to. */
    public static function root(Comment $comment): ?Comment
    {
        return $comment->parentId === null ? $comment : Comment::findByPK($comment->parentId);
    }

    /**
     * @param list<Comment> $comments
     * @return list<Comment>
     */
    private function ranked(array $comments): array
    {
        $ids = array_map(static fn(Comment $c): string => (string) $c->id, $comments);
        $score = [];
        $rows = $ids === []
            ? []
            : db()
                ->select('subject_id', new Fragment('COUNT(*) AS total'))
                ->from(Reactions::TABLE)
                ->where('subject_type', Reactions::COMMENT)
                ->where('subject_id', 'IN', new Parameter($ids))
                ->groupBy('subject_id')
                ->fetchAll();
        foreach ($rows as $row) {
            $score[(int) $row['subject_id']] = (int) $row['total'];
        }
        usort(
            $comments,
            static fn(Comment $a, Comment $b): int => (
                [$score[$b->id] ?? 0, $b->id] <=> [
                    $score[$a->id] ?? 0,
                    $a->id,
                ]
            ),
        );

        return $comments;
    }

    /** @return Select<Comment> */
    private function live(string $type, string $subjectId, ?User $viewer, bool $moderate): Select
    {
        $query = Comment::query()
            ->where('subjectType', $type)
            ->where('subjectId', $subjectId)
            ->where('parentId', null)
            ->where('deletedAt', null);
        self::visibility($query, $viewer, $moderate);

        return $query;
    }

    private function focused(string $type, string $subjectId, int $id, ?User $viewer, bool $moderate): ?Comment
    {
        $comment = Comment::findByPK($id);
        if (
            !$comment instanceof Comment
            || $comment->subjectType !== $type
            || $comment->subjectId !== $subjectId
            || !self::visible($comment, $viewer, $moderate)
        ) {
            return null;
        }

        $root = self::root($comment);
        if ($root === null || $root->id === $comment->id) {
            return $root;
        }

        return $root->deletedAt !== null && $root->status === Comment::PUBLISHED
        || self::visible($root, $viewer, $moderate)
            ? $root
            : null;
    }

    /**
     * @param list<Comment> $parents
     * @return array<int, list<Comment>> by parent id, oldest first
     */
    private function replies(array $parents, ?User $viewer, bool $moderate): array
    {
        $ids = array_map(static fn(Comment $c): int => $c->id, $parents);
        if ($ids === []) {
            return [];
        }

        $query = Comment::query()->where('parentId', 'IN', new Parameter($ids))->where('deletedAt', null);
        self::visibility($query, $viewer, $moderate);

        $replies = [];
        foreach ($query->orderBy('id', 'ASC')->limit(self::REPLY_CAP)->fetchAll() as $reply) {
            $replies[(int) $reply->parentId][] = $reply;
        }

        return $replies;
    }

    private static function visibility(mixed $query, ?User $viewer, bool $moderate): void
    {
        if ($moderate) {
            return;
        }
        if ($viewer === null) {
            $query->where('status', Comment::PUBLISHED);

            return;
        }

        $query->where(static fn($q) => $q->where('status', Comment::PUBLISHED)->orWhere('userId', $viewer->id));
    }
}
