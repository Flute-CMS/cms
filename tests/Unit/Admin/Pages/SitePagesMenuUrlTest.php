<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Admin\Pages;

use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Core\Database\Entities\SectionPage;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class SitePagesMenuUrlTest extends TestCase
{
    public function test_a_page_without_an_address_never_matches_the_home_link(): void
    {
        self::assertNull(SitePages::menuUrl(''));
        self::assertNull(SitePages::menuUrl(' / '));
        self::assertSame('/rules', SitePages::menuUrl('rules'));
    }

    public function test_a_never_published_page_is_found_in_the_menu_by_its_draft_address(): void
    {
        $page = ( new ReflectionClass(SectionPage::class) )->newInstanceWithoutConstructor();
        $page->slug = null;
        $page->draft = ['meta' => ['slug' => 'rules']];

        self::assertSame('/rules', SitePages::menuUrl(SitePages::address($page)));

        $page->slug = 'live';
        self::assertSame('live', SitePages::address($page));

        $page->slug = null;
        $page->draft = [];
        self::assertNull(SitePages::menuUrl(SitePages::address($page)));
    }
}
