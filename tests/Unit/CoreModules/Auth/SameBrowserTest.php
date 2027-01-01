<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SameBrowserTest extends TestCase
{
    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36';

    /** @return iterable<string, array{string, string, bool}> */
    public static function agents(): iterable
    {
        $iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS %s like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/%s Mobile/15E148 Safari/604.1';
        $firefox = 'Mozilla/5.0 (X11; Linux x86_64; rv:%1$s) Gecko/20100101 Firefox/%1$s';
        $android = 'Mozilla/5.0 (Linux; Android 14; %s) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Mobile Safari/537.36';

        yield 'updated Chrome' => [self::CHROME, str_replace('154.', '156.', self::CHROME), true];
        yield 'updated Firefox' => [sprintf($firefox, '145.0'), sprintf($firefox, '146.0.1'), true];
        yield 'updated iPhone' => [sprintf($iphone, '18_6', '18.6'), sprintf($iphone, '19_1_2', '19.1'), true];
        yield 'another browser' => [self::CHROME, self::CHROME . ' YaBrowser/26.12.0.0', false];
        yield 'another system' => [
            self::CHROME,
            str_replace('Windows NT 10.0; Win64; x64', 'X11; Linux x86_64', self::CHROME),
            false,
        ];
        yield 'another phone' => [sprintf($android, 'SM-S918B'), sprintf($android, 'SM-S928B'), false];
        yield 'no header' => [self::CHROME, '', false];
    }

    #[DataProvider('agents')]
    public function test_only_versions_are_ignored(string $agent, string $other, bool $same): void
    {
        self::assertSame($same, SessionDeviceService::sameBrowser($agent, $other));
    }
}
