<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Contracts\DeliveryChannel;
use Flute\Core\Modules\Notifications\Contracts\JoinsTemplatesByDefault;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A module's channel goes with the templates it names out of the box; an edited template keeps the admin's choice. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationChannelDefaultsTest extends IntegrationTestCase
{
    public function test_a_channel_joins_its_templates_until_the_admin_edits_one(): void
    {
        $app = $this->bootApp('/');
        // Installed modules register channels of their own; the test reads only the one it adds.
        $channels = new NotificationChannels();
        $app->bind(NotificationChannels::class, $channels);
        $channels->register(new class implements DeliveryChannel, JoinsTemplatesByDefault {
            public function key(): string
            {
                return 'zzbeep';
            }

            public function label(): string
            {
                return 'Beep';
            }

            public function available(User $user): bool
            {
                return true;
            }

            public function send(User $user, string $title, string $body, ?string $url): void
            {
            }

            public function joinsByDefault(string $templateKey): bool
            {
                return str_ends_with($templateKey, '.mention');
            }
        });
        $template = static function (string $key, ?array $channels, bool $customized = false): NotificationTemplate {
            $t = new NotificationTemplate();
            $t->key = $key;
            $t->setChannels($channels);
            $t->is_customized = $customized;

            return $t;
        };

        self::assertSame(['inapp', 'email', 'zzbeep'], $template('x.mention', ['inapp', 'email'])->getChannels());
        self::assertSame(
            ['inapp', 'zzbeep'],
            $template('x.mention', null)->getChannels(),
            'a template without channels keeps the bell',
        );
        self::assertTrue($template('x.mention', null)->hasChannel('inapp'));
        self::assertSame(['inapp'], $template('x.news', ['inapp'])->getChannels());
        self::assertSame(['inapp'], $template('x.mention', ['inapp'], true)->getChannels(), 'the admin\'s edit stands');
    }
}
