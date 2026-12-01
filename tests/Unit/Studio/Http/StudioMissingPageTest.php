<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Http;

use Flute\Core\Modules\Studio\Http\StudioMissingPage;
use PHPUnit\Framework\TestCase;

final class StudioMissingPageTest extends TestCase
{
    public function testAFreeAddressOfThePagesFallbackOpensTheEditor(): void
    {
        self::assertSame('summer-sale', StudioMissingPage::free(
            '/summer-sale',
            StudioMissingPage::ROUTE,
            self::nothingTaken(),
        ));
    }

    public function testAnAddressSomethingHoldsStaysA404(): void
    {
        $taken = static fn(string $slug): bool => $slug === 'rules';

        self::assertNull(StudioMissingPage::free('/rules', StudioMissingPage::ROUTE, $taken));
    }

    public function testAModulesMissingRecordStaysA404(): void
    {
        self::assertNull(StudioMissingPage::free('/example/t/999-x', 'example.topic', self::nothingTaken()));
        self::assertNull(StudioMissingPage::free('/profile/nobody', 'profile.show', self::nothingTaken()));
    }

    public function testNoRouteAtAllStaysA404(): void
    {
        self::assertNull(StudioMissingPage::free('/a/b', null, self::nothingTaken()));
    }

    public function testAnAddressThePageRulesRefuseStaysA404(): void
    {
        foreach (['/About', '/about/', '/-x', '/' . str_repeat('a', 65), '/привет', '/'] as $path) {
            self::assertNull(StudioMissingPage::free($path, StudioMissingPage::ROUTE, self::nothingTaken()), $path);
        }
    }

    public function testSkippedPrefixesStayA404(): void
    {
        self::assertNull(StudioMissingPage::free('/_studio', StudioMissingPage::ROUTE, self::nothingTaken()));
        self::assertNull(StudioMissingPage::free('/admin', StudioMissingPage::ROUTE, self::nothingTaken()));
    }

    private static function nothingTaken(): \Closure
    {
        return static fn(string $slug): bool => false;
    }
}
