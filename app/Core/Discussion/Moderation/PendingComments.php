<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Moderation;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentNotifier;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Wire\CommentHtml;
use Flute\Core\Moderation\Contracts\HasIcon;
use Flute\Core\Moderation\Contracts\InboxSource;
use Flute\Core\Moderation\InboxDenied;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\InboxItem;
use Flute\Core\Moderation\Values\InboxPage;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

/** Comments waiting for approval under objects whose module asked for premoderation. */
final class PendingComments implements InboxSource, HasIcon
{
    public const KEY = 'discussion.pending';

    private const SWEEP = 200;

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly CommentWriter $writer,
        private readonly UserLookup $users,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'discussion.pending.title';
    }

    public function icon(): string
    {
        return 'sl.linear.chat-round-dots';
    }

    public function permission(): string
    {
        return WriteRestrictions::VIEW_PERMISSION;
    }

    public function count(Actor $actor): int
    {
        return self::waiting()->count();
    }

    public function filters(Actor $actor): array
    {
        return [];
    }

    public function page(InboxQuery $query): InboxPage
    {
        $select = self::waiting();
        if ($query->exclude !== []) {
            $select->where('id', 'NOT IN', new Parameter(array_map(intval(...), $query->exclude)));
        }
        if ($query->search !== '') {
            $select->where('body', 'like', '%' . addcslashes($query->search, '%_\\') . '%');
        }

        $total = ( clone $select )->count();
        $rows = array_values(
            $select->orderBy('id', 'ASC')->limit($query->perPage)->offset($query->offset())->fetchAll(),
        );
        $authors = $this->users->users(array_map(static fn(Comment $c): ?int => $c->userId, $rows));
        $actions = $this->actions($query->actor);

        return new InboxPage(
            array_map(
                static fn(Comment $comment): InboxItem => new InboxItem(
                    (string) $comment->id,
                    CommentNotifier::excerpt($comment->body, 90),
                    ( $authors[$comment->userId] ?? null )?->name,
                    at: $comment->createdAt,
                    actions: $actions,
                ),
                $rows,
            ),
            $total,
            ( $query->offset() + count($rows) ) < $total,
        );
    }

    public function item(string $id, Actor $actor): ?InboxItem
    {
        $comment = ctype_digit($id)
            ? self::waiting()
                ->where('id', (int) $id)
                ->fetchOne()
            : null;
        if (!$comment instanceof Comment) {
            return null;
        }

        $subject = $this->registry->get($comment->subjectType);
        $object = $subject?->snapshot($comment->subjectId);
        if ($subject !== null && $object === null) {
            // The object is gone: its module removes the thread through Comments::purge().
            return null;
        }

        $author = $this->users->users([$comment->userId])[$comment->userId] ?? null;

        return new InboxItem(
            (string) $comment->id,
            CommentNotifier::excerpt($comment->body, 90),
            $author?->name,
            $object?->title,
            $object === null ? null : CommentNotifier::link($object->url, $comment->id),
            $comment->createdAt,
            __('discussion.pending.state'),
            Badge::TONE_WARNING,
            actions: $this->actions($actor),
            body: CommentHtml::plain($comment->body),
            playerId: $this->users->playerIds([$comment->userId])[$comment->userId] ?? null,
            markdown: true,
            userId: $comment->userId,
        );
    }

    public function handle(InboxItem $item, string $action, Actor $actor, FluteRequest $request): mixed
    {
        $comment = Comment::findByPK((int) $item->id);
        $moderator = $actor->user();
        if (!$comment instanceof Comment || $moderator === null || $item->action($action) === null) {
            throw new InboxDenied('Unknown comment action.');
        }

        try {
            match ($action) {
                'approve' => $this->writer->approve($moderator, $comment),
                'hide' => $this->writer->hide($moderator, $comment),
                'delete' => $this->writer->delete($moderator, $comment),
                default => throw new InboxDenied('Unknown comment action.'),
            };
        } catch (DiscussionDenied $denied) {
            throw new InboxDenied('Comment action refused: ' . $denied->getMessage());
        }

        return __('discussion.done.' . $action);
    }

    /**
     * Cron: waiting comments whose object is gone have nothing to be approved under.
     *
     * @return int how many were removed
     */
    public function sweep(): int
    {
        $alive = [];
        $removed = 0;
        // ponytail: looks at the oldest SWEEP waiting comments a run; page by id if a queue outgrows it.
        foreach (self::waiting()->orderBy('id', 'ASC')->limit(self::SWEEP)->fetchAll() as $comment) {
            $subject = $this->registry->get($comment->subjectType);
            $alive[$comment->subjectType . ':' . $comment->subjectId] ??=
                $subject === null || $subject->snapshot($comment->subjectId) !== null;
            if (!$alive[$comment->subjectType . ':' . $comment->subjectId]) {
                $comment->deletedAt = new DateTimeImmutable();
                $comment->saveOrFail();
                $removed++;
            }
        }

        return $removed;
    }

    /** @return list<QuickAction> */
    private function actions(Actor $actor): array
    {
        return (
            $actor->can(WriteRestrictions::PERMISSION)
                ? [
                    new QuickAction('approve', 'discussion.actions.approve', 'sl.linear.unread', 'primary', bulk: true),
                    new QuickAction('hide', 'discussion.actions.hide', 'sl.linear.eye-closed', bulk: true),
                    new QuickAction(
                        'delete',
                        'discussion.actions.delete',
                        'sl.linear.trash-bin-minimalistic',
                        'danger',
                        'discussion.confirm.delete',
                    ),
                ]
                : []
        );
    }

    /** @return \Cycle\ORM\Select<Comment> */
    private static function waiting(): \Cycle\ORM\Select
    {
        return Comment::query()->where('status', Comment::PENDING)->where('deletedAt', null);
    }
}
