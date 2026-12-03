<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Tests\Support\FluteTestCase;

final class SiteViewTest extends FluteTestCase
{
    public function test_only_an_editor_in_studio_mode_sees_the_draft(): void
    {
        $view = new SiteView(new SiteLayers(SiteDatabase::make()));

        self::assertInstanceOf(PublishedSite::class, $view->for(false, ''));
        self::assertInstanceOf(PublishedSite::class, $view->for(false, '1'));
        self::assertInstanceOf(PublishedSite::class, $view->for(false, 'canvas'));
        self::assertInstanceOf(PublishedSite::class, $view->for(true, ''));
        self::assertInstanceOf(DraftSite::class, $view->for(true, '1'));
        self::assertInstanceOf(DraftSite::class, $view->for(true, 'canvas'));
    }

    public function test_draft_site_reads_drafts_and_published_site_reads_published(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $layers->write('theme', ['a' => 1], 0);
        $layers->publish('theme', ['a' => 0], 1);

        $view = new SiteView($layers);

        self::assertSame(['a' => 1], $view->for(true, '1')->layer('theme'));
        self::assertSame(['a' => 0], ( new PublishedSite($layers, cache: false) )->layer('theme'));
    }
}
