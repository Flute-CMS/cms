<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Moderation;

use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\CommentNotifier;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Wire\CommentHtml;
use Flute\Core\Moderation\Contracts\ChecksVisibility;
use Flute\Core\Moderation\Contracts\ReportableSubject;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Values\ModerationAction;
use Flute\Core\Moderation\Values\SubjectSnapshot;

/** A comment as a reportable object: a module registers nothing for the comments under its objects. */
final class CommentSubject implements ReportableSubject, ChecksVisibility
{
    public const TYPE = 'comment';

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly CommentWriter $writer,
    ) {
    }

    public function label(): string
    {
        return 'discussion.comment';
    }

    public function scope(): string
    {
        return CommentWriter::SCOPE;
    }

    public function snapshot(string $id): ?SubjectSnapshot
    {
        $comment = self::find($id);
        $object =
            $comment !== null && $comment->deletedAt === null && $comment->status !== Comment::HIDDEN
                ? $this->registry->get($comment->subjectType)?->snapshot($comment->subjectId)
                : null;

        return (
            $comment === null || $object === null
                ? null
                : new SubjectSnapshot(
                    __('discussion.report_title', ['title' => $object->title]),
                    CommentNotifier::link($object->url, $comment->id),
                    mb_substr(CommentHtml::plain($comment->body), 0, SubjectSnapshot::MAX_PREVIEW),
                    $comment->userId,
                    markdown: true,
                )
        );
    }

    public function actions(string $id, User $moderator): array
    {
        return [
            new ModerationAction('hide', 'discussion.actions.hide'),
            new ModerationAction(
                'delete',
                'discussion.actions.delete',
                danger: true,
                icon: 'sl.linear.trash-bin-minimalistic',
            ),
        ];
    }

    public function perform(string $action, string $id, User $moderator): void
    {
        $comment = self::find($id);
        if ($comment === null) {
            throw new ModerationDenied('gone');
        }

        match ($action) {
            'hide' => $this->writer->hide($moderator, $comment),
            'delete' => $this->writer->delete($moderator, $comment),
            default => throw new ModerationDenied('action'),
        };
    }

    /** A waiting comment is its author's and the moderators', and every comment is as open as its object. */
    public function visibleTo(User $viewer, string $id): bool
    {
        $comment = self::find($id);
        if ($comment === null || $comment->deletedAt !== null) {
            return false;
        }
        $access = $this->registry->access($viewer, $comment->subjectType, $comment->subjectId);

        return (
            $comment->isPublic() && $access->allows(CommentAccess::Read)
            || $comment->userId === $viewer->id
            || $access->allows(CommentAccess::Moderate)
        );
    }

    private static function find(string $id): ?Comment
    {
        $comment = ctype_digit($id) ? Comment::findByPK((int) $id) : null;

        return $comment instanceof Comment ? $comment : null;
    }
}
