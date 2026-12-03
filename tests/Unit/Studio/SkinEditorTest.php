<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorPack;
use Flute\Core\Modules\Studio\Decor\DecorRegistry;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class SkinEditorTest extends FluteTestCase
{
    public function test_any_colour_token_is_written_per_scheme_and_reported_changed(): void
    {
        $editor = self::editor();

        $revision = $editor->patch('border', '#112233', 'light', 0);
        $revision = $editor->patch('border', '#445566', 'dark', $revision);
        $state = $editor->payload();

        self::assertSame('#112233', $state['vars']['light']['--border']);
        self::assertSame('#445566', $state['vars']['dark']['--border']);
        self::assertSame(['light', 'dark'], $state['changed']['border']);
        self::assertSame(['light' => '#112233', 'dark' => '#445566'], $state['values']['border']);

        $editor->reset('border', 'dark', $revision);

        self::assertSame(['light'], $editor->payload()['changed']['border']);
    }

    public function test_reset_of_one_token_leaves_the_others_and_aliases_name_their_control(): void
    {
        $editor = self::editor();

        $revision = $editor->patch('elevation', 'strong', null, 0);
        $revision = $editor->patch('radius', 'l', null, $revision);
        $revision = $editor->patch('success', '#00aa00', null, $revision);

        self::assertEqualsCanonicalizing(['elevation', 'radius', 'success'], array_keys($editor->payload()['changed']));

        $editor->reset('success', null, $revision);
        $state = $editor->payload();

        self::assertEqualsCanonicalizing(['elevation', 'radius'], array_keys($state['changed']));
        self::assertSame('strong', $state['vars']['light']['--elevation']);
        self::assertNotSame('#00aa00', $state['vars']['light']['--success']);
    }

    public function test_a_ready_theme_replaces_own_edits_unless_asked_to_keep_them(): void
    {
        $editor = self::editor();
        $key = array_key_last($editor->presets()->all());

        $revision = $editor->patch('accent', '#112233', 'light', 0);
        $revision = $editor->selectPreset((string) $key, $revision);

        self::assertArrayHasKey('accent', $editor->payload()['changed']);

        $editor->selectPreset((string) $key, $revision, keepEdits: false);

        self::assertSame([], $editor->payload()['changed']);
    }

    public function test_surface_colour_and_surface_style_are_separate_controls(): void
    {
        $editor = self::editor();
        $style = $editor->payload()['vars']['light']['--surface-style'];

        $revision = $editor->patch('surface', '#123456', 'light', 0);
        $revision = $editor->patch('surface', '#654321', 'dark', $revision);
        $state = $editor->payload();

        self::assertSame('#123456', $state['vars']['light']['--surface']);
        self::assertSame('#654321', $state['vars']['dark']['--surface']);
        self::assertSame(['light', 'dark'], $state['changed']['surface']);
        self::assertSame($style, $state['vars']['light']['--surface-style']);
        self::assertArrayNotHasKey('surface.style', $state['changed']);

        $next = $style === 'glass' ? 'flat' : 'glass';
        $revision = $editor->patch('surface.style', $next, null, $revision);
        $state = $editor->payload();

        self::assertSame($next, $state['vars']['light']['--surface-style']);
        self::assertSame('#123456', $state['vars']['light']['--surface']);

        $editor->reset('surface', null, $revision);
        $state = $editor->payload();

        self::assertArrayNotHasKey('surface', $state['changed']);
        self::assertNotSame('#123456', $state['vars']['light']['--surface']);
        self::assertSame($next, $state['vars']['light']['--surface-style']);
    }

    public function test_a_decor_pack_that_cannot_install_leaves_the_draft_alone(): void
    {
        $packs = new DecorRegistry();
        ( new \ReflectionProperty(DecorRegistry::class, 'packs') )->setValue($packs, [
            'empty' => DecorPack::fromArray(['key' => 'empty', 'version' => '1.0.0', 'contract' => 1], [
                'directory' => '',
            ]),
        ]);
        $layers = new SiteLayers(SiteDatabase::make());
        $editor = self::editor($layers, $packs);

        try {
            $editor->selectDecor('empty', 0);
            self::fail('a pack with nothing to install was taken');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $layers->get('theme')['revision']);
        }
    }

    public function test_a_theme_painting_both_schemes_alike_takes_a_colour_edit_for_both(): void
    {
        $editor = self::editor(oneScheme: true);

        $revision = $editor->patch('accent', '#112233', 'light', 0);
        $vars = $editor->payload()['vars'];

        self::assertSame('#112233', $vars['light']['--accent']);
        self::assertSame('#112233', $vars['dark']['--accent']);

        $editor->reset('accent', 'dark', $revision);

        self::assertArrayNotHasKey('accent', $editor->payload()['changed']);
    }

    public function test_a_child_theme_redeclaring_the_fallback_preset_is_the_base_reset_returns_to(): void
    {
        $child = sys_get_temp_dir() . '/flute-skin-editor-child-' . bin2hex(random_bytes(4));
        mkdir($child . '/presets/skin', 0o775, true);
        file_put_contents(
            $child . '/presets/skin/neutral.json',
            (string) json_encode([
                'key' => PresetRegistry::FALLBACK,
                'version' => '1.0.0',
                'values' => ['accent' => '#3c8527', 'radius.scale' => 'none'],
            ]),
        );

        try {
            $editor = self::editor(roots: [self::projectPath('app/Themes/standard'), $child]);
            $revision = $editor->patch('accent', '#112233', 'light', 0);
            $editor->reset(null, null, $revision);
            $state = $editor->payload();

            self::assertSame('#3c8527', $state['vars']['light']['--accent']);
            self::assertSame('#3c8527', $state['vars']['dark']['--accent']);
            self::assertSame('0px', $state['vars']['light']['--radius']);
        } finally {
            array_map('unlink', glob($child . '/presets/skin/*') ?: []);
            rmdir($child . '/presets/skin');
            rmdir($child . '/presets');
            rmdir($child);
        }
    }

    private static function editor(
        ?SiteLayers $layers = null,
        ?DecorRegistry $packs = null,
        bool $oneScheme = false,
        ?array $roots = null,
    ): SkinEditor {
        $tmp = sys_get_temp_dir() . '/flute-skin-editor-test-none';

        return new SkinEditor(
            $layers ?? new SiteLayers(SiteDatabase::make()),
            new PresetRegistry($roots ?? [self::projectPath('app/Themes/standard')], $tmp),
            new SkinResolver(),
            new FontRegistry($tmp, $tmp, $tmp, []),
            $packs ?? new DecorRegistry(),
            new DecorInstaller(),
            $oneScheme,
        );
    }
}
