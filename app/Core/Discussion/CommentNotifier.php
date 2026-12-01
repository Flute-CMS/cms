<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Contracts\CommentableSubject;
use Flute\Core\Discussion\Contracts\CommentNoticeInterface;
use Flute\Core\Discussion\Wire\CommentHtml;

/**
 * Site notifications of a thread: one per comment per person, never to the author, and only
 * to someone who may read the object.
 */
final class CommentNotifier
{
    private const EXCERPT = 140;

    public function __construct(
        private readonly CommentableRegistry $registry,
    ) {
    }

    /**
     * A reply notifies the one it answers and the branch author, one notification per person; a new entry notifies the owner.
     */
    public function published(Comment $comment, CommentableSubject $subject): void
    {
        $title = self::title($subject, $comment->parentId === null ? 'posted' : 'replied');
        $snapshot = $title === null ? null : $subject->snapshot($comment->subjectId);
        if ($snapshot === null || $title === null) {
            return;
        }

        $to = [$snapshot->ownerId];
        if ($comment->parentId !== null) {
            $to = [];
            foreach (array_unique(array_filter([$comment->replyToId, $comment->parentId])) as $id) {
                $to[] = Comment::findByPK($id)?->userId;
            }
        }
        $to = array_diff(array_unique(array_filter($to)), [$comment->userId]);
        if ($to === []) {
            return;
        }

        $author = $comment->userId === null ? null : User::findByPK($comment->userId);
        foreach ($to as $id) {
            $recipient = User::findByPK($id);
            if (
                !$recipient instanceof User
                || !$this->registry->access(
                    $recipient,
                    $comment->subjectType,
                    $comment->subjectId,
                )->allows(CommentAccess::Read)
            ) {
                continue;
            }

            $this->send(
                $recipient,
                $title,
                ['name' => $author instanceof User ? $author->name : '', 'title' => $snapshot->title],
                self::excerpt($comment->body),
                'sl.linear.chat-round-line',
                self::link($snapshot->url, $comment->id),
            );
        }
    }

    /** The author learns what a moderator decided: `approved` or `hidden`. */
    public function decided(Comment $comment, string $decision): void
    {
        $subject = $this->registry->get($comment->subjectType);
        $title = $subject === null ? null : self::title($subject, $decision);
        $author = $comment->userId === null ? null : User::findByPK($comment->userId);
        $snapshot = $title === null ? null : $subject?->snapshot($comment->subjectId);
        if (!$author instanceof User || $snapshot === null || $title === null) {
            return;
        }

        $this->send(
            $author,
            $title,
            ['title' => $snapshot->title],
            self::excerpt($comment->body),
            $decision === 'hidden' ? 'sl.linear.eye-closed' : 'sl.linear.check-circle',
            $decision === 'hidden' ? null : self::link($snapshot->url, $comment->id),
        );
    }

    /** Address of one comment on the page of its object. */
    public static function link(string $url, int $commentId): string
    {
        $url = explode('#', $url, 2)[0];

        return $url . ( str_contains($url, '?') ? '&' : '?' ) . 'comment=' . $commentId . '#comment-' . $commentId;
    }

    public static function excerpt(string $body, int $length = self::EXCERPT): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(CommentHtml::plain($body))));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
    }

    private static function title(CommentableSubject $subject, string $kind): ?string
    {
        return $subject instanceof CommentNoticeInterface
            ? $subject->commentNotice($kind)
            : 'discussion.notify.' . $kind;
    }

    /** @param array<string, string> $replace */
    private function send(User $to, string $title, array $replace, string $text, string $icon, ?string $url): void
    {
        $locale = is_string($to->locale ?? null) && $to->locale !== '' ? $to->locale : null;
        $locale ??= is_string(config('lang.locale')) ? config('lang.locale') : null;
        notification()->createTextNotificationsForUserIds([$to->id], __($title, $replace, $locale), $text, $icon, $url);
    }
}
