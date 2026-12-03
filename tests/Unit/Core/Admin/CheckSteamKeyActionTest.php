<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\MainSettings\Handlers\CheckSteamKeyAction;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CheckSteamKeyActionTest extends FluteTestCase
{
    #[DataProvider('reasons')]
    public function test_every_answer_of_the_check_has_its_own_text(?string $reason, string $text): void
    {
        self::assertSame($text, CheckSteamKeyAction::outcome($reason));

        foreach (['en', 'ru'] as $locale) {
            $lang = require
                self::projectPath(
                    "app/Core/Modules/Admin/Packages/MainSettings/Resources/lang/{$locale}/admin-main-settings.php",
                );

            self::assertNotSame('', (string) ( $lang['steam_key'][$text] ?? '' ), "{$locale}: steam_key.{$text}");
        }
    }

    /** @return iterable<string, array{0: ?string, 1: string}> */
    public static function reasons(): iterable
    {
        yield 'accepted' => [null, 'ok'];
        yield 'no key' => ['not_configured', 'no_key'];
        yield 'refused key' => ['key_rejected', 'rejected'];
        yield 'other client error' => ['http_4xx', 'rejected'];
        yield 'site budget' => ['rate_limited', 'budget'];
        yield 'visitor limit' => ['ip_limited', 'budget'];
        yield 'limit store down' => ['limiter_unavailable', 'budget'];
        yield 'steam down' => ['http_5xx', 'unavailable'];
        yield 'breaker open' => ['circuit_open', 'unavailable'];
        yield 'no answer' => ['timeout', 'unavailable'];
    }
}
