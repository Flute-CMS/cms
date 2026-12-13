<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramPoller;
use PHPUnit\Framework\TestCase;

final class TelegramPollerTest extends TestCase
{
    public function test_a_site_behind_a_proxy_polls_whatever_mode_an_upgrade_left_stored(): void
    {
        self::assertTrue(TelegramPoller::polls('polling', ''));
        self::assertTrue(TelegramPoller::polls('webhook', 'socks5h://user:pass@nl.example:1080'));
        self::assertTrue(TelegramPoller::polls('', 'socks5h://nl.example:1080'), 'a reconnect that failed half-way');
        self::assertFalse(TelegramPoller::polls('webhook', ''));
        self::assertFalse(TelegramPoller::polls('', ''));
    }

    public function test_cron_long_polls_until_fifty_seconds_into_the_process_within_its_time_limit(): void
    {
        self::assertSame(1050.0, TelegramPoller::deadline(1000.0, 0, true));
        self::assertSame(1015.0, TelegramPoller::deadline(1000.0, 30, true), 'max_execution_time 30');
        self::assertSame(1000.0, TelegramPoller::deadline(1000.0, 10, true), 'too short to wait at all');
        self::assertSame(1000.0, TelegramPoller::deadline(1000.0, 0, false), 'a web request reads once');
    }

    public function test_one_get_updates_waits_at_most_twenty_five_seconds_and_not_at_all_near_the_end(): void
    {
        self::assertSame(25, TelegramPoller::wait(49.7));
        self::assertSame(12, TelegramPoller::wait(12.9));
        self::assertSame(0, TelegramPoller::wait(1.9));
        self::assertSame(0, TelegramPoller::wait(-3.0));
    }

    public function test_only_the_webhook_conflict_deletes_the_webhook(): void
    {
        $webhook = TelegramApiException::fromResponse(
            409,
            "Conflict: can't use getUpdates method while webhook is active; use deleteWebhook to delete the webhook first",
        );
        $twoReaders = TelegramApiException::fromResponse(
            409,
            'Conflict: terminated by other getUpdates request; make sure that only one bot instance is running',
        );

        self::assertTrue(TelegramPoller::webhookConflict($webhook));
        self::assertFalse(TelegramPoller::webhookConflict($twoReaders));
        self::assertFalse(TelegramPoller::webhookConflict(TelegramApiException::fromResponse(400, 'webhook')));
    }
}
