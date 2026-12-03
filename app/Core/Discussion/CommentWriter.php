<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Contracts\CommentableSubject;
use Flute\Core\Discussion\Contracts\HasOwner;
use Flute\Core\Discussion\Events\CommentPosted;
use Flute\Core\Discussion\Events\CommentPublished;
use Flute\Core\Discussion\Events\CommentRemoved;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\ContentGate;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * The only way a comment is written or changes state. Every call asks the object again who
 * the actor is in its thread, so a hidden button is never the protection.
 */
final class CommentWriter
{
    /** A restriction in this scope closes every comment thread, whatever the scope of its object. */
    public const SCOPE = 'comments';

    private const DUPLICATE_SECONDS = 60;
    private const DELETES_PER_MINUTE = 30;

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly WriteRestrictions $restrictions,
        private readonly AuditLogService $audit,
        private readonly CommentNotifier $notifier,
        private readonly ContentGate $gate,
        private readonly StickerCatalog $stickers,
    ) {
    }

    /**
     * @param ?int $parentId the comment answered; an answer to a reply joins the same branch and keeps whom it answers
     * @throws DiscussionDenied `access`, `empty`, `too_long`, `sticker`, `parent` or `duplicate`
     * @throws WriteRestrictedException
     * @throws ContentBlockedException
     * @throws TooManyRequestsException
     */
    public function post(User $author, string $type, string $subjectId, string $body, ?int $parentId = null): Comment
    {
        [$subject, $access] = $this->writable($author, $type, $subjectId);
        $body = $this->admit($author, $subject, $body);
        $this->stickers->assertUsableIn($author, $body);

        $parent = $answered = null;
        if ($parentId !== null) {
            $answered = (int) config('discussion.reply_depth', 1) > 0 ? Comment::findByPK($parentId) : null;
            $parent = $answered instanceof Comment ? Thread::root($answered) : null;
            if (
                $parent === null
                || $parent->subjectType !== $type
                || $parent->subjectId !== $subjectId
                || !$parent->isPublic()
                || !$answered->isPublic()
            ) {
                throw new DiscussionDenied('parent');
            }
        }

        $recent = Comment::query()
            ->where('userId', $author->id)
            ->where('subjectType', $type)
            ->where('subjectId', $subjectId)
            ->where('createdAt', '>', ElapsedTime::shift(new DateTimeImmutable(), -self::DUPLICATE_SECONDS))
            ->orderBy('id', 'DESC')
            ->limit(5)
            ->fetchAll();
        foreach ($recent as $sent) {
            if ($sent->body === $body && $sent->parentId === $parent?->id && $sent->deletedAt === null) {
                throw new DiscussionDenied('duplicate');
            }
        }
        $this->throttle($author);

        $comment = new Comment();
        $comment->subjectType = $type;
        $comment->subjectId = $subjectId;
        $comment->parentId = $parent?->id;
        $comment->replyToId = $answered?->id === $parent?->id ? null : $answered?->id;
        $comment->userId = $author->id;
        $comment->body = $body;
        if ($this->held($author, $access, $subject, $subjectId, $body)) {
            $comment->status = Comment::PENDING;
        } else {
            $comment->markPublished();
        }
        $comment->saveOrFail();

        self::after(static fn() => events()->dispatch(
            new CommentPosted($comment->id, $type, $subjectId, $author->id, $comment->parentId, $comment->status),
            CommentPosted::NAME,
        ));
        if ($comment->status === Comment::PUBLISHED) {
            $this->published($comment, $subject);
        }

        return $comment;
    }

    /**
     * @throws DiscussionDenied `access`, `gone`, `window`, `empty`, `too_long` or `sticker`
     * @throws WriteRestrictedException
     * @throws ContentBlockedException
     * @throws TooManyRequestsException
     */
    public function edit(User $actor, Comment $comment, string $body): Comment
    {
        if ($comment->deletedAt !== null) {
            throw new DiscussionDenied('gone');
        }
        if ($comment->userId !== $actor->id) {
            throw new DiscussionDenied('access');
        }
        if (!self::editable($comment)) {
            throw new DiscussionDenied('window');
        }

        [$subject, $access] = $this->writable($actor, $comment->subjectType, $comment->subjectId);
        $body = $this->admit($actor, $subject, $body);
        $this->stickers->assertUsableIn($actor, $body, StickerCatalog::idsIn($comment->body));
        $this->throttle($actor);

        $comment->body = $body;
        $comment->editedAt = new DateTimeImmutable();
        if (
            $comment->status === Comment::PUBLISHED
            && $this->held($actor, $access, $subject, $comment->subjectId, $body)
        ) {
            $comment->status = Comment::PENDING;
        }
        $comment->saveOrFail();

        return $comment;
    }

    /**
     * The author at any time, or a moderator of the thread. The row stays: its replies keep their place.
     *
     * @throws DiscussionDenied `access` or `gone`
     * @throws TooManyRequestsException
     */
    public function delete(User $actor, Comment $comment): void
    {
        if ($comment->deletedAt !== null) {
            throw new DiscussionDenied('gone');
        }
        $own = $comment->userId === $actor->id;
        if (!$own && ( !$this->moderates($actor, $comment) || $this->authorAbove($actor, $comment) )) {
            throw new DiscussionDenied('access');
        }
        throttler()->throttle(
            ['action' => 'discussion.delete', 'user' => (string) $actor->id],
            self::DELETES_PER_MINUTE,
            60,
        );

        $comment->deletedAt = new DateTimeImmutable();
        $comment->pinnedAt = null;
        $comment->saveOrFail();
        if (!$own) {
            $this->audit->record('discussion.comment.deleted', 'comment', $comment->id, self::facts($comment), $actor);
        }
        self::removed($comment, $own ? 'author' : 'moderator', 'deleted');
    }

    /** @throws DiscussionDenied `access`, `gone` or `state` */
    public function hide(User $moderator, Comment $comment): void
    {
        $this->decide($moderator, $comment, [Comment::PUBLISHED, Comment::PENDING]);
        if ($this->authorAbove($moderator, $comment)) {
            throw new DiscussionDenied('access');
        }
        $comment->status = Comment::HIDDEN;
        $comment->pinnedAt = null;
        $comment->saveOrFail();

        $this->audit->record('discussion.comment.hidden', 'comment', $comment->id, self::facts($comment), $moderator);
        self::removed($comment, 'moderator', 'hidden');
        self::after(fn() => $this->notifier->decided($comment, 'hidden'));
    }

    /** A hidden comment is shown again. @throws DiscussionDenied `access`, `gone` or `state` */
    public function restore(User $moderator, Comment $comment): void
    {
        $this->decide($moderator, $comment, [Comment::HIDDEN]);
        $first = $comment->markPublished();
        $comment->saveOrFail();

        $this->audit->record('discussion.comment.restored', 'comment', $comment->id, self::facts($comment), $moderator);
        $subject = $first ? $this->registry->get($comment->subjectType) : null;
        if ($subject !== null) {
            $this->published($comment, $subject);
        }
    }

    /** A waiting comment becomes visible to everyone. @throws DiscussionDenied `access`, `gone` or `state` */
    public function approve(User $moderator, Comment $comment): void
    {
        $this->decide($moderator, $comment, [Comment::PENDING]);
        $first = $comment->markPublished();
        $comment->saveOrFail();

        $this->audit->record('discussion.comment.approved', 'comment', $comment->id, self::facts($comment), $moderator);
        self::after(fn() => $this->notifier->decided($comment, 'approved'));
        $subject = $first ? $this->registry->get($comment->subjectType) : null;
        if ($subject !== null) {
            $this->published($comment, $subject);
        }
    }

    /**
     * Pins a top-level comment above the thread or lets it go.
     *
     * @return bool whether it is pinned now
     * @throws DiscussionDenied `access`, `gone` or `state`
     */
    public function pin(User $moderator, Comment $comment): bool
    {
        $this->decide($moderator, $comment, [Comment::PUBLISHED]);
        if ($comment->parentId !== null) {
            throw new DiscussionDenied('state');
        }
        $comment->pinnedAt = $comment->pinnedAt === null ? new DateTimeImmutable() : null;
        $comment->saveOrFail();

        return $comment->pinnedAt !== null;
    }

    public function moderates(User $actor, Comment $comment): bool
    {
        return $this->registry
            ->access($actor, $comment->subjectType, $comment->subjectId)
            ->allows(CommentAccess::Moderate);
    }

    /** Whether the author's time to change the text has not run out. */
    public static function editable(Comment $comment, ?DateTimeImmutable $now = null): bool
    {
        $minutes = (int) config('discussion.edit_window_minutes', 15);

        return (
            $minutes > 0
            && $comment->deletedAt === null
            && ElapsedTime::shift($comment->createdAt, $minutes * 60) > ( $now ?? new DateTimeImmutable() )
        );
    }

    /** @throws DiscussionDenied `empty` or `too_long` */
    public static function clean(string $body): string
    {
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        if ($body === '') {
            throw new DiscussionDenied('empty');
        }
        if (mb_strlen($body) > (int) config('discussion.max_length', 4000)) {
            throw new DiscussionDenied('too_long');
        }

        return $body;
    }

    /**
     * The site's word lists and text cleanup; comments keep their own pace and repeat checks.
     *
     * @throws DiscussionDenied `empty` or `too_long`
     * @throws ContentBlockedException
     */
    private function admit(User $author, CommentableSubject $subject, string $body): string
    {
        return self::clean($this->gate->admit($author, $subject->scope(), $body, paced: false));
    }

    /** Waits for a moderator: the object premoderates, or the text holds a word of the site's review list. */
    private function held(
        User $author,
        CommentAccess $access,
        CommentableSubject $subject,
        string $subjectId,
        string $body,
    ): bool {
        return (
            $access !== CommentAccess::Moderate
            && ( $subject->premoderated($subjectId) || $this->gate->held($author, $body) !== null )
        );
    }

    /** @return array{CommentableSubject, CommentAccess} */
    private function writable(User $actor, string $type, string $subjectId): array
    {
        $subject = $this->registry->get($type);
        $access = $this->registry->access($actor, $type, $subjectId);
        if ($subject === null || !$access->allows(CommentAccess::Write)) {
            throw new DiscussionDenied('access');
        }
        $this->restrictions->assertCanWrite($actor, self::SCOPE);
        $this->restrictions->assertCanWrite($actor, $subject->scope());

        return [$subject, $access];
    }

    /** @param list<string> $from states the decision applies to */
    private function decide(User $moderator, Comment $comment, array $from): void
    {
        if ($comment->deletedAt !== null) {
            throw new DiscussionDenied('gone');
        }
        if (!$this->moderates($moderator, $comment)) {
            throw new DiscussionDenied('access');
        }
        if (!in_array($comment->status, $from, true)) {
            throw new DiscussionDenied('state');
        }
    }

    /**
     * Whether the author's words are not the actor's to take down: rank decides between those who
     * moderate by permission; the object's owner may take down anyone's but an `admin.boss` holder's.
     */
    private function authorAbove(User $actor, Comment $comment): bool
    {
        if ($comment->userId === null || $comment->userId === $actor->id || $actor->hasPermission('admin.boss')) {
            return false;
        }
        $author = User::findByPK($comment->userId);
        if (!$author instanceof User) {
            return false;
        }
        $subject = $this->registry->get($comment->subjectType);
        $owner = $subject instanceof HasOwner && $subject->ownerId($comment->subjectId) === $actor->id;

        return $owner ? $author->hasPermission('admin.boss') : WriteRestrictions::outranks($author, $actor);
    }

    private function throttle(User $author): void
    {
        throttler()->throttle(
            ['action' => 'discussion.post', 'user' => (string) $author->id],
            max(1, (int) config('discussion.rate_per_minute', 10)),
            60,
        );
    }

    private function published(Comment $comment, CommentableSubject $subject): void
    {
        self::after(static fn() => events()->dispatch(
            new CommentPublished(
                $comment->id,
                $comment->subjectType,
                $comment->subjectId,
                $comment->userId,
                $comment->parentId,
            ),
            CommentPublished::NAME,
        ));
        self::after(fn() => $this->notifier->published($comment, $subject));
    }

    private static function removed(Comment $comment, string $by, string $kind): void
    {
        self::after(static fn() => events()->dispatch(
            new CommentRemoved($comment->id, $comment->subjectType, $comment->subjectId, $comment->userId, $by, $kind),
            CommentRemoved::NAME,
        ));
    }

    /** @return array<string, mixed> */
    private static function facts(Comment $comment): array
    {
        return ['type' => $comment->subjectType, 'subject' => $comment->subjectId, 'author' => $comment->userId];
    }

    /** A listener or a notification must never undo what is already stored. */
    private static function after(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            logs()->warning('Discussion follow-up failed: ' . $e->getMessage());
        }
    }
}
