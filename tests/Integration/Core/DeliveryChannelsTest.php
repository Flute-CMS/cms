<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\NotificationTemplates\Support\NotificationPreferences;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DeliveryChannelsTest extends IntegrationTestCase
{
    private Q3bRecordingChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        $this->channel = new Q3bRecordingChannel();
        app(NotificationChannels::class)->register($this->channel);
    }

    public function test_registered_channel_gets_the_parsed_text_and_a_safe_link(): void
    {
        $this->dispatch(['name' => 'Ann', 'url' => '/shop/orders/7']);
        $this->dispatch(['name' => 'Bob', 'url' => 'javascript:alert(1)']);
        $this->dispatch(['name' => 'Cid', 'url' => '//evil.example/x']);
        $this->dispatch(['name' => 'Dan']);

        self::assertSame(
            [
                [501, 'Hi Ann', 'Body for Ann', '/shop/orders/7'],
                [501, 'Hi Bob', 'Body for Bob', null],
                [501, 'Hi Cid', 'Body for Cid', null],
                [501, 'Hi Dan', 'Body for Dan', null],
            ],
            $this->channel->sent,
        );
    }

    public function test_user_the_channel_cannot_reach_is_skipped(): void
    {
        $this->channel->reachable = false;
        $this->dispatch(['name' => 'Ann']);

        self::assertSame([], $this->channel->sent);
    }

    public function test_core_channels_cannot_be_taken_over(): void
    {
        foreach (['inapp', 'email', 'telegram', 'Bad Key', ''] as $key) {
            try {
                app(NotificationChannels::class)->register(new Q3bRecordingChannel($key));
                self::fail("{$key} was accepted");
            } catch (InvalidArgumentException) {
                self::assertNull(app(NotificationChannels::class)->get($key));
            }
        }
    }

    public function test_channel_is_offered_to_templates_and_to_user_settings(): void
    {
        $catalog = app(NotificationTemplateService::class)->getChannels();

        self::assertTrue($catalog['q3b_push']['enabled']);
        self::assertSame('q3b.channel', $catalog['q3b_push']['name']);
        self::assertSame('q3b.channel', NotificationPreferences::channels()['q3b_push']);
        self::assertSame(['inapp', 'email', 'telegram', 'push'], array_slice(array_keys($catalog), 0, 4));
    }

    public function test_failing_channel_does_not_break_the_send_of_the_template(): void
    {
        $this->channel->fails = true;

        $template = $this->template();
        $template->key = 'q3b.none';
        $service = new class extends NotificationTemplateService {
            public ?NotificationTemplate $only = null;

            public function getByKey(string $key): ?NotificationTemplate
            {
                return $this->only;
            }

            protected function getUserNotificationSetting(User $user): ?\Flute\Core\Database\Entities\UserNotificationSetting
            {
                return null;
            }
        };
        $service->only = $template;

        self::assertTrue($service->send('q3b.none', $this->user(), ['name' => 'Ann'], ['q3b_push', 'nope']));
        self::assertSame(1, $this->channel->attempts);
    }

    /** @param array<string, string> $data */
    private function dispatch(array $data): void
    {
        ( new NotificationChannelDispatcher() )->sendToChannel('q3b_push', $this->template(), $this->user(), $data);
    }

    private function template(): NotificationTemplate
    {
        $template = new NotificationTemplate();
        $template->key = 'q3b.t';
        $template->title = 'Hi {name}';
        $template->content = 'Body for {name}';
        $template->is_enabled = true;

        return $template;
    }

    private function user(): User
    {
        $user = new User();
        $user->id = 501;
        $user->locale = 'en';

        return $user;
    }
}
