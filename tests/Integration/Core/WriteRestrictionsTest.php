<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\Controllers\StaffNotesController;
use Flute\Core\Moderation\Events\WriteRestrictionApplied;
use Flute\Core\Moderation\Events\WriteRestrictionLifted;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\ReasonPresets;
use Flute\Core\Moderation\Restrictions\RestrictionItems;
use Flute\Core\Moderation\Restrictions\RestrictionsActivity;
use Flute\Core\Moderation\Restrictions\RestrictionsList;
use Flute\Core\Moderation\StaffNotes;
use Flute\Core\Moderation\Surfaces\LiftRestriction;
use Flute\Core\Moderation\Surfaces\RestrictWriting;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Moderation\Values\ReasonPreset;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Actor;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WriteRestrictionsTest extends IntegrationTestCase
{
    use ModerationHarness;

    private const MODERATE = WriteRestrictions::PERMISSION;

    public function test_a_restriction_stops_its_scope_and_a_whole_site_one_stops_every_scope_until_it_ends(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);

        $forum = $restrictions->restrict($user, 'forum', new DateTimeImmutable('+1 hour'), 'SEAM-REASON');
        self::assertTrue($restrictions->isRestricted($user, 'forum'));
        self::assertFalse($restrictions->isRestricted($user, 'chat'), 'a forum restriction closed the chat');
        self::assertFalse($restrictions->isRestricted($this->account(0), 'forum'), 'another user is restricted too');

        try {
            $restrictions->assertCanWrite($user, 'forum');
            self::fail('a restricted user was let through');
        } catch (WriteRestrictedException $e) {
            self::assertSame($forum->id, $e->restriction->id);
            self::assertStringContainsString('SEAM-REASON', $e->getMessage());
        }

        $restrictions->restrict($user, '*', null, 'SEAM-EVERYWHERE');
        self::assertTrue($restrictions->isRestricted($user, 'chat'));
        self::assertNull($restrictions->active($user, 'forum')?->until, 'the one without an end must win');

        foreach ($restrictions->activeAll($user) as $row) {
            self::assertTrue($restrictions->lift($row));
        }
        $restrictions->assertCanWrite($user, 'forum');

        db()
            ->update('user_write_restrictions', [
                'until' => new DateTimeImmutable('-1 minute'),
                'lifted_at' => null,
            ])
            ->where('id', $forum->id)
            ->run();
        self::assertFalse($restrictions->isRestricted($user, 'forum'), 'a restriction past its end still blocks');
        self::assertFalse(
            $restrictions->lift(WriteRestriction::findByPK($forum->id)),
            'an ended restriction was lifted',
        );
        self::assertCount(2, $restrictions->history($user));
    }

    public function test_bad_input_is_refused_before_anything_is_stored(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);

        foreach ([
            'scope' => ['Forum Posts', null, 'reason'],
            'reason' => ['forum', null, '  '],
            'until' => ['forum', new DateTimeImmutable('-1 hour'), 'reason'],
        ] as $code => [$scope, $until, $reason]) {
            try {
                $restrictions->restrict($user, $scope, $until, $reason);
                self::fail($code . ' was accepted');
            } catch (ModerationDenied $denied) {
                self::assertSame($code, $denied->getMessage());
            }
        }
        self::assertSame([], $restrictions->history($user));
    }

    public function test_lifting_by_origin_lifts_only_that_origin_and_tells_listeners(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);
        $heard = [];
        events()->addListener(WriteRestrictionApplied::NAME, static function (WriteRestrictionApplied $e) use (
            &$heard,
        ): void {
            $heard[] = ['applied', $e->origin, $e->scope];
        });
        events()->addListener(WriteRestrictionLifted::NAME, static function (WriteRestrictionLifted $e) use (
            &$heard,
        ): void {
            $heard[] = ['lifted', $e->origin, $e->scope];
        });

        $restrictions->restrict($user, 'chat', null, 'kept', origin: 'phpunit:1');
        $restrictions->restrict($user, 'forum', null, 'lifted', origin: 'phpunit:2');

        self::assertSame(1, $restrictions->liftByOrigin('phpunit:2'));
        self::assertSame(0, $restrictions->liftByOrigin('phpunit:2'), 'a lifted restriction was lifted again');
        self::assertSame(0, $restrictions->liftByOrigin(''));
        self::assertTrue($restrictions->isRestricted($user, 'chat'));
        self::assertFalse($restrictions->isRestricted($user, 'forum'));
        self::assertSame(
            [
                ['applied', 'phpunit:1', 'chat'],
                ['applied', 'phpunit:2', 'forum'],
                ['lifted',  'phpunit:2', 'forum'],
            ],
            $heard,
        );
    }

    public function test_only_a_moderator_who_outranks_the_user_is_offered_the_actions_and_may_run_them(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $card = $app->get(UserCard::class);
        $user = $this->account(0);
        $moderator = $this->account(5, self::MODERATE);
        $peer = $this->account(5, self::MODERATE);
        $senior = $this->account(9);
        $viewer = $this->account(5, WriteRestrictions::VIEW_PERMISSION);
        $offered = static fn(User $subject, ?User $as): array => array_map(
            static fn(array $entry): string => $entry['action']->id,
            $card->actions($subject, $as),
        );

        $this->actAs($moderator);
        self::assertContains(RestrictWriting::ID, $offered($user, $moderator));
        self::assertNotContains(LiftRestriction::ID, $offered($user, $moderator), 'nothing to lift yet');
        foreach ([$peer, $senior, $moderator] as $untouchable) {
            self::assertNotContains(RestrictWriting::ID, $offered($untouchable, $moderator));
            try {
                $restrictions->restrict($untouchable, '*', null, 'reason', $moderator);
                self::fail('a moderator restricted someone they do not outrank');
            } catch (ModerationDenied $denied) {
                self::assertSame('rank', $denied->getMessage());
            }
        }

        $input = ['user' => $user->id] + $this->restrictionInput($app, '*', '1d', 'SEAM-WIRE');
        foreach ([$viewer, $user, null] as $stranger) {
            $this->actAs($stranger);
            self::assertNotContains(RestrictWriting::ID, $offered($user, $stranger));
            self::assertNull($this->wire($app, UserCard::ACTIONS_SURFACE, RestrictWriting::ID, $input));
        }
        self::assertSame([], $restrictions->history($user), 'the action ran without the right');

        $this->actAs($moderator);
        self::assertNotNull($this->wire($app, UserCard::ACTIONS_SURFACE, RestrictWriting::ID, ['reason' => '']
        + $input));
        self::assertSame([], $restrictions->history($user), 'an empty reason was accepted');
        self::assertNotNull($this->wire($app, UserCard::ACTIONS_SURFACE, RestrictWriting::ID, $input));
        $row = $restrictions->active($user);
        self::assertNotNull($row);
        self::assertSame(['SEAM-WIRE', $moderator->id, '*'], [$row->reason, $row->createdBy, $row->scope]);
        self::assertEqualsWithDelta(time() + 86400, $row->until?->getTimestamp(), 5);

        self::assertContains(LiftRestriction::ID, $offered($user, $moderator));
        $this->actAs($viewer);
        self::assertNull($this->wire($app, UserCard::ACTIONS_SURFACE, LiftRestriction::ID, ['user' => $user->id]));
        self::assertTrue($restrictions->isRestricted($user, 'anything'));

        $this->actAs($moderator);
        $this->wire($app, UserCard::ACTIONS_SURFACE, LiftRestriction::ID, ['user' => $user->id]);
        self::assertFalse($restrictions->isRestricted($user, 'anything'));
        self::assertSame($moderator->id, $restrictions->history($user)[0]->liftedBy);
    }

    public function test_the_form_offers_module_reasons_and_takes_the_term_a_reason_suggests(): void
    {
        $app = $this->boot();
        $app->get(ReasonPresets::class)->register(static fn(string $scope): array => [
            new ReasonPreset('3.2 Insults', 'SEAM-PRESET', 7200, '/rules#3-2'),
            new ReasonPreset('No term', 'SEAM-OPEN'),
        ]);
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);
        $this->actAs($this->account(5, self::MODERATE));
        $send = fn(array $input) => $this->wire(
            $app,
            UserCard::ACTIONS_SURFACE,
            RestrictWriting::ID,
            $input
            + [
                'user' => $user->id,
            ],
        );

        $send($this->restrictionInput($app, '*', 'preset', '', 'No term'));
        self::assertNull($restrictions->active($user), 'a reason without a term was taken as "no end"');

        $send($this->restrictionInput($app, '*', 'preset', '', '3.2 Insults'));
        $rows = $restrictions->activeAll($user);
        self::assertCount(1, $rows);
        self::assertSame(['SEAM-PRESET', '/rules#3-2'], [$rows[0]->reason, $rows[0]->reasonUrl]);
        self::assertEqualsWithDelta(time() + 7200, $rows[0]->until?->getTimestamp(), 5);

        $send($this->restrictionInput($app, '*', 'forever', 'SEAM-OWN'));
        self::assertSame('SEAM-OWN', $restrictions->activeAll($user)[0]->reason, 'the one without an end is not first');
    }

    public function test_a_restricted_account_cannot_write_through_the_cores_own_writing_points(): void
    {
        $app = $this->boot();
        $moderator = $this->account(5, 'admin.boss', StaffNotes::PERMISSION);
        $player = new \Flute\Core\Database\Entities\Player();
        $player->name = 'PHPUnitRestricted' . bin2hex(random_bytes(3));
        $player->saveOrFail();
        $this->created[] = $player;
        $subject = ['player' => (string) $player->id];
        $this->actAs($moderator);

        $app->get(WriteRestrictions::class)->restrict(
            $moderator,
            StaffNotesController::WRITE_SCOPE,
            null,
            'SEAM-MUTED',
        );
        $refused = (string) $this->send($app, '/staff/notes', $subject + ['text' => 'SEAM-BLOCKED'])->getContent();
        self::assertStringContainsString('SEAM-MUTED', $refused, 'the refusal does not say why');
        self::assertSame([], $app->get(StaffNotes::class)->counts(StaffNotes::PLAYER, [(string) $player->id]));

        foreach ($app->get(WriteRestrictions::class)->activeAll($moderator) as $row) {
            $app->get(WriteRestrictions::class)->lift($row);
        }
        $this->send($app, '/staff/notes', $subject + ['text' => 'SEAM-ALLOWED']);
        self::assertSame(
            [(string) $player->id => 1],
            $app->get(StaffNotes::class)->counts(StaffNotes::PLAYER, [(string) $player->id]),
        );
        db()
            ->delete('staff_notes')
            ->where('subject_key', (string) $player->id)
            ->run();
    }

    public function test_the_list_and_the_feed_open_only_with_the_view_right_and_lifting_needs_the_full_one(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $user = $this->account(0);
        $user->name = 'SEAM-RESTRICTED-USER';
        $user->save();
        $moderator = $this->account(5, self::MODERATE);
        $viewer = $this->account(5, WriteRestrictions::VIEW_PERMISSION);
        $outsider = $this->account(5, StaffNotes::PERMISSION);
        $row = $restrictions->restrict($user, '*', null, 'SEAM-LISTED', $moderator);
        $address = '/staff?view=list&source=' . RestrictionsList::KEY . '&item=' . $row->id;

        $this->actAs($outsider);
        self::assertSame(403, $this->open($app, $address)->getStatusCode());
        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, RestrictionItems::LIFT, [
            'source' => RestrictionsList::KEY,
            'item' => (string) $row->id,
        ]));

        $this->actAs($viewer);
        $page = (string) $this->open($app, $address)->getContent();
        self::assertStringContainsString('SEAM-RESTRICTED-USER', $page);
        self::assertStringContainsString('SEAM-LISTED', $page);
        self::assertNull($this->wire($app, Inbox::ACTIONS_SURFACE, RestrictionItems::LIFT, [
            'source' => RestrictionsList::KEY,
            'item' => (string) $row->id,
        ]), 'the view right alone lifts');

        $list = $app->get(RestrictionsList::class);
        $feed = $app->get(RestrictionsActivity::class);
        $asModerator = new InboxQuery(Actor::fromUser($moderator));
        self::assertSame(
            [(string) $row->id],
            array_column($feed->page(Actor::fromUser($moderator), $asModerator)->items, 'id'),
        );
        self::assertSame([], $feed->page(Actor::fromUser($viewer), new InboxQuery(Actor::fromUser($viewer)))->items);
        self::assertSame($moderator->id, $feed->teamPage(Actor::fromUser($viewer), $asModerator)->items[0]->staffId);
        self::assertSame(1, $list->page(new InboxQuery(Actor::fromUser($viewer), search: 'SEAM-RESTRICTED'))->total);
        self::assertSame(0, $list->page(new InboxQuery(Actor::fromUser($viewer), search: 'nobody-like-this'))->total);

        $this->actAs($moderator);
        self::assertNotNull($this->wire($app, Inbox::ACTIONS_SURFACE, RestrictionItems::LIFT, [
            'source' => RestrictionsList::KEY,
            'item' => (string) $row->id,
            'note' => 'SEAM-WHY',
        ]));
        $lifted = WriteRestriction::findByPK($row->id);
        self::assertSame([$moderator->id, 'SEAM-WHY'], [$lifted->liftedBy, $lifted->liftReason]);
        self::assertNull(
            $list->item((string) $row->id, Actor::fromUser($moderator)),
            'a lifted restriction is still listed',
        );
    }

    public function test_the_card_line_is_for_the_user_and_for_moderators_only(): void
    {
        $app = $this->boot();
        $card = $app->get(UserCard::class);
        $user = $this->account(0);
        $app->get(WriteRestrictions::class)->restrict($user, '*', null, 'reason');
        $labels = static fn(?User $viewer): array => array_column($card->lines($user, $viewer), 'label');

        self::assertContains(__('moderation.line.label'), $labels($user));
        self::assertContains(
            __('moderation.line.label'),
            $labels($this->account(1, WriteRestrictions::VIEW_PERMISSION)),
        );
        self::assertNotContains(__('moderation.line.label'), $labels($this->account(1)));
        self::assertNotContains(__('moderation.line.label'), $labels(null));
    }

    public function test_a_card_reads_the_restrictions_once_and_a_list_of_cards_once_for_all(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $card = $app->get(UserCard::class);
        $moderator = $this->account(5, WriteRestrictions::PERMISSION, WriteRestrictions::VIEW_PERMISSION);
        $users = [];
        foreach (range(1, 4) as $ignored) {
            $users[] = $user = $this->account(0);
            $restrictions->restrict($user, 'forum', null, 'reason');
        }
        $reads = fn(callable $run): int => count(preg_grep('/write_restrictions/', $this->queriesOf($run)));
        $draw = static fn(User $user): int => (
            count($card->lines($user, $moderator)) + count($card->actions($user, $moderator))
        );

        self::assertSame(1, $reads(static fn() => $draw($users[0])), 'one card reads the restrictions more than once');
        self::assertSame(
            1,
            $reads(static function () use ($restrictions, $users, $draw): void {
                $restrictions->preload(array_map(static fn(User $user): int => $user->id, $users));
                array_map($draw, $users);
            }),
            'a list of cards reads the restrictions per row',
        );

        foreach ($restrictions->activeAll($users[1]) as $row) {
            $restrictions->lift($row);
        }
        self::assertSame([], $restrictions->activeAll($users[1]), 'a lifted restriction is still remembered');
        $restrictions->restrict($users[1], '*', null, 'again');
        self::assertCount(1, $restrictions->activeAll($users[1]));
    }

    public function test_a_page_of_the_list_costs_the_same_queries_for_three_and_for_twelve_restrictions(): void
    {
        $app = $this->boot();
        $restrictions = $app->get(WriteRestrictions::class);
        $list = $app->get(RestrictionsList::class);
        $moderator = $this->account(5, self::MODERATE);
        $query = new InboxQuery(Actor::fromUser($moderator), perPage: 50);
        $fill = function (int $count) use ($restrictions, $moderator): void {
            for ($i = 0; $i < $count; $i++) {
                $restrictions->restrict($this->account(0), '*', null, 'reason', $moderator);
            }
        };

        $fill(3);
        $few = $this->queriesOf(static fn() => $list->page($query));
        $fill(9);
        $page = null;
        $many = $this->queriesOf(static function () use ($list, $query, &$page): void {
            $page = $list->page($query);
        });

        self::assertGreaterThanOrEqual(12, count($page->items));
        self::assertCount(count($few), $many, implode(PHP_EOL, $many));
    }

    protected function tearDown(): void
    {
        try {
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

        return $app;
    }
}
