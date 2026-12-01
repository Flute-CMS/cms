<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentWriter;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Thread;
use Flute\Core\Discussion\Wire\ThreadView;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\Discussion\FakeCommentable;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** What the redrawn comment block shows: marks, orders, the counted "show more", forms without scripts. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscussionThreadViewTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const TYPE = 'phpunit.thread';

    private FakeCommentable $kind;

    private User $owner;

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                $ids = array_column(
                    db()->select('id')->from('comments')->where('subject_type', self::TYPE)->fetchAll(),
                    'id',
                );
                db()->delete('comments')->where('subject_type', self::TYPE)->run();
                foreach (array_chunk(array_map(strval(...), $ids), 500) as $chunk) {
                    db()
                        ->delete('reactions')
                        ->where('subject_type', Reactions::COMMENT)
                        ->where('subject_id', 'IN', new \Cycle\Database\Injection\Parameter($chunk))
                        ->run();
                }
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_author_of_the_object_and_the_team_are_marked_next_to_the_name(): void
    {
        $app = $this->boot();
        $writer = $app->get(CommentWriter::class);
        $writer->post($this->account(0), self::TYPE, 'main', 'SEAM-PLAIN');
        $writer->post($this->owner, self::TYPE, 'main', 'SEAM-OWNER');
        $writer->post($this->account(5, 'admin.moderation'), self::TYPE, 'main', 'SEAM-TEAM');

        $marks = [];
        foreach ($app->get(ThreadView::class)->thread(self::TYPE, 'main', null)['branches'] as $branch) {
            $marks[$branch['top']['comment']->body] = [$branch['top']['isOwner'], $branch['top']['isTeam']];
        }

        self::assertSame(
            ['SEAM-TEAM' => [false, true], 'SEAM-OWNER' => [true, false], 'SEAM-PLAIN' => [false, false]],
            $marks,
        );
        $html = $this->drawn($app, null);
        self::assertSame(1, substr_count($html, __('discussion.mark.author')));
        self::assertSame(1, substr_count($html, __('discussion.mark.team')));
    }

    public function test_popular_puts_the_most_reacted_first_and_pages_without_repeats(): void
    {
        $app = $this->boot();
        $reactions = $app->get(Reactions::class);
        $people = [$this->account(0), $this->account(0), $this->account(0)];
        $ids = $this->fill(7, $people[0]);
        foreach ([[$ids[2], 3], [$ids[5], 2], [$ids[0], 1]] as [$id, $likes]) {
            foreach (array_slice($people, 0, $likes) as $user) {
                $reactions->toggle($user, Reactions::COMMENT, (string) $id, 'like');
            }
        }
        $view = $app->get(ThreadView::class);
        $page = static fn(?int $cursor): array => $view->thread(self::TYPE, 'main', null, [
            'order' => Thread::ORDER_TOP,
            'limit' => 3,
            'cursor' => $cursor,
        ]);
        $tops = static fn(array $thread): array => array_map(
            static fn(array $branch): int => $branch['top']['comment']->id,
            $thread['branches'],
        );

        $first = $page(null);
        self::assertSame([$ids[2], $ids[5], $ids[0]], $tops($first));
        self::assertSame([3, 4], [$first['cursor'], $first['rest']]);
        $second = $page($first['cursor']);
        self::assertSame([$ids[6], $ids[4], $ids[3]], $tops($second), 'the rest goes newest first');
        self::assertSame([$ids[1]], $tops($page($second['cursor'])));
        self::assertNull($page($second['cursor'])['cursor']);

        $app->get(ConfigurationService::class)->set('discussion.reactions.enabled', false);
        self::assertSame([Thread::ORDER_NEW, Thread::ORDER_OLD], $view->orders());
        self::assertSame(Thread::ORDER_NEW, $page(null)['order'], 'popular is offered without reactions');
    }

    public function test_show_more_says_how_many_are_left(): void
    {
        $app = $this->boot();
        $this->fill(7, $this->account(0));
        $view = $app->get(ThreadView::class);

        $first = $view->thread(self::TYPE, 'main', null, ['limit' => 3]);
        self::assertSame(4, $first['rest']);
        self::assertStringContainsString(
            translation()->trans('discussion.more_count', [':count' => 3]),
            (string) view('ui::partials.discussion.thread', ['thread' => $first]),
        );
        $second = $view->thread(self::TYPE, 'main', null, ['limit' => 3, 'cursor' => $first['cursor']]);
        self::assertSame(1, $second['rest']);
        self::assertStringContainsString(
            translation()->trans('discussion.more_count', [':count' => 1]),
            (string) view('ui::partials.discussion.page', ['thread' => $second]),
        );
    }

    public function test_the_reply_form_and_the_order_work_from_the_address_alone(): void
    {
        $app = $this->boot();
        $visitor = $this->account(0);
        [$first, $second] = $this->fill(2, $this->account(0));

        $html = $this->drawn($app, $visitor, ['reply' => $first]);
        self::assertSame(1, substr_count($html, 'name="parent_id"'));
        self::assertStringContainsString('name="parent_id" value="' . $first . '"', $html);
        self::assertStringContainsString('?reply=' . $second . '#comment-' . $second, $html);
        self::assertStringContainsString('/phpunit/objects/main?order=old#', $html);
        self::assertStringNotContainsString('maxlength', $html, 'the browser cuts a long comment silently');

        self::assertStringNotContainsString('name="parent_id"', $this->drawn($app, null, ['reply' => $first]));
        $this->kind->closed['main'] = true;
        self::assertStringNotContainsString('name="parent_id"', $this->drawn($app, $visitor, ['reply' => $first]));
    }

    public function test_a_thread_costs_the_same_reads_for_five_and_for_fifty_in_every_order(): void
    {
        $app = $this->boot();
        $view = $app->get(ThreadView::class);
        $reactions = $app->get(Reactions::class);
        $writers = [$this->account(0), $this->account(5, 'admin.moderation'), $this->owner];
        $viewer = $this->account(0);
        $fill = function (int $from, int $to) use ($writers, $reactions): void {
            foreach (range($from, $to) as $n) {
                $row = $this->row($writers[$n % 3], 'comment ' . $n);
                $this->row($writers[( $n + 1 ) % 3], 'reply ' . $n, $row->id);
                $reactions->toggle($writers[$n % 3], Reactions::COMMENT, (string) $row->id, 'like');
            }
        };
        $cost = function (string $order) use ($view, $viewer): int {
            $queries = $this->queriesOf(static function () use ($view, $viewer, $order): void {
                (string) view('ui::partials.discussion.thread', [
                    'thread' => $view->thread(self::TYPE, 'main', $viewer, ['limit' => 100, 'order' => $order]),
                ]);
            });

            return count($queries);
        };
        $orders = [Thread::ORDER_NEW, Thread::ORDER_OLD, Thread::ORDER_TOP];

        $fill(1, 5);
        array_map($cost, $orders);
        $few = array_map($cost, $orders);
        $fill(6, 50);
        array_map($cost, $orders);
        $many = array_map($cost, $orders);

        self::assertSame($few, $many);
        self::assertLessThanOrEqual(15, max($many));
    }

    public function test_a_closed_discussion_says_why_when_its_kind_knows(): void
    {
        $app = $this->boot();
        $reader = $this->account(0);
        $this->kind->closed['main'] = true;

        $stock = $this->drawn($app, $reader);
        self::assertStringContainsString(translation()->trans('discussion.form.closed_hint'), $stock);

        $this->kind->reasons['main'] = 'Archived <b>in 2024</b>';
        $told = $this->drawn($app, $reader);
        self::assertStringContainsString('Archived &lt;b&gt;in 2024&lt;/b&gt;', $told);
        self::assertStringNotContainsString(translation()->trans('discussion.form.closed_hint'), $told);
    }

    /** @return list<int> ids, oldest first */
    private function fill(int $count, User $author): array
    {
        return array_map(fn(int $n): int => $this->row($author, 'SEAM-' . $n)->id, range(1, $count));
    }

    private function row(User $author, string $body, ?int $parentId = null): Comment
    {
        $row = new Comment();
        $row->subjectType = self::TYPE;
        $row->subjectId = 'main';
        $row->parentId = $parentId;
        $row->userId = $author->id;
        $row->body = $body;
        $row->saveOrFail();

        return $row;
    }

    /** @param array<string, mixed> $options */
    private function drawn(App $app, ?User $viewer, array $options = []): string
    {
        return (string) view('ui::partials.discussion.thread', [
            'thread' => $app->get(ThreadView::class)->thread(self::TYPE, 'main', $viewer, $options),
        ]);
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->owner = $this->account(3);
        $this->kind = new FakeCommentable(['main' => $this->owner->id]);
        $app->get(CommentableRegistry::class)->register(self::TYPE, $this->kind);

        return $app;
    }
}
