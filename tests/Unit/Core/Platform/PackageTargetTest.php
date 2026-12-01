<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Update\PackageTarget;
use Flute\Core\Update\Package\PackageRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PackageTargetTest extends TestCase
{
    /** @return iterable<string, array{mixed, string, string, bool, PackageTarget}> */
    public static function packages(): iterable
    {
        $built = self::built('old.example');

        yield 'built for this site' => [$built, 'old.example', 'old.example', true, PackageTarget::Fresh];
        yield 'another installation' => [
            ['installation' => 'inst-2'] + $built,
            'old.example',
            'old.example',
            false,
            PackageTarget::Stale,
        ];
        yield 'another PHP minor, asked from the site' => [
            ['php' => '8.2'] + $built,
            'old.example',
            'old.example',
            true,
            PackageTarget::Stale,
        ];
        yield 'another PHP minor, asked from cron' => [
            ['php' => '8.2'] + $built,
            'old.example',
            'old.example',
            false,
            PackageTarget::Fresh,
        ];
        yield 'thread safety differs' => [
            ['ts' => 'ts'] + $built,
            'old.example',
            'old.example',
            true,
            PackageTarget::Stale,
        ];
        yield 'legacy marker, asked from the site' => [1, 'old.example', 'old.example', true, PackageTarget::Stale];
        yield 'legacy marker, asked from cron' => [1, 'old.example', 'old.example', false, PackageTarget::Fresh];
        yield 'domain moved, app.url still old' => [
            $built,
            'new.example',
            'old.example',
            false,
            PackageTarget::Waiting,
        ];
        yield 'domain moved, app.url still old, from the site' => [
            ['php' => '8.2'] + $built,
            'new.example',
            'old.example',
            true,
            PackageTarget::Waiting,
        ];
        yield 'legacy marker while app.url is still old' => [
            1,
            'new.example',
            'old.example',
            true,
            PackageTarget::Fresh,
        ];
        yield 'domain moved and app.url followed' => [
            $built,
            'new.example',
            'new.example',
            false,
            PackageTarget::Stale,
        ];
        yield 'app.url on a subdomain of the new domain' => [
            $built,
            'new.example',
            'shop.new.example',
            false,
            PackageTarget::Stale,
        ];
        yield 'app.url on a subdomain of the built domain' => [
            $built,
            'old.example',
            'shop.old.example',
            false,
            PackageTarget::Fresh,
        ];
        yield 'platform keeps a port, case and trailing dot' => [
            $built,
            'Old.Example.:8088',
            'old.example',
            false,
            PackageTarget::Fresh,
        ];
        yield 'app.url moved without the cabinet' => [
            $built,
            'old.example',
            'other.example',
            true,
            PackageTarget::Fresh,
        ];
    }

    #[DataProvider('packages')]
    public function test_package_target(
        mixed $marker,
        string $canonical,
        string $host,
        bool $fromSite,
        PackageTarget $state,
    ): void {
        $web = $fromSite ? new PackageRuntime('8.3', 'nts', true, false) : null;

        self::assertSame($state, PackageTarget::of($marker, 'inst-1', $canonical, $host, $web));
    }

    public function test_a_freshly_written_marker_fits_where_it_was_written(): void
    {
        $runtime = new PackageRuntime('8.3', 'nts', true, false);
        $marker = json_decode(
            json_encode(PackageTarget::marker('inst-1', 'www.New.Example:8088', $runtime), JSON_THROW_ON_ERROR),
            true,
        );

        self::assertSame('new.example', $marker['domain']);
        self::assertSame(PackageTarget::Fresh, PackageTarget::of(
            $marker,
            'inst-1',
            'new.example:8088',
            'new.example',
            $runtime,
        ));
    }

    public function test_a_package_with_an_older_licence_check_is_behind(): void
    {
        $runtime = new PackageRuntime('8.3', 'nts', true, false);
        $marker = PackageTarget::marker('inst-1', 'a.example', $runtime, 2);

        self::assertTrue(PackageTarget::behind(PackageTarget::marker('inst-1', 'a.example', $runtime), 1));
        self::assertTrue(PackageTarget::behind(1, 1));
        self::assertTrue(PackageTarget::behind($marker, 3));
        self::assertFalse(PackageTarget::behind($marker, 2));
        self::assertFalse(PackageTarget::behind(1, 0));
    }

    /** @return array{installation: string, domain: string, php: string, ts: string} */
    private static function built(string $domain): array
    {
        return PackageTarget::marker('inst-1', $domain, new PackageRuntime('8.3', 'nts', true, false));
    }

    public function test_a_package_this_php_cannot_run_is_told_apart(): void
    {
        $marker = ['php' => '8.3', 'ts' => 'nts'];
        self::assertNull(PackageTarget::unfit($marker, new PackageRuntime('8.3', 'nts', true, false)));
        self::assertSame('ioncube', PackageTarget::unfit($marker, new PackageRuntime('8.3', 'nts', false, false)));
        self::assertSame('php', PackageTarget::unfit($marker, new PackageRuntime('8.4', 'nts', true, false)));
        self::assertSame('php', PackageTarget::unfit($marker, new PackageRuntime('8.3', 'ts', true, false)));
        self::assertSame('ioncube', PackageTarget::unfit(null, new PackageRuntime('8.3', 'nts', false, false)));
        self::assertNull(PackageTarget::unfit(1, new PackageRuntime('8.4', 'nts', true, false)), 'a legacy marker');
        self::assertSame('damaged', PackageTarget::unfit(
            ['damaged' => true] + $marker,
            new PackageRuntime('8.3', 'nts', true, false),
        ));
    }

    public function test_a_damaged_package_is_downloaded_again_from_cron_too(): void
    {
        $marker = ['damaged' => true] + self::built('new.example');

        self::assertSame(PackageTarget::Stale, PackageTarget::of(
            $marker,
            'inst-1',
            'new.example',
            'new.example',
            null,
        ));
    }
}
