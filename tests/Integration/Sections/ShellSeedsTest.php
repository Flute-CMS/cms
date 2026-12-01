<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneSeeds;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLanguage;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLogo;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\TemplateOverrides;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellSeedsTest extends IntegrationTestCase
{
    public static function zones(): array
    {
        return [['shell.header'], ['shell.sidebar'], ['shell.footer']];
    }

    #[DataProvider('zones')]
    public function test_seed_is_a_valid_zone_of_known_shell_blocks(string $key): void
    {
        $app = $this->bootApp('/');
        $app->get(FrameSchema::class)->registerZones($app->get(ZoneRegistry::class)); // CLI skips it in boot

        self::assertTrue($app->get(ZoneRegistry::class)->has($key));
        $seed = ZoneSeeds::of($key);
        self::assertIsArray($seed);

        $clean = $app->get(DocumentNormalizer::class)->normalizeZone($seed);
        self::assertNotSame([], $clean['sections']);

        foreach ($clean['sections'] as $node) {
            $class = $app->get(SectionRegistry::class)->get($node['type']);
            self::assertNotNull($class, $node['id']);
            self::assertSame('shell', $class::meta()->category, $node['id']);
        }
    }

    public function test_header_regions_render_for_a_guest(): void
    {
        $app = $this->bootApp('/');
        $app->get(FrameSchema::class)->registerZones($app->get(ZoneRegistry::class));
        $regions = section_zone_regions('shell.header');

        self::assertStringContainsString('data-fs-zone="shell.header"', $regions['start']);
        self::assertNotSame('', $regions['end']);
        self::assertStringNotContainsString('rel="stylesheet"', implode('', $regions));
    }

    public function test_language_wrapper_stays_unboosted_when_forked(): void
    {
        $app = $this->bootApp('/');
        $registry = new SectionRegistry();
        $registry->register(ShellLanguage::class);
        $app->bind(BlockOverrides::class, new TemplateOverrides($registry));
        $doc = [
            'version' => 3,
            'sections' => [['id' => 'l1', 'type' => 'shell.language', 'variant' => 'default', 'settings' => []]],
        ];

        $html = ( new SectionRenderer($registry) )->render($doc, new SectionContext());

        self::assertStringContainsString('data-dropdown="navbar-langs"', $html, 'the fork rendered');
        self::assertStringNotContainsString('<li hx-boost', $html, 'the Blade view did not render');
        self::assertMatchesRegularExpression(
            '/<div class="fs-shell\b[^>]*data-fs-block="shell.language"[^>]*hx-boost="false"/',
            $html,
        );
    }

    public function test_variant_fork_css_targets_the_shell_wrapper(): void
    {
        $app = $this->bootApp('/');
        $registry = new SectionRegistry();
        $registry->register(ShellLogo::class);
        $layer = ['shell.logo@footer' => [
            'template' => ShellLogo::template(),
            'css' => '.footer__logo { opacity: .5; }',
        ]];
        $app->bind(BlockOverrides::class, new BlockOverrideRenderer(static fn(): array => $layer));
        $doc = [
            'version' => 3,
            'sections' => [['id' => 'f1', 'type' => 'shell.logo', 'variant' => 'footer', 'settings' => []]],
        ];

        $html = ( new SectionRenderer($registry) )->render($doc, new SectionContext());

        self::assertStringContainsString('[data-fs-block="shell.logo"].fs-v-footer', $html);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $wrapper = ( new \DOMXPath($dom) )->query(
            '//div[@data-fs-block="shell.logo"][contains(concat(" ", @class, " "), " fs-v-footer ")]',
        );
        self::assertSame(1, $wrapper?->length, 'the fork CSS selector matches the block wrapper');
    }
}
