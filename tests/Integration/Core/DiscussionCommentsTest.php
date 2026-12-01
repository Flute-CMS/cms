<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\Comments;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Events\CommentPosted;
use Flute\Core\Discussion\Events\CommentPublished;
use Flute\Core\Discussion\Events\CommentRemoved;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Thread;
use Flute\Core\Discussion\Wire\ThreadView;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\Discussion\FakeCommentable;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscussionCommentsTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const TYPE = 'phpunit.article';

    private FakeCommentable $kind;

    private User $owner;

    public function test_who_may_write_is_the_objects_call_and_an_unknown_object_takes_nothing(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $visitor = $this->account(0);
        $this->kind->closed['2'] = true;

        $comment = $writer->post($visitor, self::TYPE, '1', "  SEAM-BODY\r\nline  ");
        self::assertSame([Comment::PUBLISHED, "SEAM-BODY\nline", null], [
            $comment->status,
            $comment->body,
            $comment->parentId,
        ]);

        foreach ([
            'closed object' => [$visitor, self::TYPE, '2', 'text'],
            'missing object' => [$visitor, self::TYPE, '404', 'text'],
            'unknown type' => [$visitor, 'phpunit.unknown', '1', 'text'],
        ] as $case => $call) {
            try {
                $writer->post(...$call);
                self::fail($case . ' accepted a comment');
            } catch (DiscussionDenied $denied) {
                self::assertSame('access', $denied->getMessage(), $case);
            }
        }
        self::assertSame(
            Comment::PUBLISHED,
            $writer->post($this->owner, self::TYPE, '2', 'the owner still writes')->status,
        );

        foreach (['empty' => "  \n ", 'too_long' => str_repeat('я', 4001)] as $code => $body) {
            try {
                $writer->post($visitor, self::TYPE, '1', $body);
                self::fail($code . ' was stored');
            } catch (DiscussionDenied $denied) {
                self::assertSame($code, $denied->getMessage());
            }
        }
        self::assertSame(
            ['1' => 1, '2' => 1, '3' => 0],
            $app->get(Comments::class)->counts(self::TYPE, ['1', '2', '3']),
        );
    }

    public function test_a_waiting_comment_is_seen_by_its_author_and_moderators_only_until_approved(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $comments = $app->get(Comments::class);
        $thread = $app->get(Thread::class);
        $this->kind->premoderated['1'] = true;
        $author = $this->account(0);
        $other = $this->account(0);
        $heard = ['posted' => [], 'published' => []];
        events()->addListener(CommentPosted::NAME, static function (CommentPosted $e) use (&$heard): void {
            $heard['posted'][] = $e->status;
        });
        events()->addListener(CommentPublished::NAME, static function (CommentPublished $e) use (&$heard): void {
            $heard['published'][] = $e->commentId;
        });

        $comment = $writer->post($author, self::TYPE, '1', 'SEAM-WAITING');
        self::assertSame(Comment::PENDING, $comment->status);
        self::assertSame(0, $comments->count(self::TYPE, '1'));
        self::assertSame([], $comments->latest(self::TYPE, '1'));
        self::assertSame([], $heard['published']);
        self::assertSame(0, $this->notificationsOf($this->owner), 'the owner was told about a comment nobody approved');

        $seenBy = static fn(?User $viewer, bool $moderate): array => array_map(
            static fn(Comment $c): int => $c->id,
            $thread->page(self::TYPE, '1', $viewer, $moderate, focusId: $comment->id)['top']
            + $thread->page(self::TYPE, '1', $viewer, $moderate, focusId: $comment->id)['pinned'],
        );
        self::assertSame([], $seenBy(null, false), 'a guest saw a waiting comment');
        self::assertSame([], $seenBy($other, false), 'a stranger saw a waiting comment, the address of it included');
        self::assertSame([$comment->id], $seenBy($author, false));
        self::assertSame([$comment->id], $seenBy($this->owner, true));

        try {
            $writer->approve($other, $comment);
            self::fail('a stranger approved');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }
        $writer->approve($this->owner, $comment);
        self::assertSame(Comment::PUBLISHED, Comment::findByPK($comment->id)->status);
        self::assertSame(['posted' => [Comment::PENDING], 'published' => [$comment->id]], $heard);
        self::assertSame(1, $comments->count(self::TYPE, '1'));
        self::assertSame(1, $this->notificationsOf($author), 'the author was not told about the approval');

        self::assertSame(
            Comment::PUBLISHED,
            $writer->post($this->owner, self::TYPE, '1', 'a moderator skips the wait')->status,
        );
    }

    public function test_a_write_restriction_closes_posting_and_editing_in_its_scope_only(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);
        $comment = $writer->post($user, self::TYPE, '1', 'before');

        $elsewhere = $restrictions->restrict($user, 'phpunit.other', null, 'reason');
        self::assertSame('still allowed', $writer->post($user, self::TYPE, '1', 'still allowed')->body);
        $restrictions->lift($elsewhere);

        foreach (['phpunit', CommentWriter::SCOPE, '*'] as $scope) {
            $row = $restrictions->restrict($user, $scope, new DateTimeImmutable('+1 day'), 'SEAM-REASON');
            foreach ([
                'post' => static fn() => $writer->post($user, self::TYPE, '1', 'refused in ' . $scope),
                'edit' => static fn() => $writer->edit($user, $comment, 'changed in ' . $scope),
            ] as $what => $attempt) {
                try {
                    $attempt();
                    self::fail($what . ' passed a restriction in ' . $scope);
                } catch (WriteRestrictedException $refused) {
                    self::assertStringContainsString('SEAM-REASON', $refused->getMessage());
                }
            }
            $restrictions->lift($row);
        }
        self::assertSame('before', Comment::findByPK($comment->id)->body);
        self::assertSame(2, $app->get(Comments::class)->count(self::TYPE, '1'));
    }

    public function test_the_author_edits_within_the_window_and_an_edit_under_premoderation_waits_again(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $author = $this->account(0);
        $comment = $writer->post($author, self::TYPE, '1', 'first');

        try {
            $writer->edit($this->account(0), $comment, 'not mine');
            self::fail('a stranger edited');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }

        $this->kind->premoderated['1'] = true;
        $edited = $writer->edit($author, $comment, 'second');
        self::assertSame(['second', Comment::PENDING], [$edited->body, $edited->status]);
        self::assertNotNull($edited->editedAt);

        $comment->createdAt = new DateTimeImmutable('-16 minutes');
        $comment->saveOrFail();
        try {
            $writer->edit($author, $comment, 'third');
            self::fail('edited after the window');
        } catch (DiscussionDenied $denied) {
            self::assertSame('window', $denied->getMessage());
        }
        self::assertSame('second', Comment::findByPK($comment->id)->body);
    }

    public function test_the_sites_word_lists_refuse_mask_or_hold_a_comment_and_spare_the_owner(): void
    {
        $app = $this->boot();
        config()->set('moderation.filter_block', 'scam*');
        config()->set('moderation.filter_mask', 'дурак');
        config()->set('moderation.filter_review', 'casino');
        $writer = $app->get(CommentWriter::class);
        $author = $this->account(0);

        try {
            $writer->post($author, self::TYPE, '1', 'free SCAAAMMERS here');
            self::fail('a blocked word was stored');
        } catch (ContentBlockedException $blocked) {
            self::assertSame('SCAAAMMERS', $blocked->word);
        }
        self::assertSame(0, $app->get(Comments::class)->counts(self::TYPE, ['1'])['1']);

        $masked = $writer->post($author, self::TYPE, '1', 'ты дуРРак');
        self::assertSame(['ты ******', Comment::PUBLISHED], [$masked->body, $masked->status]);

        self::assertSame(Comment::PENDING, $writer->post($author, self::TYPE, '1', 'best c@sino')->status);
        self::assertSame(
            Comment::PUBLISHED,
            $writer->post($this->owner, self::TYPE, '1', 'casino talk')->status,
            'the thread owner moderates it and is not held',
        );

        $edited = $writer->edit($author, $masked, 'now casino');
        self::assertSame(Comment::PENDING, $edited->status, 'an edit with a review word waits again');
    }

    public function test_a_reply_to_a_reply_remembers_whom_it_answers_and_names_only_a_visible_reply(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $view = $app->get(ThreadView::class);
        $a = $this->account(0);
        $b = $this->account(0);
        $c = $this->account(0);

        $top = $writer->post($a, self::TYPE, '1', 'top');
        $reply = $writer->post($b, self::TYPE, '1', 'reply', $top->id);
        $nested = $writer->post($c, self::TYPE, '1', 'to the reply', $reply->id);
        self::assertSame([null, null, $reply->id], [$top->replyToId, $reply->replyToId, $nested->replyToId]);
        self::assertSame($top->id, $nested->parentId, 'the branch is still the top comment');

        $addressee = static function (?User $viewer) use ($view, $nested): array {
            $branch = $view->thread(self::TYPE, '1', $viewer)['branches'][0];
            $row = array_values(array_filter(
                $branch['replies'],
                static fn(array $item): bool => $item['comment']->id === $nested->id,
            ))[0];

            return [$row['replyTo']?->id, $row['canReply'], $branch['top']['canReply']];
        };
        self::assertSame([$b->id, true, true], $addressee($a));
        self::assertSame([$b->id, false, false], $addressee(null), 'a guest reads the name and gets no button');

        $writer->hide($this->owner, $reply);
        self::assertSame([null, true, true], $addressee($a), 'a hidden reply leaves no name');
        self::assertSame([null, true, true], $addressee($this->owner), 'not even for the one who hid it');
        try {
            $writer->post($a, self::TYPE, '1', 'to the hidden one', $reply->id);
            self::fail('a hidden reply was answered');
        } catch (DiscussionDenied $denied) {
            self::assertSame('parent', $denied->getMessage());
        }

        $writer->restore($this->owner, Comment::findByPK($reply->id));
        self::assertSame($b->id, $addressee($a)[0]);
        $writer->delete($b, Comment::findByPK($reply->id));
        self::assertNull($addressee($a)[0], 'a deleted reply leaves no name');
    }

    public function test_a_reply_to_a_reply_notifies_the_one_answered_and_each_person_once(): void
    {
        $writer = $this->boot()->get(CommentWriter::class);
        $a = $this->account(0);
        $b = $this->account(0);
        $c = $this->account(0);
        $told = fn(): array => [$this->notificationsOf($a), $this->notificationsOf($b), $this->notificationsOf($c)];

        $top = $writer->post($a, self::TYPE, '1', 'top');
        $reply = $writer->post($b, self::TYPE, '1', 'reply', $top->id);
        self::assertSame([1, 0, 0], $told());

        $nested = $writer->post($c, self::TYPE, '1', 'to the reply', $reply->id);
        self::assertSame([2, 1, 0], $told(), 'the one answered and the author of the branch, once each');

        $writer->post($a, self::TYPE, '1', 'the branch author answers', $nested->id);
        self::assertSame([2, 1, 1], $told(), 'only the one answered: the branch author wrote it');

        $writer->post($c, self::TYPE, '1', 'to the branch author', $top->id);
        self::assertSame([3, 1, 1], $told(), 'answered and branch author are one person: one notification');
    }

    public function test_the_object_kind_words_its_own_notifications_or_sends_none(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $visitor = $this->account(0);
        $this->kind->notices = ['posted' => null, 'replied' => 'phpunit.notice.replied'];

        $top = $writer->post($visitor, self::TYPE, '1', 'SEAM-SILENT');
        self::assertSame(0, $this->notificationsOf($this->owner), 'a kind that turned notices off still sent one');

        $writer->post($this->owner, self::TYPE, '1', 'SEAM-ANSWER', $top->id);
        self::assertSame(
            ['phpunit.notice.replied'],
            array_column(
                db()->select('title')->from('notifications')->where('user_id', $visitor->id)->fetchAll(),
                'title',
            ),
        );
    }

    public function test_a_reply_to_a_reply_joins_the_branch_and_a_deleted_parent_keeps_its_replies(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $thread = $app->get(Thread::class);
        $comments = $app->get(Comments::class);
        $a = $this->account(0);
        $b = $this->account(0);
        $removed = [];
        events()->addListener(CommentRemoved::NAME, static function (CommentRemoved $e) use (&$removed): void {
            $removed[] = [$e->commentId, $e->by, $e->kind];
        });

        $parent = $writer->post($a, self::TYPE, '1', 'parent');
        $reply = $writer->post($b, self::TYPE, '1', 'reply', $parent->id);
        $nested = $writer->post($a, self::TYPE, '1', 'reply to the reply', $reply->id);
        self::assertSame([$parent->id, $parent->id], [$reply->parentId, $nested->parentId]);
        self::assertSame(1, $this->notificationsOf($a), 'the author of the parent was not told about the reply');

        try {
            $writer->post($b, self::TYPE, '2', 'wrong thread', $parent->id);
            self::fail('a reply crossed into another object');
        } catch (DiscussionDenied $denied) {
            self::assertSame('parent', $denied->getMessage());
        }
        try {
            $writer->delete($b, $parent);
            self::fail('a stranger deleted');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }

        $writer->delete($a, $parent);
        $page = $thread->page(self::TYPE, '1', null, false);
        self::assertSame([$parent->id], array_map(static fn(Comment $c): int => $c->id, $page['top']));
        self::assertNotNull($page['top'][0]->deletedAt);
        self::assertCount(2, $page['replies'][$parent->id]);
        self::assertSame(2, $comments->count(self::TYPE, '1'), 'a deleted parent took its replies out of the number');
        self::assertSame([[$parent->id, 'author', 'deleted']], $removed);

        $writer->delete($this->owner, $reply);
        $writer->delete($a, $nested);
        self::assertSame(
            [],
            $thread->page(self::TYPE, '1', null, false)['top'],
            'a deleted comment without replies stayed',
        );

        $app->get(Reactions::class)->toggle(
            $b,
            Reactions::COMMENT,
            (string) $writer->post($a, self::TYPE, '1', 'liked')->id,
            'like',
        );
        $comments->purge(self::TYPE, '1');
        self::assertCount(0, db()->select()->from('comments')->where('subject_type', self::TYPE));
        self::assertCount(0, db()->select()->from('reactions')->where('user_id', $b->id));
    }

    public function test_a_hidden_comment_leaks_neither_through_numbers_nor_through_its_address(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $thread = $app->get(Thread::class);
        $comments = $app->get(Comments::class);
        $author = $this->account(0);
        $stranger = $this->account(0);
        $guestOf = static fn(array $page): array => array_map(
            static fn(Comment $c): int => $c->id,
            [...$page['pinned'], ...$page['top']],
        );

        $shown = $writer->post($author, self::TYPE, '1', 'SEAM-SHOWN');
        $hidden = $writer->post($author, self::TYPE, '1', 'SEAM-HIDDEN');
        $under = $writer->post($stranger, self::TYPE, '1', 'SEAM-UNDER-HIDDEN', $hidden->id);
        self::assertSame(3, $comments->count(self::TYPE, '1'));

        try {
            $writer->hide($stranger, $hidden);
            self::fail('a stranger hid a comment');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }
        $writer->hide($this->owner, $hidden);

        self::assertSame(1, $comments->count(self::TYPE, '1'), 'the hidden comment or its replies are still counted');
        self::assertSame(['1' => 1], $comments->counts(self::TYPE, ['1']));
        self::assertSame(
            [$shown->id],
            array_map(static fn(Comment $c): int => $c->id, $comments->latest(self::TYPE, '1')),
        );
        foreach ([null, $stranger] as $viewer) {
            foreach ([$hidden->id, $under->id] as $address) {
                $page = $thread->page(self::TYPE, '1', $viewer, false, focusId: $address);
                self::assertSame([$shown->id], $guestOf($page));
                self::assertNull($page['focus']);
                self::assertSame([], $page['replies']);
            }
            self::assertNull($thread->branch($hidden, $viewer, false));
        }
        self::assertContains(
            $hidden->id,
            $guestOf($thread->page(self::TYPE, '1', $author, false)),
            'the author lost sight of the comment',
        );
        self::assertContains($hidden->id, $guestOf($thread->page(self::TYPE, '1', $this->owner, true)));

        try {
            $app->get(Reactions::class)->toggle($stranger, Reactions::COMMENT, (string) $hidden->id, 'like');
            self::fail('a reaction reached a hidden comment');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }
        try {
            $writer->post($stranger, self::TYPE, '1', 'reply into the dark', $hidden->id);
            self::fail('a reply reached a hidden comment');
        } catch (DiscussionDenied $denied) {
            self::assertSame('parent', $denied->getMessage());
        }

        $writer->restore($this->owner, $hidden);
        self::assertSame(3, $comments->count(self::TYPE, '1'));
    }

    public function test_a_comment_is_announced_as_published_once_whichever_way_it_got_out(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $author = $this->account(0);
        $published = [];
        events()->addListener(CommentPublished::NAME, static function (CommentPublished $e) use (&$published): void {
            $published[] = $e->commentId;
        });

        $shown = $writer->post($author, self::TYPE, '1', 'SEAM-ONCE-SHOWN');
        $writer->hide($this->owner, $shown);
        $writer->restore($this->owner, Comment::findByPK($shown->id));
        $edited = $writer->post($author, self::TYPE, '1', 'SEAM-ONCE-EDITED');
        $approved = $writer->post($author, self::TYPE, '1', 'SEAM-ONCE-APPROVED');

        $this->kind->premoderated['1'] = true;
        $approved = $writer->edit($author, $approved, 'SEAM-ONCE-APPROVED, held again');
        self::assertSame(Comment::PENDING, $approved->status);
        $writer->approve($this->owner, Comment::findByPK($approved->id));
        $edited = $writer->edit($author, $edited, 'SEAM-ONCE-EDITED, held again');
        self::assertSame(Comment::PENDING, $edited->status);
        $writer->hide($this->owner, $edited);
        $writer->restore($this->owner, Comment::findByPK($edited->id));
        $waiting = $writer->post($author, self::TYPE, '1', 'SEAM-ONCE-WAITING');
        $writer->hide($this->owner, $waiting);
        $writer->restore($this->owner, Comment::findByPK($waiting->id));

        self::assertSame([$shown->id, $edited->id, $approved->id, $waiting->id], $published);
    }

    public function test_rank_binds_moderators_by_permission_and_the_owner_spares_only_the_site_owner(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $above = $writer->post($this->account(5), self::TYPE, '1', 'from above');
        $boss = $writer->post($this->account(0, 'admin.boss'), self::TYPE, '1', 'from the site owner');
        $below = $writer->post($this->account(0), self::TYPE, '1', 'from below');
        $staff = $this->account(4, WriteRestrictions::PERMISSION);
        $owner = $this->owner;

        $refused = static function (\Closure $call, string $case): void {
            try {
                $call();
                self::fail($case);
            } catch (DiscussionDenied $denied) {
                self::assertSame('access', $denied->getMessage(), $case);
            }
        };

        $section = $this->account(4);
        $this->kind->grants[$section->id] = CommentAccess::Moderate;
        $refused(static fn() => $writer->hide(
            $section,
            $above,
        ), 'a moderator by a module right hid the comment of a higher rank');
        $refused(static fn() => $writer->hide($staff, $above), 'a staff member hid the comment of a higher rank');
        $refused(static fn() => $writer->delete($staff, $above), 'a staff member deleted the comment of a higher rank');
        $refused(static fn() => $writer->hide($owner, $boss), 'the owner hid the comment of admin.boss');
        $refused(static fn() => $writer->delete($owner, $boss), 'the owner deleted the comment of admin.boss');
        self::assertSame(Comment::PUBLISHED, Comment::findByPK($boss->id)?->status);

        $writer->hide($staff, $below);
        self::assertSame(Comment::HIDDEN, $below->status);

        $writer->hide($this->owner, $above);
        self::assertSame(
            Comment::HIDDEN,
            $above->status,
            'the owner of the object outranks no one and still moderates it',
        );
        $writer->delete($this->owner, Comment::findByPK($above->id));
        self::assertNotNull(Comment::findByPK($above->id)?->deletedAt);
    }

    public function test_a_burst_and_a_repeat_are_cut_off(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $user = $this->account(0);
        app(ConfigurationService::class)->set('discussion.rate_per_minute', 3);

        $writer->post($user, self::TYPE, '1', 'same text');
        try {
            $writer->post($user, self::TYPE, '1', ' same text ');
            self::fail('the same comment was stored twice');
        } catch (DiscussionDenied $denied) {
            self::assertSame('duplicate', $denied->getMessage());
        }

        $writer->post($user, self::TYPE, '1', 'two');
        $writer->post($user, self::TYPE, '1', 'three');
        try {
            $writer->post($user, self::TYPE, '1', 'four');
            self::fail('the fourth comment in a minute passed a limit of three');
        } catch (TooManyRequestsException) {
            self::assertSame(3, $app->get(Comments::class)->count(self::TYPE, '1'));
        }
    }

    public function test_pinned_comments_lead_the_thread_and_pages_follow_the_cursor(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $thread = $app->get(Thread::class);
        app(ConfigurationService::class)->set('discussion.rate_per_minute', 100);
        $user = $this->account(0);
        $ids = [];
        foreach (range(1, 5) as $n) {
            $ids[] = $writer->post($user, self::TYPE, '1', 'comment ' . $n)->id;
        }
        try {
            $writer->pin($user, Comment::findByPK($ids[0]));
            self::fail('a visitor pinned');
        } catch (DiscussionDenied $denied) {
            self::assertSame('access', $denied->getMessage());
        }
        self::assertTrue($writer->pin($this->owner, Comment::findByPK($ids[0])));

        $of = static fn(array $rows): array => array_map(static fn(Comment $c): int => $c->id, $rows);
        $first = $thread->page(self::TYPE, '1', null, false, Thread::ORDER_NEW, 2);
        self::assertSame([[$ids[0]], [$ids[4], $ids[3]], $ids[3]], [
            $of($first['pinned']),
            $of($first['top']),
            $first['cursor'],
        ]);
        $second = $thread->page(self::TYPE, '1', null, false, Thread::ORDER_NEW, 2, $first['cursor']);
        self::assertSame([[], [$ids[2], $ids[1]], null], [
            $of($second['pinned']),
            $of($second['top']),
            $second['cursor'],
        ]);
        $old = $thread->page(self::TYPE, '1', null, false, Thread::ORDER_OLD, 10);
        self::assertSame([$ids[1], $ids[2], $ids[3], $ids[4]], $of($old['top']));

        $focused = $thread->page(self::TYPE, '1', null, false, Thread::ORDER_NEW, 2, focusId: $ids[1]);
        self::assertSame(
            [$ids[1], $ids[0]],
            $of($focused['pinned']),
            'the addressed comment is off the page and was not brought in',
        );
        self::assertFalse($writer->pin($this->owner, Comment::findByPK($ids[0])));
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                db()->delete('comments')->where('subject_type', 'like', 'phpunit.%')->run();
                db()->delete('reactions')->where('subject_type', 'like', 'phpunit.%')->run();
                db()->delete('audit_logs')->where('entity', 'comment')->run();
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function notificationsOf(User $user): int
    {
        return db()->select()->from('notifications')->where('user_id', $user->id)->count();
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->owner = $this->account(3);
        $this->kind = new FakeCommentable(['1' => $this->owner->id, '2' => $this->owner->id, '3' => null]);
        $app->get(CommentableRegistry::class)->register(self::TYPE, $this->kind);
        self::assertSame(CommentAccess::None, $app->get(CommentableRegistry::class)->access(
            null,
            'phpunit.unknown',
            '1',
        ));

        return $app;
    }
}
