<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Comments;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\StudioComment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Content\EditTarget;
use InvalidArgumentException;
use Throwable;

/**
 * Threads live in `studio_comments`, apart from the draft: publish, versions and discard never see them.
 * Callers have checked the Studio edit right; values are checked by CommentRules.
 */
final class CommentStore
{
    public const NOTIFY = 'studio.comment_mention';

    private const MAX_THREADS = 200;

    private const MAX_PEOPLE = 100;

    /** @var list<array{id: int, name: string, avatar: string}>|null */
    private ?array $people = null;

    /**
     * Threads (root + replies) for a page ('' = every page).
     *
     * @return list<array<string, mixed>>
     *
     * @mago-ignore analysis:missing-magic-method,non-existent-class,no-value — Cycle is outside the analysed sources
     */
    public function threads(string $page, string $status, int $viewer = 0): array
    {
        $query = StudioComment::query()->where('threadId', null)->load('author');

        if ($page !== '') {
            $query->where('page', $page);
        }

        if ($status !== 'all') {
            $query->where('resolved', $status === 'resolved');
        }

        /** @var list<StudioComment> $roots */
        $roots = $query->orderBy('createdAt', 'DESC')->limit(self::MAX_THREADS)->fetchAll();
        $replies = [];

        if ($roots !== []) {
            $ids = array_map(static fn(StudioComment $c): int => $c->id, $roots);
            /** @var list<StudioComment> $rows */
            $rows = StudioComment::query()
                ->where('threadId', 'IN', new Parameter($ids))
                ->load('author')
                ->orderBy('createdAt', 'ASC')
                ->fetchAll();

            foreach ($rows as $row) {
                $replies[(int) $row->threadId][] = self::comment($row, $viewer);
            }
        }

        return array_map(
            static fn(StudioComment $root): array => (
                self::comment($root, $viewer)
                + [
                    'page' => $root->page,
                    'pageTitle' => $root->pageTitle,
                    'block' => $root->block,
                    'x' => $root->pinX,
                    'y' => $root->pinY,
                    'resolved' => $root->resolved,
                    'replies' => $replies[$root->id] ?? [],
                ]
            ),
            $roots,
        );
    }

    /** @throws InvalidArgumentException */
    public function open(User $author, array $input): StudioComment
    {
        $comment = new StudioComment();
        $comment->page = CommentRules::page($input['page'] ?? '');
        $comment->pageTitle = mb_substr(
            trim(is_string($input['pageTitle'] ?? null) ? $input['pageTitle'] : ''),
            0,
            191,
        );
        $comment->block = CommentRules::block($input['block'] ?? '');
        $comment->pinX = CommentRules::pin($input['x'] ?? 0);
        $comment->pinY = CommentRules::pin($input['y'] ?? 0);

        return $this->write($comment, $author, $input);
    }

    /** @throws InvalidArgumentException */
    public function reply(User $author, int $threadId, array $input): StudioComment
    {
        $root = $this->root($threadId);
        $comment = new StudioComment();
        $comment->page = $root->page;
        $comment->pageTitle = $root->pageTitle;
        $comment->threadId = $root->id;

        return $this->write($comment, $author, $input, $root);
    }

    /**
     * @throws InvalidArgumentException
     *
     * @mago-ignore analysis:invalid-method-access
     */
    public function resolve(int $threadId, User $by, bool $resolved): void
    {
        $root = $this->root($threadId);
        $root->resolved = $resolved;
        $root->resolvedAt = $resolved ? new DateTimeImmutable() : null;
        $root->resolvedBy = $resolved ? $by->id : null;
        transaction($root)->run();
    }

    /**
     * Own comment only; removing a thread root removes its replies.
     *
     * @throws InvalidArgumentException
     *
     * @mago-ignore analysis:missing-magic-method,invalid-method-access,mixed-assignment
     */
    public function remove(int $id, User $by): void
    {
        $comment = StudioComment::query()->where('id', $id)->load('author')->fetchOne();

        if (!$comment instanceof StudioComment || !CommentRules::mayRemove($comment->author?->id, $by->id)) {
            throw new InvalidArgumentException('forbidden');
        }

        $doomed = $comment->threadId === null
            ? StudioComment::query()->where('threadId', $comment->id)->fetchAll()
            : [];
        $doomed[] = $comment;

        transaction($doomed, 'delete')->run();
    }

    /**
     * People who can edit Studio: the ones a comment may mention.
     *
     * @return list<array{id: int, name: string, avatar: string}>
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,non-existent-class,mixed-argument
     */
    public function people(): array
    {
        if ($this->people !== null) {
            return $this->people;
        }

        $ids = $this->editors();

        /** @var list<User> $users */
        $users = $ids === [] ? [] : rep(User::class)->select()->where('id', 'IN', new Parameter($ids))->fetchAll();

        return $this->people = array_map(static fn(User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'avatar' => (string) url($user->getAvatarUrl()),
        ], $users);
    }

    /**
     * Who may be mentioned: the picker lists the first MAX_PEOPLE; `$among` checks exactly those ids, past that cap too.
     *
     * @param list<int>|null $among
     * @return list<int>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,non-existent-class,mixed-argument
     */
    private function editors(?array $among = null): array
    {
        if ($among === []) {
            return [];
        }

        try {
            $query = db()
                ->select('ur.user_id')
                ->distinct()
                ->from('user_roles AS ur')
                ->innerJoin('role_permissions', 'rp')
                ->on('rp.role_id', 'ur.role_id')
                ->innerJoin('permissions', 'p')
                ->on('p.id', 'rp.permission_id')
                ->where('p.name', 'IN', new Parameter([EditTarget::PERMISSION, 'admin.boss']));
            $rows = $among === null
                ? $query->limit(self::MAX_PEOPLE)->fetchAll()
                : $query->where('ur.user_id', 'IN', new Parameter($among))->fetchAll();

            return array_values(array_map(static fn(array $row): int => (int) $row['user_id'], $rows));
        } catch (Throwable) {
            return [];
        }
    }

    /** @mago-ignore analysis:missing-magic-method,mixed-assignment */
    private function root(int $threadId): StudioComment
    {
        $root = StudioComment::query()->where('id', $threadId)->where('threadId', null)->fetchOne();

        if (!$root instanceof StudioComment) {
            throw new InvalidArgumentException('not_found');
        }

        return $root;
    }

    /** @mago-ignore analysis:invalid-method-access */
    private function write(
        StudioComment $comment,
        User $author,
        array $input,
        ?StudioComment $root = null,
    ): StudioComment {
        $raw = $input['mentions'] ?? [];
        $asked = is_array($raw) ? $raw : ( is_string($raw) ? json_decode($raw, true) : [] ); // @mago-expect analysis:mixed-assignment — client JSON
        $ids = array_unique(array_map('intval', array_filter(is_array($asked) ? $asked : [], 'is_numeric')));
        $allowed = $this->editors(array_slice(array_values($ids), 0, self::MAX_PEOPLE));

        $comment->body = CommentRules::body($input['text'] ?? '');
        $comment->author = $author;
        $comment->mentions = CommentRules::mentions($input['mentions'] ?? [], $allowed, $author->id) ?: null;
        transaction($comment)->run();

        // A reply reopens nothing by itself; it only tells the people named in it.
        $this->notify($comment, $author, $root ?? $comment);

        return $comment;
    }

    /** @mago-ignore analysis:non-existent-method,mixed-assignment */
    private function notify(StudioComment $comment, User $author, StudioComment $root): void
    {
        foreach ($comment->mentions ?? [] as $id) {
            $user = User::findByPK($id);

            if (!$user instanceof User) {
                continue;
            }

            try {
                notify(self::NOTIFY, $user, [
                    'name' => $author->name,
                    'page' => $root->pageTitle !== '' ? $root->pageTitle : $root->page,
                    'text' => mb_strimwidth($comment->body, 0, 140, '…'),
                    'url' => (string) url($root->page . '?studio=1&comment=' . $root->id),
                ]);
            } catch (Throwable $e) {
                logs()->warning('studio.comment_notify_failed: ' . $e->getMessage());
            }
        }
    }

    /** @return array<string, mixed> */
    private static function comment(StudioComment $row, int $viewer): array
    {
        return [
            'id' => $row->id,
            'text' => $row->body,
            'author' => $row->author->name ?? __('studio-editing.comments.someone'),
            'avatar' => $row->author !== null ? (string) url($row->author->getAvatarUrl()) : '',
            'mine' => $viewer > 0 && $row->author?->id === $viewer,
            'time' => $row->createdAt->format(DATE_ATOM),
        ];
    }
}
