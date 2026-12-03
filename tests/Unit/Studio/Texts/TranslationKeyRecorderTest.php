<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Texts;

use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\PublishedSite;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Texts\TranslationKeyRecorder;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class TranslationKeyRecorderTest extends FluteTestCase
{
    public function test_records_nothing_outside_studio_mode(): void
    {
        $recorder = self::recorder(false);
        $recorder->record('def.search', 'Search');

        self::assertSame(['texts' => [], 'patterns' => []], $recorder->payload());
    }

    public function test_maps_text_to_every_key_that_rendered_it(): void
    {
        $recorder = self::recorder(true);
        $recorder->record('def.search', 'Search');
        $recorder->record('search.title', ' Search ');
        $recorder->record('def.search', 'Search');
        $recorder->record('studio.texts.mode', 'Edit texts');

        self::assertSame(['Search' => ['def.search', 'search.title']], $recorder->payload()['texts']);
    }

    public function test_parameterized_text_becomes_a_pattern(): void
    {
        $recorder = self::recorder(true);
        $recorder->record('profile.hello', 'Hello, Ann', 'Hello, :name');

        $payload = $recorder->payload();

        self::assertSame([], $payload['texts']);
        self::assertSame(['profile.hello'], $payload['patterns'][0]['keys']);
        self::assertSame(1, preg_match('/' . $payload['patterns'][0]['re'] . '/u', 'Hello, Bob'));
    }

    /** A request already resolved to the draft (editor in Studio) or the live site. */
    private static function recorder(bool $studio): TranslationKeyRecorder
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $view = new SiteView($layers);
        $site = $studio ? new DraftSite($layers) : new PublishedSite($layers, cache: false);
        ( new \ReflectionProperty(SiteView::class, 'current') )->setValue($view, $site);

        return new TranslationKeyRecorder($view);
    }
}
