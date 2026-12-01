<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Tests\Support\FluteTestCase;

final class RendererCacheKeyTest extends FluteTestCase
{
    public function test_key_is_formalized_and_deterministic(): void
    {
        $settings = ['title' => 'A'];
        $expected = sprintf(
            'sections.data.hero.1.%s.main.en.%d',
            md5((string) json_encode($settings)),
            SectionRenderer::DATA_CACHE_VERSION,
        );

        $key = SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'main', 'en');
        self::assertSame($expected, $key);
        self::assertSame($key, SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'main', 'en'));
    }

    public function test_site_context_separates_keys(): void
    {
        $settings = ['title' => 'A'];
        $a = SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'main', 'en');
        $b = SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'alt', 'en');

        self::assertNotSame($a, $b);
        self::assertStringContainsString('.main.', $a);
        self::assertStringContainsString('.alt.', $b);
    }

    public function test_settings_change_separates_keys(): void
    {
        $a = SectionRenderer::dataCacheKey(HeroSection::class, ['title' => 'A'], 'main', 'en');
        $b = SectionRenderer::dataCacheKey(HeroSection::class, ['title' => 'B'], 'main', 'en');

        self::assertNotSame($a, $b);
    }

    public function test_locale_separates_keys(): void
    {
        $settings = ['title' => 'A'];

        self::assertNotSame(
            SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'main', 'en'),
            SectionRenderer::dataCacheKey(HeroSection::class, $settings, 'main', 'ru'),
        );
    }
}
