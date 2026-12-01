<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Tests\Support\FluteTestCase;

final class UserNotificationSettingTest extends FluteTestCase
{
    public function test_channel_settings_fail_closed_for_empty_or_degraded_json(): void
    {
        // Corrupt JSON reads as []; the getter must then treat that as 'all channels on'.
        $setting = new UserNotificationSetting();

        $setting->channel_settings = [];
        self::assertSame([], $setting->getChannelSettings());
        self::assertTrue($setting->isChannelEnabled('email'));

        $setting->channel_settings = null;
        self::assertSame([], $setting->getChannelSettings());
        self::assertTrue($setting->isChannelEnabled('inapp'));
    }

    public function test_channel_settings_normalize_bool_like_values_and_drop_malformed_payload(): void
    {
        $setting = new UserNotificationSetting();

        $setting->setChannelSettings([
            'email' => '0',
            'inapp' => 'yes',
            'webpush' => true,
            'sms' => 'definitely',
            'nested' => ['enabled' => true],
            '' => true,
            42 => true,
        ]);

        self::assertSame(
            [
                'email' => false,
                'inapp' => true,
                'webpush' => true,
            ],
            $setting->getChannelSettings(),
        );
        self::assertFalse($setting->isChannelEnabled('email'));
        self::assertTrue($setting->isChannelEnabled('unknown'));
    }

    public function test_template_settings_reject_invalid_shape_and_fallback_to_global_channel(): void
    {
        $setting = new UserNotificationSetting();
        $setting->setChannelSettings(['email' => false, 'inapp' => true]);

        $setting->setTemplateSettings([
            'auth.login' => [
                'email' => 'true',
                'inapp' => 'false',
                'bad' => ['nested' => false],
                'sms' => 'not-a-bool',
                '' => true,
            ],
            'broken.scalar' => 'nope',
            '' => ['email' => true],
            17 => ['email' => true],
        ]);

        self::assertSame(
            [
                'auth.login' => [
                    'email' => true,
                    'inapp' => false,
                ],
            ],
            $setting->getTemplateSettings(),
        );
        self::assertTrue($setting->isTemplateChannelEnabled('auth.login', 'email'));
        self::assertFalse($setting->isTemplateChannelEnabled('auth.login', 'inapp'));
        self::assertFalse($setting->isTemplateChannelEnabled('billing.receipt', 'email'));
        self::assertTrue($setting->isTemplateChannelEnabled('billing.receipt', 'inapp'));
    }

    public function test_template_settings_fail_closed_for_empty_or_degraded_json(): void
    {
        // Corrupt template_settings reads as []: lookups fall back to the global channel setting.
        $setting = new UserNotificationSetting();
        $setting->setChannelSettings(['email' => false]);

        $setting->template_settings = [];
        self::assertSame([], $setting->getTemplateSettings());
        self::assertFalse($setting->isTemplateChannelEnabled('auth.login', 'email'));

        $setting->template_settings = null;
        self::assertSame([], $setting->getTemplateSettings());
    }
}
