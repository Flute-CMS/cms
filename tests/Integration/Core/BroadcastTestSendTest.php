<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\NotificationTemplates\Handlers\SendBroadcastTestAction;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastAudienceFields;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BroadcastTestSendTest extends IntegrationTestCase
{
    public function test_a_test_send_reaches_only_the_admin_and_keeps_the_draft(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        template()->addNamespace(
            'admin-emails',
            path('app/Core/Modules/Admin/Packages/NotificationTemplates/Resources/views'),
        );
        $other = self::user();
        $me = self::user();
        user()->clearCurrentUser();
        user()->setCurrentUser($me);

        $draft = [
            'target' => 'all',
            'title' => 'Wipe on Friday',
            'content' => 'New season at 18:00',
            'channels' => ['inapp', 'nb-no-such-channel'],
        ];
        BroadcastDraft::clear();
        BroadcastDraft::merge($draft);

        try {
            $result = ( new SendBroadcastTestAction() )(PageContext::permissive([]));

            self::assertSame(1, Notification::query()->where('user_id', $me->id)->count());
            self::assertSame(0, Notification::query()->where('user_id', $other->id)->count());
            self::assertSame($draft, BroadcastDraft::get());

            $events = array_column($result->operations(), 'payload', 'event');
            self::assertSame('success', $events['flute:toast']['type']);
            $html = (string) $events['flute:component.replace']['html'];
            self::assertSame(1, substr_count($html, 'flute-dot--success'));
            self::assertSame(1, substr_count($html, 'flute-dot--warning'));
        } finally {
            BroadcastDraft::clear();
            foreach ([$me, $other] as $owner) {
                foreach (Notification::query()->where('user_id', $owner->id)->fetchAll() as $note) {
                    $note->delete();
                }
                $owner->delete();
            }
        }
    }

    public function test_an_empty_draft_goes_back_to_the_message_step_and_sends_nothing(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        $me = self::user();
        user()->clearCurrentUser();
        user()->setCurrentUser($me);
        BroadcastDraft::clear();

        try {
            $result = ( new SendBroadcastTestAction() )(PageContext::permissive([]));

            self::assertSame(0, Notification::query()->where('user_id', $me->id)->count());
            self::assertNotContains('flute:toast', array_column($result->operations(), 'event'));
        } finally {
            $me->delete();
        }
    }

    public function test_the_journal_names_the_picked_people_in_their_order_and_counts_the_rest(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        $first = self::user();
        $second = self::user();

        try {
            self::assertSame('PHPUnit Broadcast, #999999991, PHPUnit Broadcast, #999999992, #999999993 +1', BroadcastAudienceFields::label([
                'target' => 'users',
                'users' => [$first->id, 999999991, $second->id, 999999992, 999999993, 999999994],
            ]));
        } finally {
            $first->delete();
            $second->delete();
        }
    }

    private static function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Broadcast';
        $user->email = 'phpunit_bc_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $user;
    }
}
