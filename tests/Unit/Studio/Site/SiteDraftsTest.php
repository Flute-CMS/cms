<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Site\SiteDrafts;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;

final class SiteDraftsTest extends FluteTestCase
{
    public function test_a_zone_equal_to_live_after_normalising_has_no_draft(): void
    {
        $pages = new SectionPageService(
            new DocumentNormalizer(new SectionRegistry()),
            new SlugMap(),
            new ReservedSlugRegistry($this->createMock(RouterInterface::class)),
        );
        $drafts = new SiteDrafts(new SiteLayers(SiteDatabase::make()), $pages);
        $zone = ( new ReflectionClass(SectionZone::class) )->newInstanceWithoutConstructor();
        $zone->published = ['version' => 1, 'sections' => []];
        $zone->draft = ['sections' => [], 'version' => 1];

        self::assertFalse($drafts->zoneDirty($zone));

        $zone->draft = ['version' => 1, 'sections' => [['id' => 'a1', 'type' => 'unknown-kind', 'settings' => []]]];
        self::assertTrue($drafts->zoneDirty($zone));
    }
}
