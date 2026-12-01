<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\GallerySection;
use Flute\Core\Modules\Sections\Sections\Catalog\GridSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ImageSection;
use Flute\Core\Modules\Sections\Sections\Catalog\LayoutSection;
use Flute\Core\Modules\Sections\Sections\Catalog\PricingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RichTextSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Http\StudioTools;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellCopyright;
use Flute\Tests\Support\FluteTestCase;

final class CatalogSystemSection extends Section
{
    public static function key(): string
    {
        return 'catalog.system';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'tb.outline.x', 'test', DataPolicy::none(), true);
    }

    public static function fields(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sections::sections.hero';
    }
}

/** Palette rows: frame blocks only when asked for (flagged `shell`), system blocks never. */
final class BlockCatalogPaletteTest extends FluteTestCase
{
    public function test_shell_blocks_join_the_palette_only_when_asked_and_are_flagged(): void
    {
        $page = self::pageSection();
        $catalog = $this->catalog([$page]);
        $plain = array_column($catalog->palette(), null, 'type');
        $editor = array_column($catalog->palette(true), null, 'type');

        self::assertArrayHasKey('catalog.page', $plain);
        self::assertArrayNotHasKey(ShellCopyright::key(), $plain);
        self::assertArrayNotHasKey('catalog.system', $plain);

        self::assertArrayHasKey(ShellCopyright::key(), $editor);
        self::assertTrue($editor[ShellCopyright::key()]['shell']);
        self::assertSame(SectionMeta::SHELL, $editor[ShellCopyright::key()]['category']);
        self::assertArrayHasKey('catalog.page', $editor);
        self::assertArrayNotHasKey('shell', $editor['catalog.page']);
        self::assertArrayNotHasKey('catalog.system', $editor);
    }

    public function test_superseded_building_blocks_leave_the_palette_but_stay_offered(): void
    {
        $superseded = [LayoutSection::class, GridSection::class, TextSection::class, HtmlSection::class];
        $catalog = $this->catalog($superseded);
        $types = array_column($catalog->palette(true), 'type');
        $described = $catalog->types();

        foreach ($superseded as $class) {
            $key = $class::key();
            self::assertNotContains($key, $types, "{$key} is still in the palette");
            self::assertFalse($described[$key]['listed']);

            if ($key !== HtmlSection::KEY) {
                self::assertTrue(
                    BlockCatalog::offered($class),
                    "{$key} must stay offered: pages, starters and AI compose still use it",
                );
            }
        }

        self::assertTrue($described[ShellCopyright::key()]['listed']);
    }

    public function test_basic_blocks_are_listed(): void
    {
        $basics = [
            HeroSection::class,
            HeadingSection::class,
            RichTextSection::class,
            ImageSection::class,
            FeatureCardsSection::class,
            CtaBannerSection::class,
            FaqSection::class,
            SocialsSection::class,
        ];
        $catalog = $this->catalog($basics);
        $types = array_column($catalog->palette(), 'type');

        foreach ($basics as $class) {
            self::assertContains($class::key(), $types);
            self::assertSame('basics', $catalog->group($class::key()));
        }

        self::assertSame(
            [
                'layout.* except layout.row',
                'ui.* except ui.heading, ui.image, ui.button-group, ui.divider, ui.spacer, ui.embed',
            ],
            BlockCatalog::unlisted(),
        );
    }

    public function test_palette_groups_put_core_before_modules_and_own_blocks_last(): void
    {
        $catalog = $this->catalog([
            HeroSection::class,
            GallerySection::class,
            PricingSection::class,
            self::pageSection(),
        ]);

        self::assertSame('media', $catalog->group(GallerySection::key()));
        self::assertSame('content', $catalog->group(PricingSection::key()));
        self::assertSame('modules', $catalog->group(CatalogSystemSection::key()));
        self::assertSame('shell', $catalog->group(ShellCopyright::key()));
        self::assertSame('saved', $catalog->group(HeroSection::key(), fork: true));
        self::assertSame('looks', $catalog->group(HeroSection::key(), 'no-such-look'));
        self::assertLessThan(BlockCatalog::rank('faq'), BlockCatalog::rank('hero'));
    }

    public function test_types_carry_the_child_cap_the_palette_checks(): void
    {
        $types = $this->catalog([RowSection::class, HeroSection::class])->types();

        self::assertSame(4, $types[RowSection::key()]['max']);
        self::assertSame(0, $types[HeroSection::key()]['max']);
        self::assertSame(50, BlockCatalog::limits()['page']);
    }

    public function test_listed_matches_prefixes_and_exact_keys_only(): void
    {
        self::assertTrue(BlockCatalog::listed('layout.row'));
        self::assertTrue(BlockCatalog::listed('ui.heading'));
        self::assertFalse(BlockCatalog::listed('layout.stack'));
        self::assertFalse(BlockCatalog::listed('ui.stat'));
        self::assertFalse(BlockCatalog::listed('ui.text'));
        self::assertTrue(BlockCatalog::listed('hero'));
        self::assertTrue(BlockCatalog::listed('layout'));
        self::assertTrue(BlockCatalog::listed('studio.component'));
        self::assertTrue(BlockCatalog::listed('examples.banner'));
    }

    public function test_palette_has_no_forks_of_unlisted_types(): void
    {
        $overrides = new class implements BlockOverrides {
            public function covers(string $type, string $variant): bool
            {
                return false;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                return null;
            }

            public function styles(string $type): string
            {
                return '';
            }

            public function knows(string $type, string $variant): bool
            {
                return false;
            }

            public function variants(string $type): array
            {
                return ['mine' => 'Mine'];
            }
        };
        $forks = StudioTools::forks([
            'ui.text' => ['label' => 'Text'],
            'examples.banner' => ['label' => 'Banner'],
        ], $overrides);

        self::assertSame(['examples.banner'], array_column($forks, 'type'));
        self::assertSame('mine', $forks[0]['variant']);
    }

    public function test_shell_blocks_stay_out_of_offered(): void
    {
        self::assertFalse(BlockCatalog::offered(ShellCopyright::class));
        self::assertFalse(BlockCatalog::offered(CatalogSystemSection::class));
        self::assertTrue(BlockCatalog::offered(HeroSection::class));
    }

    /** @return class-string<Section> an ordinary, listed page block */
    private static function pageSection(): string
    {
        $section = new class extends Section {
            public static function key(): string
            {
                return 'catalog.page';
            }

            public static function meta(): SectionMeta
            {
                return new SectionMeta('x', 'tb.outline.x', 'content', DataPolicy::none());
            }

            public static function fields(): array
            {
                return [];
            }

            public static function view(): string
            {
                return 'sections::sections.hero';
            }
        };

        return $section::class;
    }

    /** @param list<class-string<Section>> $extra */
    private function catalog(array $extra = []): BlockCatalog
    {
        // The unit bootstrap does not load app/Helpers; palette() translates labels.
        require_once self::projectPath('tests/Support/translator_stub.php');

        $registry = new SectionRegistry();

        foreach ([...$extra, ShellCopyright::class, CatalogSystemSection::class] as $class) {
            $registry->register($class);
        }

        $dir = sys_get_temp_dir() . '/flute-catalog-' . bin2hex(random_bytes(4));

        return new BlockCatalog($registry, new PresetRegistry([$dir], $dir));
    }
}
