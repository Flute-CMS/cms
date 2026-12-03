<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationSummaryTest extends IntegrationTestCase
{
    public function test_newest_unread_and_both_counts_come_from_the_users_own_rows(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        $other = self::user();
        $user = self::user();

        try {
            self::assertNull(notification()->getNewestUnreadId());
            self::assertSame([0, 0], [notification()->countUnread(), notification()->countAll()]);

            self::note($user, true);
            $older = self::note($user, false);
            $newest = self::note($user, false);
            self::note($user, true);
            self::note($other, false);

            self::assertSame($newest->id, notification()->getNewestUnreadId());
            self::assertSame([2, 4], [notification()->countUnread(), notification()->countAll()]);

            notification()->setViewed($newest->id);

            self::assertSame($older->id, notification()->getNewestUnreadId());
            self::assertSame([1, 4], [notification()->countUnread(), notification()->countAll()]);
        } finally {
            foreach ([$user, $other] as $owner) {
                foreach (Notification::query()->where('user_id', $owner->id)->fetchAll() as $note) {
                    $note->delete();
                }

                $owner->delete();
            }
        }
    }

    private static function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Notes';
        $user->email = 'phpunit_notes_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $user;
    }

    private static function note(User $user, bool $viewed): Notification
    {
        $note = new Notification();
        $note->title = 'T';
        $note->content = 'C';
        $note->type = 'text';
        $note->viewed = $viewed;
        $note->user = $user;
        notification()->create($note);

        return $note;
    }
}
