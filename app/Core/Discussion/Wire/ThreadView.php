<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Wire;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\CommentNotifier;
use Flute\Core\Discussion\Comments;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Contracts\ExplainsClosure;
use Flute\Core\Discussion\Emoji\EmojiImages;
use Flute\Core\Discussion\Moderation\CommentSubject;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Thread;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\Reports\ReportButton;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Moderation\Values\SubjectSnapshot;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Profile\NameDecorations;

/**
 * Everything the thread views print, computed for one viewer; reactions and authors are read in batches.
 */
final class ThreadView
{
    public const FORM_OPEN = 'open';
    public const FORM_GUEST = 'guest';
    public const FORM_CLOSED = 'closed';
    public const FORM_RESTRICTED = 'restricted';
    public const FORM_NONE = 'none';

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly Comments $comments,
        private readonly Thread $thread,
        private readonly Reactions $reactions,
        private readonly ReactionStrip $strip,
        private readonly WriteRestrictions $restrictions,
        private readonly UserLookup $users,
        private readonly NameDecorations $names,
        private readonly ReportButton $report,
        private readonly CommentActions $actions,
        private readonly CommentHtml $html,
        private readonly StickerCatalog $stickers,
    ) {
    }

    /** ponytail: a redraw keeps at most this many branches (the page cap of Thread); past it the tail folds. */
    private const MAX_SHOWN = 100;

    /** Holders of any of these are marked as the site's team next to their name. */
    private const TEAM = ['admin.boss', 'admin.moderation', 'admin.moderation.view'];

    public static function domId(string $type, string $subjectId): string
    {
        return 'discussion-' . substr(md5($type . ':' . $subjectId), 0, 12);
    }

    /**
     * @param array{order?: string, limit?: int, compact?: bool, cursor?: ?int, focus?: ?int, shown?: int, reply?: ?int} $options
     *     `shown` = how many branches were on screen: a redraw of the whole thread keeps the pages already loaded;
     *     `reply` = the comment whose reply form is drawn open (the address `?reply=<id>`, for a browser without scripts)
     * @return ?array<string, mixed> null = no thread for this viewer (unknown type, no access, object gone)
     */
    public function thread(string $type, string $subjectId, ?User $viewer, array $options = []): ?array
    {
        $subject = $this->registry->get($type);
        $access = $this->registry->access($viewer, $type, $subjectId);
        $object = $access === CommentAccess::None ? null : $subject?->snapshot($subjectId);
        if ($subject === null || $object === null) {
            return null;
        }

        $orders = $this->orders();
        $asked = (string) ( $options['order'] ?? '' );
        $order = in_array($asked, $orders, true) ? $asked : Thread::ORDER_NEW;
        $limit = max(1, min((int) ( $options['limit'] ?? config('discussion.per_page', 20) ), 100));
        $moderate = $access === CommentAccess::Moderate;
        $page = $this->thread->page(
            $type,
            $subjectId,
            $viewer,
            $moderate,
            $order,
            max($limit, min(self::MAX_SHOWN, (int) ( $options['shown'] ?? 0 ))),
            $options['cursor'] ?? null,
            $options['focus'] ?? null,
        );
        $form = $options['compact'] ?? false ? self::FORM_NONE : $this->form($viewer, $access, $subject->scope());
        if (is_array($form) && $form[0] === self::FORM_CLOSED && $subject instanceof ExplainsClosure) {
            $form[1] = $subject->closedReason($viewer, $subjectId);
        }

        return [
            'id' => self::domId($type, $subjectId),
            'type' => $type,
            'subject' => $subjectId,
            'total' => $this->comments->count($type, $subjectId),
            'order' => $order,
            'limit' => $limit,
            'orders' => $orders,
            'cursor' => $page['cursor'],
            'rest' => $page['rest'],
            'url' => $object->url,
            'viewer' => $viewer,
            'form' => $form,
            'branches' => $this->branches(
                [...$page['pinned'], ...$page['top']],
                $page['replies'],
                $viewer,
                $moderate,
                $form[0] === self::FORM_OPEN,
                $object,
                $page['focus'],
                $options['reply'] ?? null,
            ),
        ];
    }

    /**
     * One branch for redrawing in place.
     *
     * @return ?array<string, mixed> null when the viewer no longer sees anything of it
     */
    public function branch(Comment $top, ?User $viewer, ?int $focus = null): ?array
    {
        $subject = $this->registry->get($top->subjectType);
        $access = $this->registry->access($viewer, $top->subjectType, $top->subjectId);
        $object = $access === CommentAccess::None ? null : $subject?->snapshot($top->subjectId);
        $moderate = $access === CommentAccess::Moderate;
        $read = $subject === null || $object === null ? null : $this->thread->branch($top, $viewer, $moderate);
        if ($read === null) {
            return null;
        }

        return (
            $this->branches(
                [$read['top']],
                [$top->id => $read['replies']],
                $viewer,
                $moderate,
                $this->form($viewer, $access, $subject->scope())[0] === self::FORM_OPEN,
                $object,
                $focus,
            )[0] ?? null
        );
    }

    /** @return list<string> the orders a thread offers; "popular" only while comments take reactions */
    public function orders(): array
    {
        return [
            Thread::ORDER_NEW,
            Thread::ORDER_OLD,
            ...( $this->reactions->keys(Reactions::COMMENT) === [] ? [] : [Thread::ORDER_TOP] ),
        ];
    }

    /**
     * Why the viewer gets the form or does not.
     *
     * @return array{string, ?string} state and, for a restriction, its text
     */
    public function form(?User $viewer, CommentAccess $access, string $scope): array
    {
        if ($viewer === null) {
            return [self::FORM_GUEST, null];
        }
        if (!$access->allows(CommentAccess::Write)) {
            return [self::FORM_CLOSED, null];
        }

        $restriction =
            $this->restrictions->active($viewer, CommentWriter::SCOPE)
            ?? ( $scope === CommentWriter::SCOPE ? null : $this->restrictions->active($viewer, $scope) );

        return (
            $restriction === null
                ? [self::FORM_OPEN, null]
                : [self::FORM_RESTRICTED, ( new WriteRestrictedException($restriction) )->getMessage()]
        );
    }

    /**
     * @param list<Comment> $tops
     * @param array<int, list<Comment>> $replies
     * @return list<array<string, mixed>>
     */
    private function branches(
        array $tops,
        array $replies,
        ?User $viewer,
        bool $moderate,
        bool $writable,
        SubjectSnapshot $object,
        ?int $focus = null,
        ?int $replyTo = null,
    ): array {
        $url = $object->url;
        $all = $tops;
        foreach ($tops as $top) {
            array_push($all, ...$replies[$top->id] ?? []);
        }
        if ($all === []) {
            return [];
        }

        $shown = [];
        foreach ($all as $one) {
            $shown[$one->id] = $one;
        }
        $ids = array_keys($shown);
        $people = $this->users->users(array_map(static fn(Comment $c): ?int => $c->userId, $all));
        $this->names->preload(array_keys($people));
        $team = $this->team(array_keys($people));
        $counts = $this->reactions->counts(Reactions::COMMENT, $ids);
        $mine = $viewer === null ? [] : $this->reactions->mine($viewer, Reactions::COMMENT, $ids);
        $report = $this->report->action($viewer, CommentSubject::TYPE);
        $this->stickers->many(self::stickerIds($all, $counts));

        $repliesOpen = $writable && (int) config('discussion.reply_depth', 1) > 0;

        $item = function (Comment $comment, bool $open) use (
            $shown,
            $people,
            $counts,
            $mine,
            $viewer,
            $moderate,
            $writable,
            $report,
            $url,
            $team,
            $object,
            $focus,
        ): array {
            $gone = $comment->deletedAt !== null;
            $key = (string) $comment->id;
            // Named only while the answered reply is on screen and public: a hidden,
            // waiting or deleted one leaves no name behind.
            $answered = $shown[$comment->replyToId ?? 0] ?? null;

            return [
                'comment' => $comment,
                'author' => $people[$comment->userId] ?? null,
                'replyTo' => $answered !== null && $answered->isPublic() ? $people[$answered->userId] ?? null : null,
                'html' => $gone ? null : $this->html->render($comment->body),
                'jumbo' => !$gone && EmojiImages::onlyEmoji($comment->body),
                'url' => CommentNotifier::link($url, $comment->id),
                'replyUrl' => self::replyLink($url, $comment->id),
                'isOwner' => $object->ownerId !== null && $comment->userId === $object->ownerId,
                'isTeam' => isset($team[$comment->userId]),
                'fresh' => $comment->id === $focus,
                'canReply' => !$gone && $open && $comment->isPublic(),
                'askLogin' => !$gone && $viewer === null && $comment->isPublic(),
                'actions' => $gone ? [] : $this->actions->of($comment, $viewer, $moderate, $writable, $report),
                'reactions' => $gone
                    ? null
                    : $this->strip->row(
                        Reactions::COMMENT,
                        $key,
                        $counts[$key] ?? [],
                        $mine[$key] ?? [],
                        $viewer !== null && $comment->isPublic(),
                    ),
            ];
        };

        $branches = [];
        foreach ($tops as $top) {
            // Nobody answers into a branch whose top comment is not public.
            $open = $repliesOpen && $top->isPublic();
            $under = $replies[$top->id] ?? [];
            $answered = null;
            foreach ($open && $replyTo !== null ? [$top, ...$under] : [] as $one) {
                $answered = $one->id === $replyTo && $one->isPublic() ? $one : $answered;
            }
            $branches[] = [
                'top' => $item($top, $open),
                'replies' => array_map(static fn(Comment $reply): array => $item($reply, $open), $under),
                'canReply' => $open,
                'replyForm' => $answered === null
                    ? null
                    : [
                        'parent' => $answered->id,
                        'to' => $answered->parentId === null ? null : ( $people[$answered->userId] ?? null )?->name,
                        'type' => $top->subjectType,
                        'subject' => $top->subjectId,
                    ],
            ];
        }

        return $branches;
    }

    /** Where the reply form of a comment opens without scripts. */
    public static function replyLink(string $url, int $commentId): string
    {
        $url = explode('#', $url, 2)[0];

        return $url . ( str_contains($url, '?') ? '&' : '?' ) . 'reply=' . $commentId . '#comment-' . $commentId;
    }

    /**
     * @param list<int> $ids
     * @return array<int, true> those of the given accounts who moderate the site, in one read
     */
    private function team(array $ids): array
    {
        $team = [];
        $rows = $ids === []
            ? []
            : User::query()
                ->where('id', 'IN', new Parameter($ids))
                ->where('roles.permissions.name', 'IN', new Parameter(self::TEAM))
                ->fetchAll();
        foreach ($rows as $user) {
            if ($user instanceof User) {
                $team[$user->id] = true;
            }
        }

        return $team;
    }

    /** Whom a reply form addresses; null when the author is gone. */
    public function authorName(Comment $comment): ?string
    {
        return ( $this->users->users([$comment->userId])[$comment->userId] ?? null )?->name;
    }

    /**
     * Stickers of a page in one read: those in the texts and those set as reactions.
     *
     * @param list<Comment> $comments
     * @param array<string, array<string, int>> $counts
     * @return list<int>
     */
    private static function stickerIds(array $comments, array $counts): array
    {
        $ids = [];
        foreach ($comments as $comment) {
            array_push($ids, ...StickerCatalog::idsIn($comment->body));
        }
        foreach ($counts as $keys) {
            foreach (array_keys($keys) as $key) {
                $id = StickerCatalog::idOfKey((string) $key);
                if ($id !== null) {
                    $ids[] = $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
