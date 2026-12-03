<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Tests\Support\FluteTestCase;

final class SkinResolverTest extends FluteTestCase
{
    private const CORE = [
        'accent' => '#000000',
        'background' => ['light' => '#ffffff', 'dark' => '#101010'],
        'density' => 'normal',
        'radius.scale' => 'm',
    ];

    private const PRESET = [
        'accent' => 'oklch(0.62 0.14 40)',
        'radius.scale' => 'l',
    ];

    private const PACK = [
        'radius.scale' => 'none',
        'shape' => 'stepped',
    ];

    public function test_layers_apply_core_then_preset_then_pack_then_delta(): void
    {
        $resolved = ( new SkinResolver() )->resolve(self::CORE, self::PRESET, self::PACK, ['radius.scale' => 'full']);

        self::assertSame(
            [
                'background' => ['light' => '#ffffff', 'dark' => '#101010'],
                'accent' => 'oklch(0.62 0.14 40)',
                'radius.scale' => 'full',
                'density' => 'normal',
                'shape' => 'stepped',
            ],
            $resolved['values'],
        );
        self::assertSame([], $resolved['journal']);
    }

    public function test_pack_beats_preset_and_loses_to_delta(): void
    {
        $resolver = new SkinResolver();

        $withoutDelta = $resolver->resolve(self::CORE, self::PRESET, self::PACK, []);
        self::assertSame('none', $withoutDelta['values']['radius.scale']);

        $withDelta = $resolver->resolve(self::CORE, self::PRESET, self::PACK, ['radius.scale' => 's']);
        self::assertSame('s', $withDelta['values']['radius.scale']);
    }

    public function test_scheme_delta_keeps_the_untouched_scheme(): void
    {
        $resolved = ( new SkinResolver() )->resolve(
            self::CORE,
            self::PRESET,
            [],
            ['background' => ['dark' => '#000000']],
        );

        self::assertSame(['light' => '#ffffff', 'dark' => '#000000'], $resolved['values']['background']);
    }

    public function test_delta_holds_only_changed_keys(): void
    {
        $resolver = new SkinResolver();
        $base = $resolver->resolve(self::CORE, self::PRESET, self::PACK, [])['values'];

        $panel = $base;
        $panel['accent'] = 'oklch(0.70 0.10 250)';

        self::assertSame(['accent' => 'oklch(0.70 0.10 250)'], $resolver->delta($base, $panel));
    }

    public function test_delta_of_a_single_scheme_does_not_capture_the_other(): void
    {
        $resolver = new SkinResolver();
        $base = $resolver->resolve(self::CORE, self::PRESET, self::PACK, [])['values'];

        $panel = $base;
        $panel['background'] = ['light' => '#ffffff', 'dark' => '#000000'];

        self::assertSame(['background' => ['dark' => '#000000']], $resolver->delta($base, $panel));
    }

    public function test_reset_removes_the_key_instead_of_writing_the_preset_value(): void
    {
        $resolver = new SkinResolver();
        $base = $resolver->resolve(self::CORE, self::PRESET, self::PACK, [])['values'];

        $delta = $resolver->delta($base, ['accent' => 'oklch(0.70 0.10 250)'] + $base);
        self::assertSame(['accent' => 'oklch(0.70 0.10 250)'], $delta);

        $delta = $resolver->reset($delta, 'accent');
        self::assertSame([], $delta);

        $resolved = $resolver->resolve(self::CORE, self::PRESET, self::PACK, $delta);
        self::assertSame('oklch(0.62 0.14 40)', $resolved['values']['accent']);
    }

    public function test_reset_of_one_scheme_keeps_the_other_in_the_delta(): void
    {
        $resolver = new SkinResolver();
        $delta = ['background' => ['light' => '#fafafa', 'dark' => '#000000']];

        self::assertSame(['background' => ['light' => '#fafafa']], $resolver->reset($delta, 'background', 'dark'));
    }

    public function test_key_missing_in_the_new_preset_version_is_dropped_and_journaled(): void
    {
        $resolved = ( new SkinResolver() )->resolve(
            self::CORE,
            self::PRESET,
            [],
            ['font.body' => 'Onest', 'accent' => 'oklch(0.70 0.10 250)'],
        );

        self::assertArrayNotHasKey('font.body', $resolved['values']);
        self::assertSame('oklch(0.70 0.10 250)', $resolved['values']['accent']);
        self::assertSame(
            [[
                'layer' => SkinResolver::LAYER_DELTA,
                'key' => 'font.body',
                'reason' => SkinResolver::REASON_MISSING_IN_BASE,
            ]],
            $resolved['journal'],
        );
    }

    public function test_journal_records_the_layer_that_lost_a_token(): void
    {
        $resolved = ( new SkinResolver() )->resolve(
            self::CORE,
            ['radius.scale' => 'gigantic'],
            ['legacy.token' => 'x'],
            [],
        );

        self::assertSame('m', $resolved['values']['radius.scale']);
        self::assertSame(
            [SkinResolver::LAYER_PRESET, SkinResolver::LAYER_PACK],
            array_column($resolved['journal'], 'layer'),
        );
        self::assertSame(['radius.scale', 'legacy.token'], array_column($resolved['journal'], 'key'));
    }
}
