<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Markdown\Mentions;
use Flute\Core\Modules\Notifications\Controllers\NotificationController;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MentionNoticeTest extends IntegrationTestCase
{
    public function test_a_mention_template_is_told_apart_in_the_bell(): void
    {
        $this->bootApp();
        Mentions::notifiedBy('example.mention');
        $user = new User();
        $user->name = 'PHPUnit Mention';
        $user->email = 'phpunit_mn_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        try {
            $mention = $this->sent($user, 'example.mention');
            $other = $this->sent($user, 'example.other');

            // A template without buttons still carries its key: the bell reads the kind from it.
            self::assertSame('example.mention', $mention->extra_data['template_key'] ?? null);
            self::assertSame(
                [true, false],
                array_map(static fn(array $row): bool => $row['mention'], $this->presented([$mention, $other])),
            );
            self::assertFalse(Mentions::isNotice(['example.mention']));
            self::assertFalse(Mentions::isNotice(null));
        } finally {
            foreach (Notification::query()->where('user_id', $user->id)->fetchAll() as $row) {
                $row->delete();
            }
            $user->delete();
        }
    }

    private function sent(User $user, string $key): Notification
    {
        $template = new NotificationTemplate();
        $template->key = $key;
        $template->title = 'Hi';
        $template->content = 'Body';
        $template->icon = 'sl.linear.mention-circle';
        app(NotificationChannelDispatcher::class)->sendToChannel('inapp', $template, $user, []);

        return Notification::query()->where('user_id', $user->id)->orderBy('id', 'DESC')->fetchOne();
    }

    /**
     * @param list<Notification> $rows
     * @return list<array<string, mixed>>
     */
    private function presented(array $rows): array
    {
        $present = new ReflectionMethod(NotificationController::class, 'present');

        return $present->invoke(new NotificationController(), ['all' => $rows])['all'];
    }
}
