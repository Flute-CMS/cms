<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Wire;

use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Moderation\CommentSubject;
use Flute\Core\Moderation\Reports\ReportButton;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Values\FragmentTarget;

/** What the menu of one comment offers the viewer. */
final class CommentActions
{
    /** @return list<array{action: QuickAction, surface: string, params: array<string, string>}> */
    public function of(
        Comment $comment,
        ?User $viewer,
        bool $moderate,
        bool $writable,
        ?QuickAction $report,
    ): array {
        if ($viewer === null) {
            return [];
        }

        $own = $comment->userId === $viewer->id;
        $offered = [];
        $offer = static function (string $id, string $icon, string $variant = 'default', ?string $confirm = null) use (
            &$offered,
        ): void {
            $offered[] = new QuickAction(
                $id,
                'discussion.actions.' . $id,
                $icon,
                $variant,
                $confirm,
                visibility: Audience::PUBLIC,
            );
        };

        if ($moderate && $comment->status === Comment::PENDING) {
            $offer('approve', 'sl.linear.unread');
        }
        if ($own && $writable && CommentWriter::editable($comment)) {
            $offered[] = new QuickAction(
                'edit',
                'discussion.actions.edit',
                'sl.linear.pen',
                fragment: new FragmentTarget(DiscussionSurface::ID, DiscussionSurface::EDIT, [
                    'comment_id' => $comment->id,
                ]),
                visibility: Audience::PUBLIC,
            );
        }
        if ($moderate && $comment->parentId === null && $comment->status === Comment::PUBLISHED) {
            $offer($comment->pinnedAt === null ? 'pin' : 'unpin', 'sl.linear.pin');
        }
        if ($moderate && $comment->status !== Comment::HIDDEN) {
            $offer('hide', 'sl.linear.eye-closed');
        }
        if ($moderate && $comment->status === Comment::HIDDEN) {
            $offer('restore', 'sl.linear.eye');
        }
        if ($own || $moderate) {
            $offer('delete', 'sl.linear.trash-bin-minimalistic', 'danger', 'discussion.confirm.delete');
        }

        $entries = array_map(static fn(QuickAction $action): array => [
            'action' => $action,
            'surface' => DiscussionSurface::ID,
            'params' => ['comment_id' => (string) $comment->id],
        ], $offered);
        if ($report !== null && !$own && !$moderate && $comment->isPublic()) {
            $entries[] = [
                'action' => $report,
                'surface' => ReportButton::SURFACE,
                'params' => ['type' => CommentSubject::TYPE, 'id' => (string) $comment->id],
            ];
        }

        return $entries;
    }
}
