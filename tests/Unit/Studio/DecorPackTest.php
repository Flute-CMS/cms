<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Decor\DecorInstaller;
use Flute\Core\Modules\Studio\Decor\DecorPack;
use Flute\Core\Modules\Studio\Skin\SkinResolver;
use Flute\Tests\Support\FluteTestCase;

final class DecorPackTest extends FluteTestCase
{
    private const CORE = ['radius.scale' => 'm', 'density' => 'normal', 'shape' => 'rounded'];

    private const PRESET = ['radius.scale' => 'l', 'surface.style' => 'elevated', 'density' => 'airy'];

    private string $root;

    private string $publicRoot;

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/flute-decor-' . bin2hex(random_bytes(6));
        $this->publicRoot = $this->root . '-public';

        $this->write('patterns/stone.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"/>');
        $this->write('corners/bolt.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"/>');
    }

    protected function tearDown(): void
    {
        $this->purge($this->root);
        $this->purge($this->publicRoot);
    }

    public function test_a_token_outside_the_whitelist_is_dropped_with_a_reason(): void
    {
        $pack = $this->pack([
            '--shape' => 'stepped',
            '--decor-pattern' => 'url(patterns/stone.svg)',
            '--background' => '#101010',
            '--wallhack' => 'red',
        ]);

        self::assertSame(['shape' => 'stepped'], $pack->skin);
        self::assertArrayNotHasKey('--background', $pack->decor);
        self::assertArrayNotHasKey('--wallhack', $pack->decor);
        self::assertSame(
            [
                ['key' => '--background', 'reason' => DecorPack::REASON_UNKNOWN_TOKEN],
                ['key' => '--wallhack', 'reason' => DecorPack::REASON_UNKNOWN_TOKEN],
            ],
            $pack->dropped,
        );
    }

    public function test_a_url_outside_the_pack_folder_is_refused(): void
    {
        $pack = $this->pack([
            '--decor-pattern' => 'url(https://cdn.example.com/stone.png)',
            '--decor-card-overlay' => 'url(//cdn.example.com/overlay.png)',
            '--decor-corner-tl' => 'url(../../../secret.svg)',
            '--decor-corner-tr' => 'url(/assets/other-theme/bolt.svg)',
            '--decor-corner-bl' => 'url("data:image/svg+xml,<svg/>")',
            '--decor-corner-br' => 'url(corners/bolt.svg)',
        ]);

        self::assertSame(['--decor-corner-br' => 'url("/assets/decor/flute-pixel/corners/bolt.svg")'], $pack->decor);
        self::assertSame(
            [
                '--decor-pattern',
                '--decor-card-overlay',
                '--decor-corner-tl',
                '--decor-corner-tr',
                '--decor-corner-bl',
            ],
            array_column($pack->dropped, 'key'),
        );
        self::assertSame(
            [DecorPack::REASON_INVALID_VALUE],
            array_values(array_unique(array_column($pack->dropped, 'reason'))),
        );
    }

    public function test_an_svg_with_a_script_is_cleaned_when_the_pack_is_published(): void
    {
        $this->write(
            'patterns/stone.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="8" height="8">'
            . '<script>fetch("/admin")</script>'
            . '<foreignObject><b>hi</b></foreignObject>'
            . '<rect width="8" height="8" fill="#808080" onload="steal()"/>'
            . '<image xlink:href="https://cdn.example.com/x.png"/>'
            . '</svg>',
        );

        $pack = $this->pack(['--decor-pattern' => 'url(patterns/stone.svg)']);
        $installer = new DecorInstaller(null, $this->publicRoot);
        $installer->publish($pack);

        $published = (string) file_get_contents($this->publicRoot . '/flute-pixel/patterns/stone.svg');

        self::assertStringNotContainsString('<script', $published);
        self::assertStringNotContainsString('foreignObject', $published);
        self::assertStringNotContainsString('onload', $published);
        self::assertStringNotContainsString('cdn.example.com', $published);
        self::assertStringContainsString('<rect width="8" height="8" fill="#808080"/>', $published);
    }

    public function test_an_unsupported_contract_keeps_the_pack_out_of_the_shelf(): void
    {
        $pack = $this->pack(['--shape' => 'stepped'], ['contract' => 7]);
        $report = ( new DecorInstaller(null, $this->publicRoot) )->check($pack);

        self::assertFalse($pack->isSupported());
        self::assertSame(DecorInstaller::STATUS_FAIL, $report['status']);
        self::assertSame(DecorInstaller::REASON_CONTRACT, $report['errors'][0]['reason']);
    }

    public function test_a_missing_font_file_fails_the_check(): void
    {
        $pack = $this->pack(['--shape' => 'stepped'], [
            'fonts' => [['family' => 'Pixel Sans', 'files' => ['fonts/pixel.ttf']]],
        ]);

        self::assertSame([], $pack->fonts);
        self::assertSame(DecorPack::REASON_FONT, $pack->dropped[0]['reason']);
    }

    public function test_the_pack_beats_the_preset_but_loses_to_the_delta(): void
    {
        $pack = $this->pack(['--shape' => 'stepped', '--radius-scale' => 'none', '--surface-style' => 'bordered']);
        $resolver = new SkinResolver();

        $withoutUser = $resolver->resolve(self::CORE, self::PRESET, $pack->skin, [])['values'];
        self::assertSame('none', $withoutUser['radius.scale']);
        self::assertSame('bordered', $withoutUser['surface.style']);
        self::assertSame('stepped', $withoutUser['shape']);
        self::assertSame('airy', $withoutUser['density']);

        $withUser = $resolver->resolve(self::CORE, self::PRESET, $pack->skin, ['surface.style' => 'flat'])['values'];
        self::assertSame('flat', $withUser['surface.style']);
        self::assertSame('none', $withUser['radius.scale']);
    }

    public function test_taking_the_pack_off_returns_preset_values_and_keeps_the_delta(): void
    {
        $pack = $this->pack(['--shape' => 'stepped', '--radius-scale' => 'none', '--surface-style' => 'bordered']);
        $resolver = new SkinResolver();
        $delta = ['density' => 'compact', 'surface.style' => 'elevated'];

        $stored = $resolver->rebase(self::CORE, self::PRESET, $pack->skin, $delta);

        self::assertSame($delta, $stored);

        $values = $resolver->resolve(self::CORE, self::PRESET, [], $stored)['values'];
        self::assertSame('l', $values['radius.scale']);
        self::assertSame('rounded', $values['shape']);
        self::assertSame('compact', $values['density']);
        self::assertSame('elevated', $values['surface.style']);
    }

    public function test_pack_values_never_leak_into_the_delta(): void
    {
        $pack = $this->pack(['--radius-scale' => 'none']);

        self::assertSame([], ( new SkinResolver() )->rebase(self::CORE, self::PRESET, $pack->skin, []));
    }

    public function test_a_pack_that_sets_the_shape_hides_the_radius_axis(): void
    {
        self::assertSame(['radius'], $this->pack(['--shape' => 'stepped'])->locks());
        self::assertSame([], $this->pack(['--decor-pattern' => 'url(patterns/stone.svg)'])->locks());
    }

    private function pack(array $tokens, array $extra = []): DecorPack
    {
        return DecorPack::fromArray(
            array_replace([
                'key' => 'flute.pixel',
                'version' => '1.0.0',
                'contract' => 1,
                'label' => 'studio.decor.packs.pixel.label',
                'tokens' => $tokens,
            ], $extra),
            ['source' => DecorPack::SOURCE_THEME, 'directory' => $this->root, 'name' => 'pixel'],
        );
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->root . '/' . $relative;
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        file_put_contents($path, $contents);
    }

    private function purge(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->purge($entry) : unlink($entry);
        }

        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
