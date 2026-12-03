<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Seo;

use Flute\Core\Seo\AppIcons;
use PHPUnit\Framework\TestCase;

final class AppIconsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/app-icons-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter(glob($this->dir . '/{out/,}*', GLOB_BRACE) ?: [], is_file(...)));
        @rmdir($this->dir . '/out');
        rmdir($this->dir);
    }

    public function test_the_local_copy_moves_out_of_public_only_when_a_folder_is_named(): void
    {
        require_once \BASE_PATH . 'app/Helpers/Utils.php';
        $own = getenv('APP_ICONS_DIRECTORY');

        try {
            putenv('APP_ICONS_DIRECTORY=storage/app/example-icons');
            self::assertSame(\BASE_PATH . 'storage/app/example-icons', AppIcons::root());

            putenv('APP_ICONS_DIRECTORY');
            self::assertSame(\BASE_PATH . 'public/assets/uploads/app-icons', AppIcons::root());
        } finally {
            putenv($own === false ? 'APP_ICONS_DIRECTORY' : 'APP_ICONS_DIRECTORY=' . $own);
        }
    }

    public function test_a_wide_picture_becomes_every_square_icon(): void
    {
        $source = $this->dir . '/source.png';
        $image = imagecreatetruecolor(1000, 500);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 0, 0));
        imagepng($image, $source);

        self::assertTrue(AppIcons::render($source, $this->dir . '/out', '#102030'));

        $sizes = [
            'icon-192.png' => 192,
            'icon-512.png' => 512,
            'favicon-32.png' => 32,
            'favicon-16.png' => 16,
            AppIcons::MASKABLE => 512,
            AppIcons::APPLE => 180,
        ];
        foreach ($sizes as $file => $size) {
            self::assertSame(
                [$size, $size],
                array_slice((array) getimagesize($this->dir . '/out/' . $file), 0, 2),
                $file,
            );
        }

        $plain = imagecreatefrompng($this->dir . '/out/icon-512.png');
        self::assertSame(127, imagecolorsforindex($plain, imagecolorat($plain, 0, 0))['alpha']);
        self::assertSame(
            ['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0],
            imagecolorsforindex($plain, imagecolorat($plain, 256, 256)),
        );

        $maskable = imagecreatefrompng($this->dir . '/out/' . AppIcons::MASKABLE);
        self::assertSame(
            ['red' => 16, 'green' => 32, 'blue' => 48, 'alpha' => 0],
            imagecolorsforindex($maskable, imagecolorat($maskable, 0, 256)),
        );
        self::assertSame(255, imagecolorsforindex($maskable, imagecolorat($maskable, 256, 256))['red']);
        self::assertSame(16, imagecolorsforindex($maskable, imagecolorat($maskable, 256, 256 - 75))['red']);

        array_map('unlink', glob($this->dir . '/out/*') ?: []);
        rmdir($this->dir . '/out');
    }

    public function test_a_file_that_is_not_a_picture_makes_nothing(): void
    {
        file_put_contents($this->dir . '/broken.png', 'not an image');

        self::assertFalse(AppIcons::render($this->dir . '/broken.png', $this->dir . '/out', '#000000'));
        self::assertDirectoryDoesNotExist($this->dir . '/out');
    }

    public function test_a_small_svg_is_drawn_at_full_size_not_stretched(): void
    {
        $this->requireSvg();
        $icon = $this->raster(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="#f00"/></svg>',
        );

        $worst = 0.0;
        for ($y = 300; $y <= 724; $y++) {
            $x = 0;
            while ($x < 512 && imagecolorsforindex($icon, imagecolorat($icon, $x, $y))['alpha'] > 63) {
                $x++;
            }
            $worst = max($worst, abs($x - ( 512 - sqrt(( ( 1024 * 10 ) / 24 ) ** 2 - ( $y + 0.5 - 512 ) ** 2) )));
        }
        self::assertLessThan(1.5, $worst);
    }

    public function test_an_svg_cannot_pull_in_a_local_file(): void
    {
        $this->requireSvg();
        $secret = $this->dir . '/secret.png';
        $image = imagecreatetruecolor(50, 50);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 0, 255, 0));
        imagepng($image, $secret);

        $icon = $this->raster(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="100">'
            . '<rect width="1" height="1" fill="#f00"/>'
            . '<image xlink:href="'
            . $secret
            . '" width="100" height="100"/>'
            . '<image href="file://'
            . $secret
            . '" width="100" height="100"/></svg>',
        );

        self::assertSame(127, imagecolorsforindex($icon, imagecolorat($icon, 512, 512))['alpha']);
    }

    public function test_an_svg_cannot_reach_the_network(): void
    {
        $this->requireSvg();
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        $url = 'http://' . stream_socket_get_name($server, false);

        $this->raster(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="100">'
            . '<image xlink:href="'
            . $url
            . '/a.png" width="100" height="100"/>'
            . '<use xlink:href="'
            . $url
            . '/b.svg#x"/>'
            . '<rect width="100" height="100" fill="url('
            . $url
            . '/c.svg#p)" style="fill:url('
            . $url
            . '/d.svg#p)"/>'
            . '<style>@import url('
            . $url
            . '/e.css);</style></svg>',
        );

        $read = [$server];
        $none = [];
        self::assertSame(0, stream_select($read, $none, $none, 0, 200_000));
        fclose($server);
    }

    public function test_an_svg_entity_does_not_read_a_file(): void
    {
        $this->requireSvg();
        file_put_contents($this->dir . '/secret.txt', str_repeat('SECRET ', 20));

        $icon = $this->raster(
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file://'
            . $this->dir
            . '/secret.txt">]>'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="100"><text x="0" y="60" font-size="40">&x;</text></svg>',
        );

        $opaque = 0;
        for ($x = 0; $icon !== null && $x < imagesx($icon); $x += 2) {
            for ($y = 0; $y < imagesy($icon); $y += 2) {
                $opaque += imagecolorsforindex($icon, imagecolorat($icon, $x, $y))['alpha'] < 127 ? 1 : 0;
            }
        }
        self::assertSame(0, $opaque);
    }

    public function test_a_huge_svg_canvas_is_drawn_small_and_fast(): void
    {
        $this->requireSvg();
        $started = microtime(true);
        $icon = $this->raster(
            '<svg xmlns="http://www.w3.org/2000/svg" width="200000" height="200000"><rect width="200000" height="200000" fill="#f00"/></svg>',
        );

        self::assertSame([1024, 1024], [imagesx($icon), imagesy($icon)]);
        self::assertLessThan(5.0, microtime(true) - $started);
        self::assertSame(0, imagecolorsforindex($icon, imagecolorat($icon, 512, 512))['alpha']);
    }

    public function test_a_gradient_svg_never_becomes_a_black_icon(): void
    {
        $this->requireSvg();
        $icon = $this->renderSvg(
            '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><defs><linearGradient id="g">'
            . '<stop offset="0" stop-color="#f00"/><stop offset="1" stop-color="#f00"/></linearGradient></defs>'
            . '<rect width="100" height="100" fill="url(#g)"/></svg>',
        );

        self::assertNotSame(
            ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => 0],
            $icon === null ? null : imagecolorsforindex($icon, imagecolorat($icon, 256, 256)),
        );
    }

    private function raster(string $svg): ?\GdImage
    {
        file_put_contents($this->dir . '/logo.svg', $svg);
        try {
            $png = ( new \ReflectionMethod(AppIcons::class, 'svgToPng') )->invoke(null, $this->dir . '/logo.svg');
        } catch (\ImagickException) {
            return null;
        }

        return is_string($png) ? ( imagecreatefromstring($png) ?: null ) : null;
    }

    private function requireSvg(): void
    {
        if (!class_exists(\Imagick::class) || \Imagick::queryFormats('SVG') === []) {
            self::markTestSkipped('Imagick with SVG is not installed');
        }
    }

    private function renderSvg(string $svg): ?\GdImage
    {
        file_put_contents($this->dir . '/logo.svg', $svg);

        return (
            AppIcons::render($this->dir . '/logo.svg', $this->dir . '/out', '#000000')
                ? ( imagecreatefrompng($this->dir . '/out/icon-512.png') ?: null )
                : null
        );
    }
}
