<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Sections\Catalog\EmbedSection;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Tests\Support\FluteTestCase;

/**
 * A section whose view file or i18n key is missing renders an exception on a live page, so the catalog must be checked.
 */
final class CatalogContractTest extends FluteTestCase
{
    private const CATALOG = __DIR__ . '/../../../app/Core/Modules/Sections/Sections/Catalog';
    private const VIEWS = __DIR__ . '/../../../app/Core/Modules/Sections/Resources/views/sections';
    private const LANG = __DIR__ . '/../../../app/Core/Modules/Sections/Resources/lang';

    public function test_every_catalog_section_has_a_view_a_label_and_a_sane_child_contract(): void
    {
        $ru = ( require self::LANG . '/ru/sections.php' )['catalog'] ?? [];
        $en = ( require self::LANG . '/en/sections.php' )['catalog'] ?? [];

        $keys = [];

        foreach (self::sections() as $class) {
            $key = $class::key();
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*$/', $key, $class);
            self::assertArrayNotHasKey($key, $keys, "duplicate section key {$key}");
            $keys[$key] = true;

            $view = str_replace('sections::sections.', '', $class::view());
            self::assertFileExists(self::VIEWS . '/' . $view . '.blade.php', $class);

            self::assertContains('default', $class::variants(), "{$key}: variant 'default' is the storage default");

            $labelKey = str_replace(['.', '-'], '_', $key);
            if (str_starts_with($key, 'layout.') || str_starts_with($key, 'ui.')) {
                self::assertArrayHasKey($labelKey, $ru, "{$key}: no ru label");
                self::assertArrayHasKey($labelKey, $en, "{$key}: no en label");
            }

            $max = $class::maxChildren();
            if ($class::accepts() === []) {
                self::assertNull($max, "{$key}: a leaf declares no child cap");
                continue;
            }

            self::assertNotNull($max, "{$key}: a container declares its own cap");
            self::assertLessThanOrEqual(DocumentNormalizer::MAX_CHILDREN, $max, $key);
            self::assertGreaterThan(0, $max, $key);
        }

        self::assertGreaterThan(20, count($keys), 'catalog looks truncated');
    }

    public function test_container_accepts_patterns_resolve_to_real_types(): void
    {
        $known = [];
        foreach (self::sections() as $class) {
            $known[$class::key()] = true;
        }

        foreach (self::sections() as $class) {
            foreach ($class::accepts() as $pattern) {
                if ($pattern === '*' || str_ends_with($pattern, '.*')) {
                    continue;
                }

                self::assertArrayHasKey($pattern, $known, $class::key() . ': accepts an unknown type');
            }
        }

        self::assertTrue(\Flute\Core\Modules\Sections\Sections\Catalog\RowSection::acceptsChild('ui.heading'));
        self::assertTrue(\Flute\Core\Modules\Sections\Sections\Catalog\TabsSection::acceptsChild('layout.tab'));
        self::assertFalse(\Flute\Core\Modules\Sections\Sections\Catalog\TabsSection::acceptsChild('ui.heading'));
        self::assertFalse(\Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection::acceptsChild('ui.text'));
    }

    public function test_embed_builds_the_player_url_and_refuses_everything_else(): void
    {
        self::assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            EmbedSection::playerUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ'),
        );
        self::assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            EmbedSection::playerUrl('https://youtu.be/dQw4w9WgXcQ'),
        );
        self::assertSame(
            'https://vk.com/video_ext.php?oid=-123&id=456',
            EmbedSection::playerUrl('https://vk.com/video?oid=-123&id=456'),
        );
        self::assertSame(
            'https://rutube.ru/play/embed/ab12cd34',
            EmbedSection::playerUrl('https://rutube.ru/video/ab12cd34/'),
        );

        // host is not on the list — no iframe, not a "best effort" one
        self::assertSame('', EmbedSection::playerUrl('https://evil.example/player?v=1'));
        self::assertSame('', EmbedSection::playerUrl('javascript:alert(1)'));
        self::assertSame('', EmbedSection::playerUrl('https://vk.com/video?oid=x&id=y'));
        self::assertSame('', EmbedSection::playerUrl('https://www.youtube.com/watch?v=../../etc/passwd'));
    }

    /** @return list<class-string<Section>> */
    private static function sections(): array
    {
        $out = [];

        foreach ((array) glob(self::CATALOG . '/*.php') as $file) {
            $class = 'Flute\\Core\\Modules\\Sections\\Sections\\Catalog\\' . basename((string) $file, '.php');

            if (!class_exists($class) || ( new \ReflectionClass($class) )->isAbstract()) {
                continue;
            }

            $out[] = $class;
        }

        return $out;
    }
}
