<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\LegacyWidgetSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RichTextSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Tests\Support\FluteTestCase;

final class AxisSchemaTest extends FluteTestCase
{
    private const CATALOG = [
        HeroSection::class,
        RichTextSection::class,
        FeatureCardsSection::class,
        CtaBannerSection::class,
        FaqSection::class,
        SocialsSection::class,
        LegacyWidgetSection::class,
    ];

    public function test_dictionary_is_exactly_the_nine_axes_of_the_spec(): void
    {
        self::assertSame(
            ['width', 'rhythm', 'media', 'align', 'surface', 'radius', 'titleScale', 'divider', 'effect'],
            AxisSchema::keys(),
        );

        self::assertSame(['narrow', 'normal', 'wide', 'full'], AxisSchema::options(AxisSchema::WIDTH));
        self::assertSame(['s', 'm', 'l', 'xl'], AxisSchema::options(AxisSchema::RHYTHM));
        self::assertSame(['none', 'top', 'side', 'background'], AxisSchema::options(AxisSchema::MEDIA));
        self::assertSame(['start', 'center'], AxisSchema::options(AxisSchema::ALIGN));
        self::assertSame(['none', 'soft', 'accent'], AxisSchema::options(AxisSchema::SURFACE));
        self::assertSame(['s', 'm', 'l'], AxisSchema::options(AxisSchema::RADIUS));
        self::assertSame(['m', 'l', 'xl'], AxisSchema::options(AxisSchema::TITLE_SCALE));
        self::assertSame(['none', 'line', 'slope'], AxisSchema::options(AxisSchema::DIVIDER));
        self::assertSame(['none', 'reveal'], AxisSchema::options(AxisSchema::EFFECT));
    }

    public function test_every_axis_has_a_default_from_its_own_list_and_one_attribute(): void
    {
        $attributes = [];

        foreach (AxisSchema::keys() as $axis) {
            self::assertContains(AxisSchema::defaultOf($axis), AxisSchema::options($axis), $axis);

            $attribute = AxisSchema::attribute($axis);
            self::assertMatchesRegularExpression('/^data-[a-z]+$/', $attribute, $axis);
            $attributes[] = $attribute;
        }

        self::assertSame($attributes, array_unique($attributes));
        self::assertSame('data-title', AxisSchema::attribute(AxisSchema::TITLE_SCALE));
    }

    public function test_validate_drops_foreign_keys_and_values_outside_the_list(): void
    {
        $clean = AxisSchema::validate([
            'width' => 'wide',
            'rhythm' => 'xxl',
            'align' => 'justify',
            'effect' => 'reveal',
            'colour' => 'red',
            'onclick' => 'alert(1)',
            'titleScale' => ['xl'],
        ]);

        self::assertSame(['width' => 'wide', 'effect' => 'reveal'], $clean);
    }

    public function test_validate_keeps_only_axes_the_block_declares(): void
    {
        $style = ['width' => 'wide', 'media' => 'side', 'titleScale' => 'xl'];

        self::assertSame(
            ['width' => 'wide', 'titleScale' => 'xl'],
            AxisSchema::validate($style, AxisSchema::without(AxisSchema::MEDIA)),
        );

        self::assertSame(
            ['width' => 'wide'],
            AxisSchema::validate($style, AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM)),
        );
    }

    public function test_catalog_blocks_declare_only_axes_they_understand(): void
    {
        foreach (self::CATALOG as $sectionClass) {
            $axes = $sectionClass::axes();

            self::assertNotSame([], $axes, $sectionClass);
            self::assertSame(AxisSchema::order($axes), $axes, $sectionClass);

            foreach ($axes as $axis) {
                self::assertTrue(AxisSchema::has($axis), $sectionClass . ': ' . $axis);
            }
        }

        self::assertSame(AxisSchema::keys(), HeroSection::axes());
        self::assertNotContains(AxisSchema::MEDIA, RichTextSection::axes());
        self::assertNotContains(AxisSchema::TITLE_SCALE, RichTextSection::axes());
        self::assertNotContains(AxisSchema::MEDIA, FeatureCardsSection::axes());
        self::assertSame(['width', 'rhythm', 'surface', 'divider'], LegacyWidgetSection::axes());
    }

    public function test_resolve_fills_defaults_only_for_declared_axes(): void
    {
        $resolved = AxisSchema::resolve(['rhythm' => 'xl'], RichTextSection::axes());

        self::assertSame(
            [
                'width' => 'normal',
                'rhythm' => 'xl',
                'align' => 'start',
                'surface' => 'none',
                'divider' => 'none',
                'effect' => 'none',
            ],
            $resolved,
        );
        self::assertArrayNotHasKey(AxisSchema::MEDIA, $resolved);
    }

    public function test_renderer_puts_the_axes_on_the_section_root(): void
    {
        $attributes = SectionRenderer::rootAttributes(AxisFakeSection::class, [
            'id' => 's_1',
            'type' => 'axis-fake',
            'settings' => ['image' => 'assets/a.png'],
            'overrides' => [
                'layout' => ['width' => 'wide', 'rhythm' => 'xl', 'media' => 'side'],
                'style' => ['titleScale' => 'xl'],
            ],
        ]);

        self::assertSame(
            ' data-width="wide" data-rhythm="xl" data-media="side" data-align="start"'
            . ' data-surface="none" data-radius="m" data-title="xl" data-divider="none" data-effect="none"',
            $attributes,
        );
    }

    public function test_renderer_ignores_unknown_axes_and_values(): void
    {
        $attributes = SectionRenderer::rootAttributes(AxisFakeSection::class, [
            'overrides' => ['width' => '"><script>', 'evil' => 'x'],
        ]);

        self::assertStringContainsString('data-width="normal"', $attributes);
        self::assertStringNotContainsString('script', $attributes);
        self::assertStringNotContainsString('evil', $attributes);
    }

    public function test_media_needs_an_image_and_background_centers_unless_told(): void
    {
        $withoutImage = AxisSchema::resolve(['media' => 'background'], AxisSchema::keys(), []);
        self::assertSame('none', $withoutImage[AxisSchema::MEDIA]);
        self::assertSame('start', $withoutImage[AxisSchema::ALIGN]);

        $withImage = AxisSchema::resolve(['media' => 'background'], AxisSchema::keys(), ['image' => 'assets/a.png']);
        self::assertSame('background', $withImage[AxisSchema::MEDIA]);
        self::assertSame('center', $withImage[AxisSchema::ALIGN]);

        $placed = AxisSchema::resolve(['media' => 'background', 'align' => 'start'], AxisSchema::keys(), [
            'image' => 'assets/a.png',
        ]);
        self::assertSame('start', $placed[AxisSchema::ALIGN]);
    }

    public function test_panel_hides_variants_that_make_no_sense_here(): void
    {
        $noImage = AxisSchema::panel(AxisSchema::keys());
        self::assertArrayNotHasKey(AxisSchema::MEDIA, $noImage, 'нет картинки — media не предлагается');
        self::assertSame(AxisSchema::options(AxisSchema::ALIGN), $noImage[AxisSchema::ALIGN]);

        $withImage = AxisSchema::panel(AxisSchema::keys(), ['image' => 'assets/a.png']);
        self::assertSame(['none', 'top', 'side', 'background'], $withImage[AxisSchema::MEDIA]);

        $background = AxisSchema::panel(AxisSchema::keys(), ['image' => 'assets/a.png'], ['media' => 'background']);
        self::assertArrayNotHasKey(AxisSchema::ALIGN, $background, 'media: background — center принудительно');
    }

    public function test_panel_drops_axes_owned_by_a_decor_pack_or_a_composite_slot(): void
    {
        $shaped = AxisSchema::panel(AxisSchema::keys(), [], [], [AxisSchema::CONTEXT_SHAPE => 'stepped']);
        self::assertArrayNotHasKey(AxisSchema::RADIUS, $shaped);

        $slotted = AxisSchema::panel(
            AxisSchema::keys(),
            ['image' => 'assets/a.png'],
            [],
            [AxisSchema::CONTEXT_SLOT => true],
        );
        self::assertArrayNotHasKey(AxisSchema::WIDTH, $slotted);
        self::assertArrayNotHasKey(AxisSchema::RHYTHM, $slotted);
        self::assertArrayNotHasKey(AxisSchema::DIVIDER, $slotted);
        self::assertSame(['none', 'top'], $slotted[AxisSchema::MEDIA]);

        $resolved = AxisSchema::resolve(
            ['media' => 'background'],
            AxisSchema::keys(),
            ['image' => 'assets/a.png'],
            [AxisSchema::CONTEXT_SLOT => true],
        );
        self::assertSame('top', $resolved[AxisSchema::MEDIA]);
    }
}

final class AxisFakeSection extends Section
{
    public static function key(): string
    {
        return 'axis-fake';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'axis.fake',
            icon: 'sl.linear.box',
            category: 'content',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function fields(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sections::sections.rich-text';
    }
}
