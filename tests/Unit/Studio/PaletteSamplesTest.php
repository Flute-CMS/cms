<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;
use Flute\Core\Modules\Sections\Sections\Catalog\CardSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\GridSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ImageSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\Catalog\StackSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TabsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\PaletteSamples;
use Flute\Tests\Support\FluteTestCase;

/** A block with a repeater and no starter content, like most module blocks. */
final class SampleRowsSection extends Section
{
    public static function key(): string
    {
        return 'sample.rows';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'tb.outline.x', 'game', DataPolicy::none());
    }

    public static function fields(): array
    {
        return [Field::repeater('rows')->max(6)->fields([Field::text('title')->required()->max(60)])];
    }

    public static function view(): string
    {
        return 'sections::sections.hero';
    }
}

final class PaletteSamplesTest extends FluteTestCase
{
    public function test_a_field_without_default_shows_its_own_label(): void
    {
        $node = $this->samples()->node(TextSection::key());

        self::assertSame(TextSection::key(), $node['type']);
        self::assertNotSame('', $node['settings']['body'] ?? '');
    }

    public function test_a_block_with_starter_content_previews_what_an_insert_lands(): void
    {
        foreach ([HeadingSection::class, FeatureCardsSection::class] as $class) {
            self::assertNotSame([], $class::starter());
            self::assertSame($class::defaultSettings(), $this->samples()->node($class::key())['settings']);
        }
    }

    public function test_repeaters_without_starter_content_get_sample_rows(): void
    {
        $rows = $this->samples()->node(SampleRowsSection::key())['settings']['rows'] ?? [];

        self::assertCount(PaletteSamples::ROWS, $rows);
        self::assertSame('Sample title', $rows[0]['title']);
    }

    public function test_containers_get_children_they_accept(): void
    {
        $row = $this->samples()->node(RowSection::key());
        $tabs = $this->samples()->node(TabsSection::key());

        self::assertCount(PaletteSamples::ROWS, $row['children']);
        self::assertSame([TabSection::key(), TabSection::key()], array_column($tabs['children'], 'type'));
    }

    public function test_samples_pass_the_settings_validator(): void
    {
        $registry = new SectionRegistry();

        foreach (glob(self::projectPath('app/Core/Modules/Sections/Sections/Catalog/*.php')) ?: [] as $file) {
            $class = 'Flute\\Core\\Modules\\Sections\\Sections\\Catalog\\' . basename($file, '.php');

            if (class_exists($class) && !( new \ReflectionClass($class) )->isAbstract()) {
                $registry->register($class);
            }
        }

        self::assertGreaterThan(20, count($registry->all()));
        $samples = new PaletteSamples($registry, static fn(string $key): string => 'Sample ' . $key);

        foreach ($registry->all() as $key => $class) {
            $node = $samples->node($key);
            ( new SettingsValidator() )->validate($node['settings'], $class::fields());
        }
    }

    public function test_a_grid_shows_three_cards_with_a_title_and_text(): void
    {
        $grid = $this->full()->node(GridSection::key());

        self::assertSame(array_fill(0, 3, CardSection::key()), array_column($grid['children'], 'type'));
        self::assertSame(
            [HeadingSection::key(), TextSection::key()],
            array_column($grid['children'][0]['children'], 'type'),
        );
        self::assertSame('Sample text title_1', $grid['children'][0]['children'][0]['settings']['text']);
        self::assertNotSame(
            $grid['children'][0]['children'][0]['settings']['text'],
            $grid['children'][1]['children'][0]['settings']['text'],
        );
    }

    public function test_a_row_shows_text_beside_an_image(): void
    {
        $row = $this->full()->node(RowSection::key());

        self::assertSame([StackSection::key(), ImageSection::key()], array_column($row['children'], 'type'));
        self::assertStringStartsWith('assets/', $row['children'][1]['settings']['image']);
    }

    public function test_rich_text_uses_sample_prose(): void
    {
        self::assertSame('<p>Sample text text</p>', $this->full()->node(TextSection::key())['settings']['body']);
    }

    public function test_recipe_samples_pass_the_settings_validator(): void
    {
        $samples = $this->full();

        foreach ([GridSection::class, RowSection::class, StackSection::class, CardSection::class] as $class) {
            $this->assertValid($samples->node($class::key()));
        }
    }

    public function test_unknown_type_gives_an_empty_node(): void
    {
        self::assertSame([], $this->samples()->node('nope'));
    }

    private function assertValid(array $node): void
    {
        $class = $this->fullRegistry()->get($node['type']);
        ( new SettingsValidator() )->validate($node['settings'], $class::fields());
        $this->addToAssertionCount(1);

        foreach ($node['children'] ?? [] as $child) {
            $this->assertValid($child);
        }
    }

    private function full(): PaletteSamples
    {
        return new PaletteSamples(
            $this->fullRegistry(),
            static fn(string $key): string => 'Sample ' . $key,
            static fn(string $key): string => 'Sample text ' . $key,
        );
    }

    private function fullRegistry(): SectionRegistry
    {
        $registry = $this->registry();

        foreach ([GridSection::class, CardSection::class, StackSection::class, ImageSection::class] as $class) {
            $registry->register($class);
        }

        return $registry;
    }

    private function samples(): PaletteSamples
    {
        return new PaletteSamples($this->registry(), static fn(string $key): string => 'Sample ' . $key);
    }

    private function registry(): SectionRegistry
    {
        $registry = new SectionRegistry();

        foreach ([
            TextSection::class,
            HeadingSection::class,
            FeatureCardsSection::class,
            RowSection::class,
            TabsSection::class,
            TabSection::class,
            SampleRowsSection::class,
        ] as $class) {
            $registry->register($class);
        }

        return $registry;
    }
}
