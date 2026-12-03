<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class FrameTest extends FluteTestCase
{
    public function test_schema_is_read_from_the_theme_manifest_and_bad_declarations_are_dropped(): void
    {
        $schema = self::schema()->for('fixture');

        self::assertSame(
            ['header.sticky', 'header.layout', 'footer.columns', 'hero.image', 'cta.link', 'accent.token'],
            array_keys($schema),
        );
        self::assertSame('toggle', $schema['header.sticky']['type']);
        self::assertTrue($schema['header.sticky']['default']);
        self::assertSame(['top', 'side'], $schema['header.layout']['options']);
        self::assertSame([1, 2, 3, 4], $schema['footer.columns']['options']);
        self::assertContains('accent', $schema['accent.token']['options']);
    }

    public function test_labels_follow_the_locale_and_fall_back_to_the_key(): void
    {
        $schema = self::schema()->for('fixture');

        self::assertSame('Липкая шапка', FrameSchema::text($schema['header.sticky']['label'], 'x', 'ru'));
        self::assertSame('Sticky header', FrameSchema::text($schema['header.sticky']['label'], 'x', 'de'));
        self::assertSame('Top', FrameSchema::text($schema['header.layout']['labels']['top'] ?? null, 'top', 'en'));
        self::assertSame('side', FrameSchema::text($schema['header.layout']['labels']['side'] ?? null, 'side', 'en'));
    }

    public function test_a_value_outside_the_options_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::editor()->set('header.layout', 'diagonal', 0);
    }

    public function test_an_unknown_key_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::editor()->set('header.missing', true, 0);
    }

    public function test_brand_is_not_a_theme_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::editor()->set('brand', true, 0);
    }

    public function test_set_writes_the_clean_value_into_the_frame_layer(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $editor = self::editor($layers);

        $revision = $editor->set('footer.columns', '4', 0);
        $revision = $editor->set('header.sticky', 'off', $revision);

        self::assertSame(2, $revision);
        self::assertSame(
            ['by_theme' => ['fixture' => ['footer.columns' => 4, 'header.sticky' => false]]],
            $layers->get('frame')['draft'],
        );
        self::assertSame(['frame'], $layers->dirty());
    }

    public function test_defaults_are_served_when_the_layer_is_empty_or_holds_junk(): void
    {
        $schema = self::schema()->for('fixture');

        $values = FrameEditor::resolve($schema, []);
        self::assertTrue($values['header.sticky']);
        self::assertSame('top', $values['header.layout']);
        self::assertSame(3, $values['footer.columns']);

        $junk = FrameEditor::resolve($schema, ['header.layout' => 'diagonal', 'footer.columns' => 2]);
        self::assertSame('top', $junk['header.layout']);
        self::assertSame(2, $junk['footer.columns']);
    }

    public function test_media_accepts_only_local_raster_assets(): void
    {
        $field = self::schema()->for('fixture')['hero.image'];

        self::assertSame('assets/uploads/hero.webp', FrameSchema::clean($field, '/assets/uploads/hero.webp'));
        self::assertSame('', FrameSchema::clean($field, ''));

        foreach (['https://evil.test/x.png', 'assets/../config/app.png', 'assets/x.svg', 'x.png'] as $bad) {
            self::assertRejected($field, $bad);
        }
    }

    public function test_link_accepts_site_paths_and_http_urls_only(): void
    {
        $field = self::schema()->for('fixture')['cta.link'];

        self::assertSame('/servers', FrameSchema::clean($field, '/servers'));
        self::assertSame('https://example.com/a?b=1', FrameSchema::clean($field, 'https://example.com/a?b=1'));

        foreach (['javascript:alert(1)', '//evil.test', 'data:text/html,x', "/a\nb", 'servers'] as $bad) {
            self::assertRejected($field, $bad);
        }
    }

    public function test_color_token_must_be_a_skin_color(): void
    {
        $field = self::schema()->for('fixture')['accent.token'];

        self::assertSame('muted', FrameSchema::clean($field, 'muted'));
        self::assertRejected($field, 'red');
    }

    public function test_brand_lives_under_its_own_key_and_survives_a_reset(): void
    {
        $layers = new SiteLayers(SiteDatabase::make());
        $editor = self::editor($layers);

        $revision = $editor->setBrand('name', "  My\x07 site ", 0);
        $revision = $editor->setBrand('logo_dark', 'assets/uploads/logo.png', $revision);
        $revision = $editor->set('header.sticky', false, $revision);
        $editor->reset(null, $revision);

        self::assertSame(
            ['brand' => ['name' => 'My site', 'logo_dark' => 'assets/uploads/logo.png']],
            $layers->get('frame')['draft'],
        );
    }

    public function test_brand_rejects_unknown_fields_and_bad_logos(): void
    {
        $editor = self::editor();

        foreach ([
            ['color',      'x'],
            ['logo_light', 'https://evil.test/a.png'],
            ['name',       str_repeat('a', 61)],
        ] as [
            $field,
            $value,
        ]) {
            try {
                $editor->setBrand($field, $value, 0);
                self::fail("{$field} accepted");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_brand_falls_back_to_the_site_settings(): void
    {
        $fallback = ['logo' => 'assets/img/logo.svg', 'logoLight' => 'assets/img/logo-light.svg', 'name' => 'Flute'];

        self::assertSame(
            [
                'logo' => ['dark' => 'assets/img/logo.svg', 'light' => 'assets/img/logo-light.svg'],
                'name' => 'Flute',
                'showName' => false,
            ],
            FrameEditor::brandOf([], $fallback),
        );
        self::assertSame(
            ['logo' => ['dark' => 'assets/u/d.png', 'light' => 'assets/u/d.png'], 'name' => 'Mine', 'showName' => true],
            FrameEditor::brandOf(['brand' => [
                'logo_dark' => 'assets/u/d.png',
                'name' => 'Mine',
                'show_name' => true,
            ]], $fallback),
        );
    }

    public function test_theme_zones_need_an_owner_dot_name_key(): void
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/frame/theme.json'), true);

        self::assertSame(['footer.blocks' => ['en' => 'Footer blocks']], FrameSchema::zones($manifest));
    }

    public function test_layout_parts_are_inherited_and_unreadable_ones_are_dropped(): void
    {
        $manifests = [
            'child' => [
                'extends' => 'base',
                'layout' => ['main' => ['selector' => '.wrap', 'about' => ['en' => 'Content', 'ru' => 'Контент']]],
            ],
            'base' => [
                'layout' => [
                    'main' => ['selector' => '#main', 'about' => 'parent'],
                    'panel' => ['selector' => "html[data-x='1']", 'about' => 'inset panel'],
                    'Bad Name' => ['selector' => 'body'],
                    'evil' => ['selector' => 'body{x:1}'],
                    'empty' => ['selector' => ''],
                    'list' => 'body',
                ],
            ],
        ];
        $themes = self::createStub(ThemeManager::class);
        $themes
            ->method('getThemeData')
            ->willReturnCallback(static fn(string $name): ?array => $manifests[$name] ?? null);
        $themes->method('getCurrentTheme')->willReturn('child');

        self::assertSame(
            [
                'main' => ['selector' => '.wrap', 'about' => 'Content'],
                'panel' => ['selector' => "html[data-x='1']", 'about' => 'inset panel'],
            ],
            ( new FrameSchema($themes) )->layout(),
        );
    }

    private static function assertRejected(array $field, mixed $value): void
    {
        try {
            FrameSchema::clean($field, $value);
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);

            return;
        }

        self::fail('accepted ' . var_export($value, true));
    }

    private static function schema(): FrameSchema
    {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/frame/theme.json'), true);
        $themes = self::createStub(ThemeManager::class);
        $themes->method('getThemeData')->willReturn($manifest);
        $themes->method('getCurrentTheme')->willReturn('fixture');

        return new FrameSchema($themes);
    }

    private static function editor(?SiteLayers $layers = null): FrameEditor
    {
        $layers ??= new SiteLayers(SiteDatabase::make());

        return new FrameEditor($layers, new SiteView($layers), self::schema());
    }
}
