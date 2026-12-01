<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Modules\Notifications\Controllers\NotificationSettingsController;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellNotifications;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationSoundChoiceTest extends IntegrationTestCase
{
    public function test_the_choice_follows_the_account_to_another_device(): void
    {
        $this->bootApp();
        $user = $this->user();

        try {
            user()->setCurrentUser($user);
            $saved = $this->put('sound=1&mention_sound=0');
            self::assertSame(200, $saved->getStatusCode());

            user()->clearCurrentUser();
            user()->setCurrentUser(User::findByPK($user->id));

            $settings = json_decode((string) (new NotificationSettingsController())->getSettings()->getContent(), true);
            self::assertTrue($settings['sound']);
            self::assertFalse($settings['mention_sound']);

            $model = ShellNotifications::model([], []);
            self::assertSame(['true', 'false'], [$model['sound_on'], $model['mention_sound_on']]);

            self::assertSame(200, $this->put('mention_sound=1')->getStatusCode());
            self::assertSame(
                ['sound' => 'true', 'mention_sound' => 'true'],
                UserNotificationSetting::soundAttributes($user->id),
            );
        } finally {
            $this->cleanup($user);
        }
    }

    public function test_an_account_that_never_chose_leaves_the_device_choice(): void
    {
        $this->bootApp();
        $user = $this->user();

        try {
            user()->setCurrentUser($user);
            self::assertSame(
                ['sound' => '', 'mention_sound' => ''],
                UserNotificationSetting::soundAttributes($user->id),
            );
            self::assertSame(422, $this->put('mention_sound=loud')->getStatusCode());
            self::assertSame(422, $this->put('')->getStatusCode());
            self::assertNull(UserNotificationSetting::findOne(['user_id' => $user->id]));
        } finally {
            $this->cleanup($user);
        }
    }

    public function test_a_guest_cannot_reach_the_account_choice(): void
    {
        $middleware =
            ( new ReflectionClass(NotificationSettingsController::class) )->getAttributes(Middleware::class)[0]->getArguments()[0];

        self::assertContains('auth', $middleware);
        self::assertContains('csrf', $middleware);
    }

    private function put(string $query): \Symfony\Component\HttpFoundation\Response
    {
        return ( new NotificationSettingsController() )->saveSoundSettings(FluteRequest::create(
            '/api/notifications/settings/sound?' . $query,
            'PUT',
        ));
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Sound';
        $user->email = 'phpunit_snd_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $user;
    }

    private function cleanup(User $user): void
    {
        user()->clearCurrentUser();
        UserNotificationSetting::findOne(['user_id' => $user->id])?->delete();
        $user->delete();
    }
}
