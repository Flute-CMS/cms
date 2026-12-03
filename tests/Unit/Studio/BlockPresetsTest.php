<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Recipe\RecipeResolver;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Presets\BlockPreset;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Tests\Support\FluteTestCase;

final class BlockPresetsTest extends FluteTestCase
{
    private const SHIPPED = [
        'hero' => HeroSection::class,
        'feature-cards' => FeatureCardsSection::class,
        'cta-banner' => CtaBannerSection::class,
    ];

    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-block-presets-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0o775, true);
    }

    protected function tearDown(): void
    {
        self::purge($this->root);
    }

    public function test_registry_reads_block_presets_from_theme_and_from_storage(): void
    {
        $this->write($this->root . '/theme/presets/blocks/hero/split.json', [
            'key' => 'hero.split',
            'version' => '1.0.0',
            'type' => 'hero',
            'label' => 'Split',
            'layout' => ['media' => 'side', 'width' => 'wide'],
            'style' => ['titleScale' => 'xl'],
        ]);
        $this->write($this->root . '/user/blocks/hero/mine.json', [
            'key' => 'hero.mine',
            'version' => '1.0.0',
            'label' => 'Mine',
            'style' => ['surface' => 'soft'],
        ]);
        $this->write($this->root . '/user/blocks/servers/mine.json', [
            'key' => 'servers.mine',
            'version' => '1.0.0',
            'style' => ['surface' => 'accent'],
        ]);

        $registry = $this->registry();
        $all = $registry->blocks();

        self::assertSame(
            ['hero.split', 'hero.mine', 'servers.mine'],
            array_keys($all),
            'реестр видит пресеты блоков из темы и из storage одним списком',
        );
        self::assertSame(BlockPreset::SOURCE_THEME, $all['hero.split']->source());
        self::assertTrue($all['hero.mine']->isUserDefined());
        self::assertSame('hero', $all['hero.mine']->type, 'тип берётся из папки, когда его нет в файле');
        self::assertSame(['hero.split', 'hero.mine'], array_keys($registry->blocks('hero')));
        self::assertSame(['servers.mine'], array_keys($registry->blocks('servers')));
        self::assertNull($registry->block('hero.nope'));
        self::assertSame(
            ['layout' => ['width' => 'wide', 'media' => 'side'], 'style' => ['titleScale' => 'xl']],
            $all['hero.split']->values,
            'оси лежат группами layout/style',
        );
    }

    public function test_a_user_preset_shadows_a_theme_preset_with_the_same_key(): void
    {
        $this->write($this->root . '/theme/presets/blocks/hero/split.json', [
            'key' => 'hero.split',
            'version' => '1.0.0',
            'label' => 'Theme',
            'style' => ['surface' => 'none'],
        ]);
        $this->write($this->root . '/user/blocks/hero/split.json', [
            'key' => 'hero.split',
            'version' => '2.0.0',
            'label' => 'Mine',
            'style' => ['surface' => 'accent'],
        ]);

        $preset = $this->registry()->block('hero.split');

        self::assertNotNull($preset);
        self::assertSame('Mine', $preset->label);
        self::assertSame('2.0.0', $preset->version);
    }

    public function test_a_broken_preset_never_becomes_a_preset(): void
    {
        $cases = [
            'ключ с пробелом' => [
                'key' => 'hero split',
                'version' => '1.0.0',
                'type' => 'hero',
                'style' => ['surface' => 'soft'],
            ],
            'версия не semver' => [
                'key' => 'hero.a',
                'version' => 'latest',
                'type' => 'hero',
                'style' => ['surface' => 'soft'],
            ],
            'тип с мусором' => [
                'key' => 'hero.a',
                'version' => '1.0.0',
                'type' => '../etc',
                'style' => ['surface' => 'soft'],
            ],
            'ни одной известной оси' => [
                'key' => 'hero.a',
                'version' => '1.0.0',
                'type' => 'hero',
                'style' => ['glow' => 'on'],
            ],
        ];

        foreach ($cases as $why => $data) {
            try {
                BlockPreset::fromArray($data);
                self::fail("пресет принят, хотя не должен: {$why}");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        $preset = BlockPreset::fromArray([
            'key' => 'hero.a',
            'version' => '1.0.0',
            'type' => 'hero',
            'style' => ['surface' => 'soft', 'glow' => 'on', 'titleScale' => 'huge'],
        ]);

        self::assertSame(['surface' => 'soft'], $preset->flat(), 'неизвестная ось и значение вне списка выброшены');
    }

    public function test_applying_a_preset_stores_a_reference_and_not_a_copy(): void
    {
        $this->write($this->root . '/theme/presets/blocks/hero/split.json', [
            'key' => 'hero.split',
            'version' => '1.3.0',
            'type' => 'hero',
            'layout' => ['media' => 'side', 'width' => 'wide'],
            'style' => ['titleScale' => 'xl', 'surface' => 'soft'],
        ]);

        $registry = $this->registry();
        $doc = $this->doc([$this->hero(['overrides' => ['style' => ['surface' => 'accent']]])]);

        $doc = DraftOps::applyPreset($doc, 's_hero0001', 'hero.split', '1.3.0');
        $clean = $this->normalizer()->normalize($doc);
        $entry = $clean['sections'][0];

        self::assertSame(['key' => 'hero.split', 'version' => '1.3.0'], $entry['preset']);
        self::assertArrayNotHasKey('overrides', $entry, 'пресет пишется ссылкой, копии его осей в документе нет');

        $values = RecipeResolver::values($entry, HeroSection::axes(), $registry->presetValues($entry));

        self::assertSame('side', $values['media'], 'ось пресета доезжает до вида блока');
        self::assertSame('xl', $values['titleScale']);
        self::assertSame('soft', $values['surface'], 'старая накрутка не переживает смену пресета');
        self::assertSame(AxisSchema::defaultOf(AxisSchema::RHYTHM), $values['rhythm']);

        $doc = DraftOps::setAxis($clean, 's_hero0001', AxisSchema::TITLE_SCALE, 'm');
        $entry = $this->normalizer()->normalize($doc)['sections'][0];

        self::assertSame(
            ['style' => ['titleScale' => 'm']],
            $entry['overrides'],
            'правка после пресета — снова дельта',
        );
        self::assertSame(
            'm',
            RecipeResolver::values($entry, HeroSection::axes(), $registry->presetValues($entry))['titleScale'],
            'дельта бьёт пресет',
        );

        $entry['type'] = 'feature-cards';
        self::assertSame([], $registry->presetValues($entry), 'пресет чужого блока не применяется');

        $reset = $this->normalizer()->normalize(DraftOps::resetPreset($clean, 's_hero0001'))['sections'][0];
        self::assertArrayNotHasKey('preset', $reset);
    }

    public function test_a_block_added_from_the_palette_carries_the_preset_stamp(): void
    {
        $doc = DraftOps::addSection($this->doc([]), 'hero', ['title' => 'Т'], 1, null, [
            'key' => 'hero.split',
            'version' => '1.3.0',
        ]);

        self::assertSame(['key' => 'hero.split', 'version' => '1.3.0'], $doc['sections'][0]['preset']);
        self::assertArrayNotHasKey(
            'overrides',
            DraftOps::addSection($this->doc([]), 'hero', [], 1)['sections'][0],
            'блок без пресета остаётся без дельты',
        );
    }

    public function test_saving_a_preset_writes_a_file_the_registry_reads_back(): void
    {
        $registry = $this->registry();

        $preset = $registry->saveBlock('feature-cards', 'Моя витрина', [
            'surface' => 'accent',
            'rhythm' => 'xl',
            'glow' => 'on',
        ]);

        $file = $this->root . '/user/blocks/feature-cards/moia-vitrina.json';

        self::assertSame('feature-cards.moia-vitrina', $preset->key);
        self::assertSame(PresetRegistry::USER_VERSION, $preset->version);
        self::assertFileExists($file);

        $raw = (array) json_decode((string) file_get_contents($file), true);

        self::assertSame(
            ['key', 'version', 'type', 'label', 'layout', 'style'],
            array_keys($raw),
            'файл пресета лежит в документированном формате',
        );
        self::assertSame(['rhythm' => 'xl'], $raw['layout']);
        self::assertSame(['surface' => 'accent'], $raw['style'], 'неизвестная ось в файл не попадает');

        $back = $this->registry()->block('feature-cards.moia-vitrina');

        self::assertNotNull($back, 'сохранённый пресет виден реестру со следующего чтения');
        self::assertTrue($back->isUserDefined());
        self::assertSame('Моя витрина', $back->label);
        self::assertSame(['rhythm' => 'xl', 'surface' => 'accent'], $back->flat());

        $second = $registry->saveBlock('feature-cards', 'Моя витрина', ['surface' => 'soft']);

        self::assertSame('feature-cards.moia-vitrina-2', $second->key, 'второй пресет не затирает первый');

        try {
            $registry->saveBlock('hero', 'Пустой', ['glow' => 'on']);
            self::fail('пресет без единой известной оси сохраняться не должен');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function test_the_theme_ships_four_distinct_looks_for_the_four_priority_blocks(): void
    {
        $registry = new PresetRegistry([self::projectPath('app/Themes/standard')], $this->root . '/user');
        $lang = (array) require self::projectPath('app/Core/Modules/Studio/Resources/lang/ru/studio.php');

        foreach (self::SHIPPED as $type => $class) {
            $presets = $registry->blocks((string) $type);

            self::assertCount(4, $presets, "у блока {$type} должно быть четыре пресета");

            $seen = [];
            foreach ($presets as $preset) {
                $raw = (array) json_decode(
                    (string) file_get_contents(
                        self::projectPath('app/Themes/standard/presets/blocks/' . $type) . '/' . $preset->meta['file'],
                    ),
                    true,
                );

                $declared = count($raw['layout'] ?? []) + count($raw['style'] ?? []);
                self::assertSame(
                    $declared,
                    count($preset->flat()),
                    "в пресете {$preset->key} есть ось, которую словарь не знает",
                );

                foreach (array_keys($preset->flat()) as $axis) {
                    self::assertContains($axis, $class::axes(), "{$preset->key}: блок не понимает ось {$axis}");
                }

                self::assertNotNull(
                    self::translation($lang, $preset->label),
                    "у пресета {$preset->key} нет перевода {$preset->label}",
                );

                $fingerprint = json_encode($preset->flat());
                self::assertNotContains($fingerprint, $seen, "{$preset->key} выглядит ровно как соседний пресет");
                $seen[] = $fingerprint;
            }
        }
    }

    private static function translation(array $lang, string $key): ?string
    {
        $path = explode('.', $key);
        array_shift($path);
        $cursor = $lang;

        foreach ($path as $step) {
            if (!is_array($cursor) || !array_key_exists($step, $cursor)) {
                return null;
            }

            $cursor = $cursor[$step];
        }

        return is_string($cursor) ? $cursor : null;
    }

    private function registry(): PresetRegistry
    {
        return new PresetRegistry([$this->root . '/theme'], $this->root . '/user');
    }

    private function normalizer(): DocumentNormalizer
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $registry->register(FeatureCardsSection::class);

        return new DocumentNormalizer($registry);
    }

    private function doc(array $sections): array
    {
        return [
            'version' => DocumentNormalizer::VERSION,
            'meta' => ['title' => 'Т', 'slug' => 'home', 'seo' => ['description' => '']],
            'sections' => $sections,
        ];
    }

    private function hero(array $extra = []): array
    {
        return $extra
        + [
            'id' => 's_hero0001',
            'type' => 'hero',
            'variant' => 'default',
            'settings' => ['title' => 'Заголовок', 'image' => 'assets/x.png'],
        ];
    }

    private function write(string $file, array $data): void
    {
        $directory = dirname($file);

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        file_put_contents($file, (string) json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private static function purge(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;
            is_dir($path) ? self::purge($path) : @unlink($path);
        }

        @rmdir($directory);
    }
}
