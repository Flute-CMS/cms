<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\ContentReport;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Events\ContentReported;
use Flute\Core\Moderation\Events\ContentReportResolved;
use Flute\Core\Moderation\Events\InboxItemAnnounced;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\Reports\ReportButton;
use Flute\Core\Moderation\Reports\ReportsQueue;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\FakeReportable;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContentReportsTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const TYPE = 'phpunit.post';

    private FakeReportable $kind;

    private User $author;

    public function test_one_person_reports_one_object_once_and_what_may_not_be_reported_is_refused(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $reporter = $this->account(0);
        $heard = [];
        events()->addListener(ContentReported::NAME, static function (ContentReported $e) use (&$heard): void {
            $heard[] = $e->reportId;
        });
        $announced = 0;
        events()->addListener(InboxItemAnnounced::NAME, static function () use (&$announced): void {
            $announced++;
        });

        $first = $reports->file($reporter, self::TYPE, '1', 'spam', ' SEAM-COMMENT ');
        $again = $reports->file($reporter, self::TYPE, '1', 'abuse');
        self::assertSame($first->id, $again->id);
        self::assertSame('spam', $again->reasonCode, 'the repeated report rewrote the first one');
        self::assertSame([$first->id], $heard);
        self::assertSame(['SEAM-COMMENT', 'SEAM-TITLE-1', 'SEAM-TEXT-1', $this->author->id], [
            $first->comment,
            $first->subjectTitle,
            $first->subjectPreview,
            $first->subjectOwnerId,
        ]);

        $reports->file($this->account(0), self::TYPE, '1', 'abuse');
        self::assertSame(1, $announced, 'the second report on the same object was announced as a new record');

        $restricted = $this->account(0);
        $app->get(WriteRestrictions::class)->restrict($restricted, '*', null, 'reason');
        foreach ([
            'type' => [$reporter, 'phpunit.unknown', '1', 'spam', null],
            'reason' => [$reporter, self::TYPE, '2', 'because', null],
            'comment' => [$reporter, self::TYPE, '2', ContentReports::OTHER, '  '],
            'gone' => [$reporter, self::TYPE, '404', 'spam', null],
            'own' => [$this->author, self::TYPE, '2', 'spam', null],
            'restricted' => [$restricted, self::TYPE, '2', 'spam', null],
        ] as $code => $call) {
            try {
                $reports->file(...$call);
                self::fail($code . ' was accepted');
            } catch (ModerationDenied $denied) {
                self::assertSame($code, $denied->getMessage());
            }
        }
        $stored = db()->select()->from('content_reports')->where('subject_type', self::TYPE)->count();
        self::assertSame(2, $stored);
    }

    public function test_the_button_is_for_signed_in_visitors_repeats_change_nothing_and_a_burst_is_cut_off(): void
    {
        $app = $this->boot();
        $button = $app->get(ReportButton::class);
        $reporter = $this->account(0);
        $send = fn(string $id, array $input = []): ?ActionResult => $this->wire(
            $app,
            ReportButton::SURFACE,
            ReportButton::ACTION,
            [
                'type' => self::TYPE,
                'id' => $id,
            ]
            + $input
            + ['reason' => 'spam'],
        );
        $said = static fn(?ActionResult $result): string => (string) json_encode(
            $result?->operations(),
            JSON_UNESCAPED_UNICODE,
        );
        $stored = static fn(): int => db()
            ->select()
            ->from('content_reports')
            ->where('subject_type', self::TYPE)
            ->count();

        self::assertNull($button->action(null, self::TYPE), 'a guest is offered to report');
        self::assertNull($button->action($reporter, 'phpunit.unknown'));
        $this->actAs(null);
        self::assertNull($send('1'));

        $this->actAs($reporter);
        self::assertStringContainsString(__('moderation.report.sent'), $said($send('1')));
        self::assertStringContainsString(__('moderation.report.already'), $said($send('1', ['reason' => 'abuse'])));
        self::assertSame(1, $stored());

        self::assertFalse($send('2', ['reason' => ContentReports::OTHER])->isOk(), 'the comment was not asked for');
        self::assertSame(1, $stored());

        foreach (['2', '3'] as $id) {
            $send($id);
        }
        self::assertSame(3, $stored());
        self::assertStringContainsString(
            __('moderation.report.too_fast'),
            $said($send('4')),
            'the sixth try in a minute went through',
        );
        self::assertSame(3, $stored());
    }

    public function test_reports_and_the_copy_of_the_object_are_shown_only_to_holders_of_the_right(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $lead = $reports->file($this->account(0), self::TYPE, '1', ContentReports::OTHER, 'SEAM-PRIVATE-COMMENT');
        $address = '/staff?view=queue&source=' . ReportsQueue::KEY . '&item=' . $lead->id;
        $reject = ['source' => ReportsQueue::KEY, 'item' => (string) $lead->id];

        $this->actAs($this->account(5, StaffNotes::PERMISSION));
        $denied = $this->open($app, $address);
        self::assertSame(403, $denied->getStatusCode());
        self::assertStringNotContainsString('SEAM-TEXT-1', (string) $denied->getContent());
        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::REJECT, $reject));

        $this->actAs($this->account(0));
        self::assertContains($this->open($app, $address)->getStatusCode(), [403, 404]);

        $this->actAs($this->account(5, WriteRestrictions::VIEW_PERMISSION));
        $page = (string) $this->open($app, $address)->getContent();
        foreach (['SEAM-TITLE-1', 'SEAM-TEXT-1', 'SEAM-PRIVATE-COMMENT', '/phpunit/objects/1', 'SEAM-KIND'] as $shown) {
            self::assertStringContainsString($shown, $page);
        }
        self::assertStringContainsString(
            'href="' . url('profile/' . $this->author->getUrl()) . '"',
            $page,
            'an author without a player is not shown beside the record',
        );
        self::assertStringNotContainsString('SEAM-HIDE', $page, 'the view right alone is offered a decision');
        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::REJECT, $reject));
        self::assertSame(ContentReport::OPEN, ContentReport::findByPK($lead->id)->status);
    }

    public function test_a_decision_closes_every_report_on_the_object_and_tells_each_reporter_once(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $one = $this->account(0);
        $two = $this->account(0);
        foreach ([[$one, 'ru'], [$two, 'en']] as [$reporter, $locale]) {
            $reporter->locale = $locale;
            $reporter->save();
        }
        $moderator = $this->account(5, WriteRestrictions::PERMISSION);
        $queue = $app->get(ReportsQueue::class);
        $before = $queue->count(Actor::fromUser($moderator));
        $lead = $reports->file($one, self::TYPE, '1', 'spam');
        $reports->file($two, self::TYPE, '1', 'abuse');
        $other = $reports->file($one, self::TYPE, '2', 'spam');
        $resolved = [];
        events()->addListener(ContentReportResolved::NAME, static function (ContentReportResolved $e) use (
            &$resolved,
        ): void {
            $resolved[] = [$e->subjectId, $e->status];
        });
        $this->actAs($moderator);

        self::assertSame(
            $before + 2,
            $queue->count(Actor::fromUser($moderator)),
            'two reports on one object are two records',
        );
        $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::REJECT, [
            'source' => ReportsQueue::KEY,
            'item' => (string) $lead->id,
            'note' => 'SEAM-NOTE',
        ]);

        $closed = db()
            ->select('status', 'resolved_by', 'resolution')
            ->from('content_reports')
            ->where('subject_id', '1')
            ->fetchAll();
        self::assertSame(
            [
                [ContentReport::REJECTED, $moderator->id, 'SEAM-NOTE'],
                [ContentReport::REJECTED, $moderator->id, 'SEAM-NOTE'],
            ],
            array_map(static fn(array $row): array => [
                $row['status'],
                (int) $row['resolved_by'],
                $row['resolution'],
            ], $closed),
        );
        self::assertSame(
            ContentReport::OPEN,
            ContentReport::findByPK($other->id)->status,
            'another object was closed too',
        );
        self::assertSame([['1', ContentReport::REJECTED]], $resolved);
        self::assertSame($before + 1, $queue->count(Actor::fromUser($moderator)));
        foreach ([$one, $two] as $reporter) {
            $notes = db()
                ->select('title', 'content')
                ->from('notifications')
                ->where('user_id', $reporter->id)
                ->fetchAll();
            self::assertCount(1, $notes);
            self::assertStringContainsString('SEAM-NOTE', (string) $notes[0]['content']);
            self::assertSame(
                translation()->trans('moderation.notify.report_rejected_title', [], $reporter->locale),
                $notes[0]['title'],
                'the reporter was told in a language that is not theirs',
            );
        }
        self::assertNotSame(
            translation()->trans('moderation.notify.report_rejected_title', [], 'ru'),
            translation()->trans('moderation.notify.report_rejected_title', [], 'en'),
        );
        self::assertNull(
            $queue->item((string) $lead->id, Actor::fromUser($moderator)),
            'a decided record is still in the queue',
        );
        self::assertSame(
            $lead->id,
            $reports->file($one, self::TYPE, '1', 'fraud')->id,
            'a decided object was reported again',
        );
    }

    public function test_the_modules_action_runs_first_and_a_failed_one_leaves_the_report_open(): void
    {
        $app = $this->boot();
        $lead = $app->get(ContentReports::class)->file($this->account(0), self::TYPE, '1', 'spam');
        $moderator = $this->account(5, WriteRestrictions::PERMISSION);
        $this->actAs($moderator);
        $input = ['source' => ReportsQueue::KEY, 'item' => (string) $lead->id];
        $audited = static fn(): int => db()
            ->select()
            ->from('audit_logs')
            ->where('action', 'moderation.report.resolved')
            ->count();

        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::SUBJECT . 'Bad Key', $input));
        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::SUBJECT . 'restore', $input));

        $this->kind->failing = true;
        $failed = $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::SUBJECT . 'hide', $input);
        $said = (string) json_encode($failed?->operations(), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString(__('moderation.errors.perform'), $said);
        self::assertStringNotContainsString(
            'SEAM-INTERNAL-DETAIL',
            $said,
            'the module\'s error text reached the screen',
        );
        self::assertSame(ContentReport::OPEN, ContentReport::findByPK($lead->id)->status);
        self::assertSame(0, $audited());
        self::assertSame(
            [],
            $app->get(\Flute\Core\Moderation\InboxHistory::class)->of(ReportsQueue::KEY, (string) $lead->id),
        );

        $this->kind->failing = false;
        $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::SUBJECT . 'hide', $input);
        self::assertSame(['hide:1'], $this->kind->performed);
        self::assertSame(ContentReport::RESOLVED, ContentReport::findByPK($lead->id)->status);
        self::assertSame(1, $audited());
    }

    public function test_hide_and_restrict_acts_on_the_object_restricts_its_author_and_names_the_report_as_origin(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $lead = $app->get(ContentReports::class)->file($this->account(0), self::TYPE, '1', 'abuse');
        $input =
            [
                'source' => ReportsQueue::KEY,
                'item' => (string) $lead->id,
                'object' => 'hide',
            ] + $this->restrictionInput($app, 'phpunit', '7d', 'SEAM-PUNISHED');

        $junior = $this->account(1, WriteRestrictions::PERMISSION);
        $this->actAs($junior);
        self::assertNull(
            $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::PUNISH, $input),
            'a moderator below the author was offered to restrict them',
        );

        $moderator = $this->account(5, WriteRestrictions::PERMISSION);
        $this->actAs($moderator);
        $this->wire($app, Inbox::ACTIONS_SURFACE, ReportsQueue::PUNISH, $input);

        $row = $restrictions->active($this->author, 'phpunit');
        self::assertNotNull($row);
        self::assertSame(['phpunit', 'SEAM-PUNISHED', 'report:' . $lead->id, $moderator->id], [
            $row->scope,
            $row->reason,
            $row->origin,
            $row->createdBy,
        ]);
        self::assertFalse(
            $restrictions->isRestricted($this->author, 'elsewhere'),
            'the restriction left the object\'s scope',
        );
        self::assertSame(['hide:1'], $this->kind->performed);
        self::assertSame(ContentReport::RESOLVED, ContentReport::findByPK($lead->id)->status);
        self::assertSame(1, $restrictions->liftByOrigin('report:' . $lead->id));
    }

    public function test_opening_a_record_whose_object_is_gone_writes_nothing_and_the_cron_closes_it(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $lead = $reports->file($this->account(0), self::TYPE, '1', 'spam');
        $kept = $reports->file($this->account(0), self::TYPE, '2', 'spam');
        $moderator = $this->account(5, WriteRestrictions::PERMISSION);
        $this->actAs($moderator);
        $this->kind->objects = ['2' => $this->kind->objects['2']];

        self::assertSame(
            200,
            $this->open($app, '/staff?view=queue&source=' . ReportsQueue::KEY . '&item=' . $lead->id)->getStatusCode(),
        );
        self::assertNull($app->get(ReportsQueue::class)->item((string) $lead->id, Actor::fromUser($moderator)));
        self::assertSame(ContentReport::OPEN, ContentReport::findByPK($lead->id)->status, 'reading closes nothing');

        self::assertSame(1, $reports->sweep());
        $closed = ContentReport::findByPK($lead->id);
        self::assertSame([ContentReport::RESOLVED, 'subject_removed', null], [
            $closed->status,
            $closed->resolution,
            $closed->resolvedBy,
        ]);
        self::assertSame(ContentReport::OPEN, ContentReport::findByPK($kept->id)->status);
        self::assertSame(0, $reports->sweep());
    }

    public function test_a_page_of_the_queue_asks_no_module_and_costs_the_same_for_three_and_for_fifteen_objects(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $queue = $app->get(ReportsQueue::class);
        $moderator = $this->account(5, WriteRestrictions::PERMISSION);
        $query = new InboxQuery(Actor::fromUser($moderator), ReportsQueue::KEY, ['type' => self::TYPE], perPage: 50);
        $fill = function (int $from, int $to) use ($reports): void {
            for ($i = $from; $i <= $to; $i++) {
                $this->kind->objects['q' . $i] = ['text' => 'SEAM-Q-' . $i, 'owner' => $this->author->id];
                $reports->file($this->account(0), self::TYPE, 'q' . $i, 'spam');
            }
        };

        $fill(1, 3);
        $few = $this->queriesOf(static fn() => $queue->page($query));
        $fill(4, 15);
        $this->kind->snapshots = 0;
        $page = null;
        $many = $this->queriesOf(static function () use ($queue, $query, &$page): void {
            $page = $queue->page($query);
        });

        self::assertSame(15, $page->total);
        self::assertSame('SEAM-Q-1', $page->items[0]->body, 'the longest waiting record is not first');
        self::assertSame(0, $this->kind->snapshots, 'the list asked the module about every row');
        self::assertCount(count($few), $many, implode(PHP_EOL, $many));

        self::assertSame(
            1,
            $queue->page(new InboxQuery(Actor::fromUser($moderator), ReportsQueue::KEY, search: 'SEAM-Q-7'))->total,
        );
        self::assertSame(0, $queue->page(new InboxQuery(Actor::fromUser($moderator), ReportsQueue::KEY, [
            'type' => self::TYPE,
            'reason' => 'fraud',
        ]))->total);
        self::assertSame(
            14,
            $queue->page(
                new InboxQuery(
                    Actor::fromUser($moderator),
                    ReportsQueue::KEY,
                    ['type' => self::TYPE],
                    exclude: [
                        $page->items[0]->id,
                    ],
                ),
            )->total,
        );
    }

    public function test_a_report_older_than_the_term_counts_as_overdue(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $queue = $app->get(ReportsQueue::class);
        $actor = Actor::fromUser($this->account(5, WriteRestrictions::VIEW_PERMISSION));
        $late = $queue->overdue($actor);
        $old = $reports->file($this->account(0), self::TYPE, '1', 'spam');
        $reports->file($this->account(0), self::TYPE, '2', 'spam');
        self::assertSame($late, $queue->overdue($actor), 'a fresh report is overdue');

        db()
            ->update('content_reports', ['created_at' => new DateTimeImmutable('-3 days')])
            ->where('id', $old->id)
            ->run();
        orm()->getHeap()->clean();
        self::assertSame($late + 1, $queue->overdue($actor));
        self::assertTrue($queue->item((string) $old->id, $actor)->overdue());
    }

    public function test_counts_and_pages_do_not_stop_at_a_thousand_reported_objects(): void
    {
        $app = $this->boot();
        $queue = $app->get(ReportsQueue::class);
        $actor = Actor::fromUser($this->account(5, WriteRestrictions::VIEW_PERMISSION));
        $reporter = $this->account(0);
        $before = $queue->count($actor);
        $late = $queue->overdue($actor);

        $rows = [];
        foreach (range(1, 1005) as $n) {
            $rows[] = [
                $reporter->id,
                self::TYPE,
                'bulk-' . $n,
                'SEAM-BULK',
                'spam',
                ContentReport::OPEN,
                new DateTimeImmutable('-3 days'),
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            $insert = db()
                ->insert('content_reports')
                ->columns(
                    'reporter_id',
                    'subject_type',
                    'subject_id',
                    'subject_title',
                    'reason_code',
                    'status',
                    'created_at',
                );
            foreach ($chunk as $row) {
                $insert->values($row);
            }
            $insert->run();
        }

        self::assertSame($before + 1005, $queue->count($actor));
        self::assertSame($late + 1005, $queue->overdue($actor));
        $last = $queue->page(new InboxQuery($actor, ReportsQueue::KEY, ['type' => self::TYPE], page: 41, perPage: 25));
        self::assertSame([1005, 5, false], [$last->total, count($last->items), $last->hasMore]);
    }

    public function test_the_third_reporter_announces_the_record_again_as_urgent_and_only_once(): void
    {
        $app = $this->boot();
        $reports = $app->get(ContentReports::class);
        $heard = [];
        events()->addListener(InboxItemAnnounced::NAME, static function (InboxItemAnnounced $e) use (&$heard): void {
            $heard[] = [$e->item->id, $e->item->urgent];
        });

        $lead = $reports->file($this->account(0), self::TYPE, '1', 'spam');
        foreach ([1, 2, 3] as $ignored) {
            $reports->file($this->account(0), self::TYPE, '1', 'abuse');
        }

        self::assertSame([[(string) $lead->id, false], [(string) $lead->id, true]], $heard);
    }

    protected function tearDown(): void
    {
        try {
            db()->delete('content_reports')->where('subject_type', self::TYPE)->run();
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }

        parent::tearDown();
    }

    private function boot(): App
    {
        $app = $this->bootApp('/staff');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->author = $this->account(3);
        $this->kind = new FakeReportable([
            '1' => ['text' => 'SEAM-TEXT-1', 'owner' => $this->author->id],
            '2' => ['text' => 'SEAM-TEXT-2', 'owner' => $this->author->id],
            '3' => ['text' => 'SEAM-TEXT-3', 'owner' => $this->author->id],
            '4' => ['text' => 'SEAM-TEXT-4', 'owner' => $this->author->id],
        ]);
        // Only the test's kind: the sweep and the queue then leave reports on the site's own objects alone.
        $registry = new ReportableRegistry();
        $registry->register(self::TYPE, $this->kind);
        $app->bind(ReportableRegistry::class, $registry);

        return $app;
    }
}
