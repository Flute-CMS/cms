<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\Comments;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Events\CommentRemoved;
use Flute\Core\Discussion\Events\ReactionChanged;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Moderation\CommentSubject;
use Flute\Core\Discussion\Moderation\PendingComments;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Wire\DiscussionSurface;
use Flute\Core\Discussion\Wire\ReactionStrip;
use Flute\Core\Discussion\Wire\ThreadView;
use Flute\Core\Markdown\PreviewSurface;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\Reports\ReportButton;
use Flute\Core\Moderation\Reports\ReportsQueue;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Wire\WireRegistry;
use Flute\Tests\Support\Discussion\FakeCommentable;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscussionSurfaceTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const TYPE = 'phpunit.article';

    private FakeCommentable $kind;

    private User $owner;

    public function test_a_reaction_toggles_stays_within_the_set_and_needs_the_right_to_see_the_object(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $user = $this->account(0);
        $other = $this->account(0);
        $heard = [];
        events()->addListener(ReactionChanged::NAME, static function (ReactionChanged $e) use (&$heard): void {
            $heard[] = [$e->key, $e->added];
        });

        self::assertTrue($reactions->toggle($user, self::TYPE, '1', 'like'));
        self::assertTrue($reactions->toggle($user, self::TYPE, '1', 'fire'));
        self::assertTrue($reactions->toggle($other, self::TYPE, '1', 'like'));
        self::assertSame(
            ['1' => ['fire' => 1, 'like' => 2]],
            array_map(
                static function (array $row): array {
                    ksort($row);

                    return $row;
                },
                $reactions->counts(self::TYPE, ['1', '2']),
            ),
        );
        self::assertEqualsCanonicalizing(['like', 'fire'], $reactions->mine($user, self::TYPE, ['1', '2'])['1']);
        self::assertSame(['1'], $reactions->subjectsOf($user, self::TYPE), 'one subject however many keys');
        self::assertSame(['1'], $reactions->subjectsOf($user, self::TYPE, 'fire'));
        self::assertSame([], $reactions->subjectsOf($other, self::TYPE, 'fire'));
        self::assertSame([], $reactions->subjectsOf($user, 'another.type'));
        self::assertFalse(
            $reactions->toggle($user, self::TYPE, '1', 'like'),
            'the second click did not take the reaction back',
        );
        self::assertSame([['like', true], ['fire', true], ['like', true], ['like', false]], $heard);

        $strip = $app->get(ReactionStrip::class);
        self::assertNotNull($strip->of(self::TYPE, '1', $other));
        $this->kind->grants[$other->id] = CommentAccess::None;
        self::assertNull(
            $strip->of(self::TYPE, '1', $other),
            'the numbers of an object the viewer may not see were drawn',
        );
        unset($this->kind->grants[$other->id]);

        try {
            db()
                ->insert('reactions')
                ->values([
                    'subject_type' => self::TYPE,
                    'subject_id' => '1',
                    'user_id' => $other->id,
                    'key' => 'like',
                    'created_at' => new DateTimeImmutable(),
                ])
                ->run();
            self::fail('one user holds the same reaction twice');
        } catch (ConstrainException) {
            self::assertSame(1, $reactions->counts(self::TYPE, ['1'])['1']['like']);
        }

        $refused = static function (callable $attempt): string {
            try {
                $attempt();
            } catch (DiscussionDenied $denied) {
                return $denied->getMessage();
            }

            return 'accepted';
        };
        self::assertSame('key', $refused(static fn() => $reactions->toggle($user, self::TYPE, '1', 'skull')));
        self::assertSame('key', $refused(static fn() => $reactions->toggle($user, 'phpunit.unknown', '1', 'like')));
        self::assertSame('access', $refused(static fn() => $reactions->toggle($user, self::TYPE, '404', 'like')));

        $reactions->registerSet('phpunit.post', ['helpful'], static fn(User $u, string $id): bool => $id === 'open');
        self::assertTrue($reactions->toggle($user, 'phpunit.post', 'open', 'helpful'));
        self::assertSame('access', $refused(
            static fn() => $reactions->toggle($user, 'phpunit.post', 'shut', 'helpful'),
        ));
        $reactions->registerSet('phpunit.bare', ['like']);
        self::assertSame('access', $refused(static fn() => $reactions->toggle($user, 'phpunit.bare', '1', 'like')));

        $reactions->registerSet('phpunit.vote', ['up', 'down'], static fn(): bool => true, exclusive: true);
        $reactions->toggle($user, 'phpunit.vote', '1', 'up');
        $reactions->toggle($user, 'phpunit.vote', '1', 'down');
        self::assertSame(['down'], $reactions->mine($user, 'phpunit.vote', ['1'])['1']);
        $reactions->purge('phpunit.vote', '1');

        app(ConfigurationService::class)->set('discussion.reactions.exclusive', [self::TYPE => true]);
        $reactions->toggle($user, self::TYPE, '1', 'heart');
        self::assertSame(
            ['heart'],
            $reactions->mine($user, self::TYPE, ['1'])['1'],
            'an exclusive set kept the previous reaction',
        );

        $this->actAs(null);
        $guest = $this->wire($app, DiscussionSurface::ID, 'react', [
            'type' => self::TYPE,
            'id' => '1',
            'key' => 'like',
        ]);
        self::assertStringContainsString(__('discussion.errors.guest'), self::said($guest));
        self::assertSame(1, $reactions->counts(self::TYPE, ['1'])['1']['like']);

        $this->actAs($other);
        $answer = self::said($this->wire($app, DiscussionSurface::ID, 'react', [
            'type' => self::TYPE,
            'id' => '1',
            'key' => 'like',
        ]));
        self::assertStringContainsString('reactions-', $answer);
        self::assertArrayNotHasKey('like', $reactions->counts(self::TYPE, ['1'])['1']);
    }

    public function test_the_form_posts_through_the_surface_and_markup_in_a_comment_never_runs(): void
    {
        $app = $this->boot();
        $author = $this->account(0);
        $post = fn(array $input): ?ActionResult => $this->wire(
            $app,
            DiscussionSurface::ID,
            'post',
            $input
            + [
                'type' => self::TYPE,
                'id' => '1',
                'field' => 'body_abc',
            ],
        );

        $this->actAs(null);
        self::assertStringContainsString(
            __('discussion.errors.guest'),
            self::said($post(['body_abc' => 'guest text'])),
        );
        self::assertSame(0, $app->get(Comments::class)->count(self::TYPE, '1'));

        $this->actAs($author);
        $empty = $post(['body_abc' => '  ']);
        self::assertFalse($empty->isOk());
        self::assertStringContainsString(
            'body_abc',
            self::said($empty),
            'the error is not addressed to the form that sent it',
        );

        $attack =
            "<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n[SEAM-LINK](javascript:alert(3))\n\n"
            . "<p onclick=\"alert(4)\">SEAM-RAW</p>\n\n:::spoiler <b onmouseover=alert(5)>t</b>\nSEAM-INSIDE\n:::";
        $html = self::html($post(['body_abc' => $attack]));
        self::assertStringContainsString('SEAM-INSIDE', $html);
        self::assertStringContainsString('md-spoiler', $html);
        foreach (['<script', 'onerror=', 'javascript:', 'onclick=', 'onmouseover=', '<img src=x'] as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, self::live($html), $needle . ' reached the page');
        }

        $comment = Comment::query()->where('subjectType', self::TYPE)->fetchOne();
        $reply = self::html($post([
            'parent_id' => $comment->id,
            'field' => 'reply_' . $comment->id,
            'reply_' . $comment->id => 'SEAM-REPLY',
        ]));
        self::assertStringContainsString('comment-branch-' . $comment->id, $reply);
        self::assertStringContainsString('SEAM-REPLY', $reply);

        $restricted = $app->get(WriteRestrictions::class)->restrict($author, 'phpunit', null, 'SEAM-BANNED');
        $refused = $post(['body_abc' => 'after the restriction']);
        self::assertFalse($refused->isOk());
        self::assertStringContainsString('SEAM-BANNED', self::said($refused));
        self::assertSame(2, $app->get(Comments::class)->count(self::TYPE, '1'));
        $app->get(WriteRestrictions::class)->lift($restricted);

        config()->set('moderation.filter_block', 'SEAMWORD');
        $blocked = $post(['body_abc' => 'say seamword']);
        self::assertFalse($blocked->isOk());
        self::assertStringContainsString('body_abc', self::said($blocked), 'the word is not named at the field');
        self::assertStringContainsString('seamword', self::said($blocked));
        self::assertSame(2, $app->get(Comments::class)->count(self::TYPE, '1'));

        $preview = $this->wire($app, PreviewSurface::ID, 'preview', [
            'field' => 'body_abc',
            'target' => 'editor-abc-1',
            'body_abc' => '**SEAM-BOLD** <script>alert(1)</script>',
        ]);
        self::assertStringContainsString('<strong>SEAM-BOLD</strong>', self::html($preview));
        self::assertStringNotContainsString('<script', self::html($preview));
    }

    public function test_a_comment_is_found_by_its_own_id_and_decided_only_by_a_moderator_of_its_thread(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $author = $this->account(0);
        $stranger = $this->account(0);
        $foreignOwner = $this->account(0);
        $this->kind->objects['9'] = $foreignOwner->id;
        $comment = $writer->post($author, self::TYPE, '1', 'SEAM-MINE');
        $act = fn(string $action, array $input = []): ?ActionResult => $this->wire(
            $app,
            DiscussionSurface::ID,
            $action,
            $input
            + [
                'comment_id' => $comment->id,
                'type' => self::TYPE,
                'id' => '9',
            ],
        );
        $status = static fn(): string => Comment::findByPK($comment->id)->status;

        foreach ([$stranger, $foreignOwner] as $who) {
            $this->actAs($who);
            self::assertStringContainsString(__('discussion.errors.access'), self::said($act('hide')));
            self::assertStringContainsString(__('discussion.errors.access'), self::said($act('delete')));
            self::assertStringContainsString(
                __('discussion.errors.access'),
                self::said($act('edit', ['text' => 'taken over'])),
            );
        }
        self::assertSame([Comment::PUBLISHED, 'SEAM-MINE'], [$status(), Comment::findByPK($comment->id)->body]);

        $this->actAs($this->owner);
        self::assertStringContainsString(__('discussion.done.hide'), self::said($act('hide')));
        self::assertSame(Comment::HIDDEN, $status());
        $act('restore');
        self::assertSame(Comment::PUBLISHED, $status());

        $this->actAs($author);
        self::assertStringContainsString('SEAM-EDITED', self::html($act('edit', ['text' => 'SEAM-EDITED'])));
        $act('delete');
        self::assertNotNull(Comment::findByPK($comment->id)->deletedAt);
        self::assertStringContainsString(__('discussion.errors.gone'), self::said($act('delete')));
    }

    public function test_the_thread_tells_each_visitor_why_there_is_or_is_no_form(): void
    {
        $app = $this->boot();
        $view = $app->get(ThreadView::class);
        $visitor = $this->account(0);
        $app->get(CommentWriter::class)->post($visitor, self::TYPE, '1', 'SEAM-FIRST');
        $drawn = static fn(?array $thread): string => (
            $thread === null ? '' : (string) view('ui::partials.discussion.thread', ['thread' => $thread])
        );

        $guest = $drawn($view->thread(self::TYPE, '1', null));
        self::assertStringContainsString(__('discussion.form.guest'), $guest);
        self::assertStringContainsString('SEAM-FIRST', $guest);
        self::assertStringNotContainsString('comments__form', $guest);
        self::assertStringNotContainsString('data-wire-action="react"', $guest, 'a guest is offered to react');

        self::assertStringContainsString('data-wire-action="post"', $drawn($view->thread(self::TYPE, '1', $visitor)));
        self::assertStringNotContainsString('comments__form', $drawn($view->thread(self::TYPE, '1', $visitor, [
            'compact' => true,
        ])));

        $this->kind->closed['1'] = true;
        $closed = $drawn($view->thread(self::TYPE, '1', $visitor));
        self::assertStringContainsString(__('discussion.form.closed'), $closed);
        self::assertStringNotContainsString('comments__form', $closed);
        self::assertStringNotContainsString('_fragment=reply', $closed);
        $this->kind->closed = [];

        $app->get(WriteRestrictions::class)->restrict(
            $visitor,
            CommentWriter::SCOPE,
            new DateTimeImmutable('+2 days'),
            'SEAM-WHY',
        );
        $restricted = $drawn($view->thread(self::TYPE, '1', $visitor));
        self::assertStringContainsString('SEAM-WHY', $restricted);
        self::assertStringNotContainsString('comments__form', $restricted);

        self::assertSame('', $drawn($view->thread('phpunit.unknown', '1', $visitor)));
        self::assertSame('', $drawn($view->thread(self::TYPE, '404', $visitor)));
        self::assertStringContainsString(__('discussion.empty'), $drawn($view->thread(self::TYPE, '2', null)));

        $surface = $app->get(WireRegistry::class)->get(DiscussionSurface::ID);
        $comment = Comment::query()->where('subjectType', self::TYPE)->fetchOne();
        $this->actAs(null);
        self::assertNull($surface->renderFragment(DiscussionSurface::REPLY, PageContext::permissive([
            'comment_id' => $comment->id,
        ])));
        $this->actAs($visitor);
        self::assertNull(
            $surface->renderFragment(DiscussionSurface::REPLY, PageContext::permissive(['comment_id' => $comment->id])),
            'a restricted user got the reply form',
        );
        $this->actAs($this->owner);
        self::assertStringContainsString(
            'reply_' . $comment->id,
            (string) $surface->renderFragment(DiscussionSurface::REPLY, PageContext::permissive([
                'comment_id' => $comment->id,
            ])),
        );
        self::assertNull(
            $surface->renderFragment(DiscussionSurface::EDIT, PageContext::permissive(['comment_id' => $comment->id])),
            'the edit form of another author was given out',
        );
    }

    public function test_a_report_on_a_comment_reaches_the_queue_and_hiding_it_there_hides_the_comment(): void
    {
        $app = $this->boot();
        $author = $this->account(0);
        $reporter = $this->account(0);
        $comment = $app->get(CommentWriter::class)->post($author, self::TYPE, '1', 'SEAM-REPORTED');
        $removed = [];
        events()->addListener(CommentRemoved::NAME, static function (CommentRemoved $e) use (&$removed): void {
            $removed[] = [$e->commentId, $e->by, $e->kind];
        });

        $button = $app->get(ReportButton::class);
        self::assertNotNull($button->action($reporter, CommentSubject::TYPE));
        $thread = $app->get(ThreadView::class);
        $offered = static fn(?array $drawn): bool => (
            str_contains(
                (string) view('ui::partials.discussion.thread', ['thread' => $drawn]),
                'data-wire-surface="' . ReportButton::SURFACE . '"',
            )
            || str_contains(
                (string) view('ui::partials.discussion.thread', ['thread' => $drawn]),
                '_surface=' . rawurlencode(ReportButton::SURFACE),
            )
        );
        self::assertTrue(
            $offered($thread->thread(self::TYPE, '1', $reporter)),
            'a visitor is not offered to report the comment',
        );
        self::assertFalse(
            $offered($thread->thread(self::TYPE, '1', $author)),
            'the author is offered to report their own comment',
        );
        self::assertFalse($offered($thread->thread(self::TYPE, '1', null)));
        self::assertFalse(
            $offered($thread->thread(self::TYPE, '1', $this->owner)),
            'whoever moderates the thread is offered to report instead of deciding',
        );

        $report = $app->get(ContentReports::class)->file(
            $reporter,
            CommentSubject::TYPE,
            (string) $comment->id,
            'abuse',
        );
        self::assertSame([$author->id, 'SEAM-REPORTED'], [$report->subjectOwnerId, $report->subjectPreview]);

        $moderator = $this->account(5, WriteRestrictions::PERMISSION, WriteRestrictions::VIEW_PERMISSION);
        $actor = Actor::fromUser($moderator);
        $page = $app->get(Inbox::class)->page(new InboxQuery($actor, ReportsQueue::KEY));
        self::assertNotNull($page->find((string) $report->id));

        $this->actAs($moderator);
        $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::SUBJECT . 'hide', [
            'source' => ReportsQueue::KEY,
            'item' => (string) $report->id,
        ]);
        self::assertSame(Comment::HIDDEN, Comment::findByPK($comment->id)->status);
        self::assertSame([[$comment->id, 'moderator', 'hidden']], $removed);
        self::assertSame(0, $app->get(Comments::class)->count(self::TYPE, '1'));
    }

    public function test_a_comment_the_reporter_cannot_see_is_as_gone_as_one_that_never_was(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $writer = $app->get(CommentWriter::class);
        $reporter = $this->account(0);
        $this->kind->premoderated['1'] = true;
        $waiting = $writer->post($this->account(0), self::TYPE, '1', 'SEAM-WAITING');
        $this->kind->premoderated['1'] = false;
        $open = $writer->post($this->account(0), self::TYPE, '1', 'SEAM-OPEN');
        self::assertSame(Comment::PENDING, $waiting->status);

        $refusal = static function (callable $file): ?string {
            try {
                $file();
            } catch (ModerationDenied $denied) {
                return $denied->getMessage();
            }

            return null;
        };
        self::assertSame('gone', $refusal(static fn() => $reports->file(
            $reporter,
            CommentSubject::TYPE,
            (string) $waiting->id,
            'abuse',
        )));
        self::assertSame('gone', $refusal(
            static fn() => $reports->file($reporter, CommentSubject::TYPE, '999999999', 'abuse'),
        ));

        $this->kind->grants[$reporter->id] = CommentAccess::None;
        self::assertSame('gone', $refusal(static fn() => $reports->file(
            $reporter,
            CommentSubject::TYPE,
            (string) $open->id,
            'abuse',
        )));
        unset($this->kind->grants[$reporter->id]);
        self::assertNull($refusal(static fn() => $reports->file(
            $reporter,
            CommentSubject::TYPE,
            (string) $open->id,
            'abuse',
        )));
    }

    public function test_a_reported_comment_is_shown_rendered_and_markup_in_it_never_runs(): void
    {
        $app = $this->boot();
        $comment = $app->get(CommentWriter::class)->post(
            $this->account(0),
            self::TYPE,
            '1',
            "**SEAM-BOLD**\n\n<script>alert(1)</script>\n\n<img src=x onerror=alert(2)>\n\n[SEAM-LINK](javascript:alert(3))",
        );
        $report = $app->get(ContentReports::class)->file(
            $this->account(0),
            CommentSubject::TYPE,
            (string) $comment->id,
            ContentReports::OTHER,
            '**SEAM-TYPED** <b>x</b>',
        );

        $this->actAs($this->account(5, WriteRestrictions::PERMISSION, WriteRestrictions::VIEW_PERMISSION));
        $page = (string) $this->open(
            $app,
            '/staff?view=queue&source=' . ReportsQueue::KEY . '&item=' . $report->id,
        )->getContent();

        self::assertStringContainsString('<strong>SEAM-BOLD</strong>', $page);
        self::assertStringContainsString('SEAM-LINK', $page);
        foreach (['<script>alert', '<img src=x', 'onerror=alert', 'href="javascript:'] as $needle) {
            self::assertStringNotContainsStringIgnoringCase($needle, self::live($page), $needle . ' reached the page');
        }
        self::assertStringContainsString(
            '**SEAM-TYPED** &lt;b&gt;x&lt;/b&gt;',
            $page,
            'plain text of a record is no longer shown as typed',
        );
    }

    public function test_waiting_comments_form_a_queue_for_holders_of_the_right(): void
    {
        $app = $this->boot();
        $this->kind->premoderated['1'] = true;
        $comment = $app->get(CommentWriter::class)->post($this->account(0), self::TYPE, '1', 'SEAM-QUEUED');
        $inbox = $app->get(Inbox::class);

        $viewer = Actor::fromUser($this->account(1, WriteRestrictions::VIEW_PERMISSION));
        self::assertNull($inbox->source(PendingComments::KEY, Actor::fromUser($this->account(1))));
        $row = $inbox->page(new InboxQuery($viewer, PendingComments::KEY))->find((string) $comment->id);
        self::assertNotNull($row);
        self::assertSame([], $row->actions, 'whoever may only look was offered a decision');

        $moderator = $this->account(5, WriteRestrictions::PERMISSION, WriteRestrictions::VIEW_PERMISSION);
        $item = $inbox->item(PendingComments::KEY, (string) $comment->id, Actor::fromUser($moderator));
        self::assertSame(['SEAM-QUEUED', 'SEAM-OBJECT-1'], [$item->body, $item->object]);
        $this->actAs($moderator);
        $this->wire($app, Inbox::ACTIONS_SURFACE, 'approve', [
            'source' => PendingComments::KEY,
            'item' => (string) $comment->id,
        ]);
        self::assertSame(Comment::PUBLISHED, Comment::findByPK($comment->id)->status);
        self::assertNull($inbox->item(PendingComments::KEY, (string) $comment->id, Actor::fromUser($moderator)));
    }

    public function test_opening_a_waiting_comment_of_a_vanished_object_writes_nothing(): void
    {
        $app = $this->boot();
        $this->kind->premoderated['1'] = true;
        $comment = $app->get(CommentWriter::class)->post($this->account(0), self::TYPE, '1', 'SEAM-ORPHAN');
        $moderator = Actor::fromUser($this->account(
            5,
            WriteRestrictions::PERMISSION,
            WriteRestrictions::VIEW_PERMISSION,
        ));
        $this->kind->objects = ['2' => $this->owner->id];

        $item = 'unread';
        $queries = $this->queriesOf(static function () use ($app, $comment, $moderator, &$item): void {
            $item = $app->get(Inbox::class)->item(PendingComments::KEY, (string) $comment->id, $moderator);
        });

        self::assertNull($item);
        self::assertSame([], preg_grep('/^\s*(UPDATE|INSERT|DELETE)\b/i', $queries), implode(PHP_EOL, $queries));

        $this->kind->premoderated['2'] = true;
        $kept = $app->get(CommentWriter::class)->post($this->account(0), self::TYPE, '2', 'SEAM-KEPT');
        self::assertSame(1, $app->get(PendingComments::class)->sweep());
        $gone = static fn(int $id): mixed => db()
            ->select('deleted_at')
            ->from('comments')
            ->where('id', $id)
            ->fetchAll()[0]['deleted_at'];
        self::assertNotNull($gone($comment->id));
        self::assertNull($gone($kept->id));
    }

    public function test_pinning_keeps_the_pages_that_were_loaded(): void
    {
        $app = $this->boot();
        $author = $this->account(0);
        $ids = [];
        foreach (range(1, 25) as $n) {
            $row = new Comment();
            $row->subjectType = self::TYPE;
            $row->subjectId = '1';
            $row->userId = $author->id;
            $row->body = 'SEAM-ROW-' . $n;
            $row->saveOrFail();
            $ids[] = $row->id;
        }
        $this->actAs($this->owner);
        $drawn = fn(string $action, array $input): int => substr_count(
            self::html($this->wire($app, DiscussionSurface::ID, $action, $input + ['comment_id' => $ids[12]])),
            'class="comments__branch"',
        );

        self::assertSame(25, $drawn('pin', ['shown' => '25']), 'pinning folded the pages that were loaded');
        self::assertSame(25, $drawn('unpin', ['shown' => '25']));
        self::assertSame(21, $drawn('pin', ['shown' => '3']), 'a short list was not filled up to a page');
        self::assertSame(20, $drawn('unpin', ['shown' => 'x']));
    }

    public function test_a_thread_and_the_numbers_of_a_list_cost_the_same_for_ten_and_for_fifty(): void
    {
        $app = $this->boot();
        $view = $app->get(ThreadView::class);
        $comments = $app->get(Comments::class);
        $reactions = $app->get(Reactions::class);
        $writers = [$this->account(0), $this->account(0), $this->account(0)];
        $viewer = $this->account(0);
        $fill = static function (string $object, int $from, int $to) use ($writers, $reactions): void {
            foreach (range($from, $to) as $n) {
                $row = new Comment();
                $row->subjectType = self::TYPE;
                $row->subjectId = $object;
                $row->userId = $writers[$n % 3]->id;
                $row->body = 'comment **' . $n . '**';
                $row->saveOrFail();
                $reply = new Comment();
                $reply->subjectType = self::TYPE;
                $reply->subjectId = $object;
                $reply->parentId = $row->id;
                $reply->userId = $writers[( $n + 1 ) % 3]->id;
                $reply->body = 'reply ' . $n;
                $reply->saveOrFail();
                $reactions->toggle($writers[$n % 3], Reactions::COMMENT, (string) $row->id, 'like');
            }
        };
        $cost = function () use ($view, $viewer): array {
            $html = '';
            $queries = $this->queriesOf(static function () use ($view, $viewer, &$html): void {
                $html = (string) view('ui::partials.discussion.thread', [
                    'thread' => $view->thread(self::TYPE, '1', $viewer, ['limit' => 100]),
                ]);
            });

            return [count($queries), substr_count($html, 'class="comments__branch"'), $queries];
        };

        $fill('1', 1, 10);
        $cost();
        [$few, $drawnFew] = $cost();
        $fill('1', 11, 50);
        $cost();
        [$many, $drawnMany, $log] = $cost();
        self::assertSame([10, 50], [$drawnFew, $drawnMany]);
        self::assertSame($few, $many, implode(PHP_EOL, $log));
        self::assertLessThanOrEqual(14, $many, implode(PHP_EOL, $log));

        $this->kind->objects += array_fill_keys(array_map(strval(...), range(100, 149)), null);
        foreach (range(100, 149) as $object) {
            $fill((string) $object, 1, 1);
        }
        $ids = array_map(strval(...), range(100, 149));
        foreach ([array_slice($ids, 0, 10), $ids] as $asked) {
            $numbers = [];
            $queries = $this->queriesOf(static function () use ($comments, $reactions, $asked, &$numbers): void {
                $numbers = $comments->counts(self::TYPE, $asked);
                $reactions->counts(self::TYPE, $asked);
            });
            self::assertCount(2, $queries, implode(PHP_EOL, $queries));
            self::assertSame(array_fill_keys($asked, 2), $numbers);
        }
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                $ids = array_column(
                    db()->select('id')->from('comments')->where('subject_type', 'like', 'phpunit.%')->fetchAll(),
                    'id',
                );
                db()->delete('comments')->where('subject_type', 'like', 'phpunit.%')->run();
                db()->delete('reactions')->where('subject_type', 'like', 'phpunit.%')->run();
                foreach (array_chunk(array_map(strval(...), $ids), 500) as $chunk) {
                    db()
                        ->delete('reactions')
                        ->where('subject_type', 'comment')
                        ->where('subject_id', 'IN', new \Cycle\Database\Injection\Parameter($chunk))
                        ->run();
                }
                db()->delete('content_reports')->where('subject_type', CommentSubject::TYPE)->run();
                db()->delete('audit_logs')->where('entity', 'comment')->run();
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    private static function said(?ActionResult $result): string
    {
        return (string) json_encode($result?->operations(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** The markup a result puts on the page. */
    private static function html(?ActionResult $result): string
    {
        $html = '';
        $operations = $result === null ? [] : $result->operations();
        array_walk_recursive($operations, static function ($value, $key) use (&$html): void {
            if ($key === 'html' && is_string($value)) {
                $html .= $value;
            }
        });
        // A whole thread is not sent along: the page fetches it under the thread's id, as here.
        foreach ($operations as $operation) {
            $payload = $operation['payload'] ?? [];
            if ($operation['event'] === 'flute:component.reload' && is_array($payload)) {
                $html .= (string) app(WireRegistry::class)
                    ->get(DiscussionSurface::ID)
                    ?->renderFragment(
                        (string) $payload['id'],
                        PageContext::permissive((array) ( $payload['params'] ?? [] )),
                    );
            }
        }

        return $html;
    }

    /** Markup without the text a visitor typed, which is allowed to mention anything once escaped. */
    private static function live(string $html): string
    {
        return html_entity_decode((string) preg_replace('/&lt;.*?&gt;/s', '', $html));
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->owner = $this->account(3);
        $this->kind = new FakeCommentable(['1' => $this->owner->id, '2' => $this->owner->id]);
        $app->get(CommentableRegistry::class)->register(self::TYPE, $this->kind);

        return $app;
    }
}
