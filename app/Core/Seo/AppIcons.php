<?php

declare(strict_types = 1);

namespace Flute\Core\Seo;

use Flute\Core\Events\SettingsSavedEvent;
use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use Flute\Core\Storage\PublicFiles;
use Flute\Core\Support\ProjectPath;
use GdImage;
use Imagick;
use ImagickPixel;
use Throwable;

final class AppIcons
{
    public const DIR = 'assets/uploads/app-icons';

    public const MASKABLE = 'icon-512-maskable.png';

    public const APPLE = 'apple-touch-icon.png';

    private const PLAIN = [
        'icon-192.png' => 192,
        'icon-512.png' => 512,
        'favicon-32.png' => 32,
        'favicon-16.png' => 16,
    ];

    /** A maskable icon is cut to a circle of 80% of its side: a square inside it has 0.8 / √2 of the side. */
    private const SAFE_ZONE = 0.56;

    private const SVG_SIDE = 1024;

    public static function onSettingsSaved(SettingsSavedEvent $event): void
    {
        if ($event->section === 'app' && ( $event->changed('app.icon') || $event->changed('app.logo') )) {
            self::refresh();
        }
    }

    public static function refresh(): bool
    {
        foreach ([config('app.icon'), config('app.logo')] as $value) {
            $copy = null;
            $path = self::localPath((string) $value) ?? ( $copy = self::remoteCopy((string) $value) );

            try {
                if ($path !== null && self::render($path, self::root(), self::background())) {
                    self::publish();

                    return true;
                }
            } finally {
                if ($copy !== null) {
                    @unlink($copy);
                }
            }
        }

        self::clear(self::root());

        return false;
    }

    public static function render(string $source, string $dir, string $background): bool
    {
        $image = self::load($source);
        if ($image === null || !is_dir($dir) && !@mkdir($dir, 0o775, true)) {
            return false;
        }

        foreach (self::PLAIN as $file => $size) {
            imagepng(self::fit($image, $size, $size, null), $dir . '/' . $file);
        }
        imagepng(self::fit($image, 512, (int) round(512 * self::SAFE_ZONE), $background), $dir . '/' . self::MASKABLE);
        imagepng(self::fit($image, 180, 144, $background), $dir . '/' . self::APPLE);

        return true;
    }

    public static function svgWithoutRenderer(): bool
    {
        if (!class_exists(Imagick::class) || self::url('icon-192.png') !== null) {
            return false;
        }

        foreach ([config('app.icon'), config('app.logo')] as $value) {
            $path = self::localPath((string) $value);
            if ($path !== null && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg') {
                return !self::rendersSvg();
            }
        }

        return false;
    }

    public static function url(string $file): ?string
    {
        $path = self::DIR . '/' . $file;
        if (is_file(self::root() . '/' . $file)) {
            return asset($path);
        }
        $files = self::files();
        $facts = $files?->facts($path);

        return $facts === null ? null : $files?->url($path . '?v=' . $facts['mtime']);
    }

    /** The local copy; APP_ICONS_DIRECTORY (relative to the project) moves it out of public/ for tests. */
    public static function root(): string
    {
        $own = (string) getenv('APP_ICONS_DIRECTORY');

        return $own !== '' ? ProjectPath::resolve($own) : public_path(self::DIR);
    }

    private static function files(): ?PublicFiles
    {
        try {
            $files = app(PublicFiles::class);
        } catch (Throwable) {
            return null;
        }

        return $files->remote() === null ? null : $files;
    }

    /** @return list<string> */
    private static function names(): array
    {
        return [...array_keys(self::PLAIN), self::MASKABLE, self::APPLE];
    }

    private static function publish(): void
    {
        $files = self::files();
        foreach ($files === null ? [] : self::names() as $file) {
            $files->publish(self::DIR . '/' . $file, self::root() . '/' . $file);
        }
    }

    public static function background(): string
    {
        $mode = (string) config('app.default_theme', 'dark') === 'light' ? 'light' : 'dark';
        $color = (string) ( app('flute.view.manager')->getColors($mode)['--background'] ?? '' );

        return preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : ( $mode === 'light' ? '#ffffff' : '#1c1c1e' );
    }

    private static function localPath(string $value): ?string
    {
        $relative = ltrim((string) parse_url($value, PHP_URL_PATH), '/');
        $root = realpath(public_path());
        $path = $relative === '' ? false : realpath(public_path($relative));

        return $path !== false
        && $root !== false
        && str_starts_with($path, $root . DIRECTORY_SEPARATOR)
        && is_file($path)
            ? $path
            : null;
    }

    private static function remoteCopy(string $value): ?string
    {
        $relative = ltrim((string) parse_url($value, PHP_URL_PATH), '/');
        $copy = PublicFiles::isPublic($relative) ? app(PublicFiles::class)->download($relative) : null;
        $named = $copy === null ? null : $copy . '.' . strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if ($copy !== null && !@rename($copy, (string) $named)) {
            @unlink($copy);

            return null;
        }

        return $named;
    }

    private static function load(string $path): ?GdImage
    {
        try {
            $bytes = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg'
                ? self::rasterizeSvg($path)
                : file_get_contents($path);
            $image = is_string($bytes) && $bytes !== '' ? @imagecreatefromstring($bytes) : false;
        } catch (Throwable) {
            return null;
        }

        return $image instanceof GdImage ? $image : null;
    }

    private static function rasterizeSvg(string $path): ?string
    {
        return class_exists(Imagick::class) && self::rendersSvg() ? self::svgToPng($path) : null;
    }

    private static function rendersSvg(): bool
    {
        static $renders = null;

        try {
            return $renders ??= Imagick::queryFormats('SVG') !== [] && self::drawsFaithfully();
        } catch (Throwable) {
            return $renders = false;
        }
    }

    private static function svgToPng(string $path): ?string
    {
        if (filesize($path) > 1_048_576) {
            return null;
        }

        $svg = SvgSanitizer::clean((string) file_get_contents($path));
        if ($svg === '') {
            return null;
        }

        // No time limit: ImageMagick counts it from the start of the process, so a worker older than the limit
        // would refuse every drawing.
        $limits = [
            Imagick::RESOURCETYPE_WIDTH => 4096,
            Imagick::RESOURCETYPE_HEIGHT => 4096,
            Imagick::RESOURCETYPE_AREA => 16_777_216,
            Imagick::RESOURCETYPE_MEMORY => 268_435_456,
            Imagick::RESOURCETYPE_MAP => 268_435_456,
            Imagick::RESOURCETYPE_DISK => 0,
        ];
        $before = [];
        foreach ($limits as $type => $limit) {
            $current = Imagick::getResourceLimit($type);
            $before[$type] = $current >= PHP_INT_MAX ? PHP_INT_MAX : (int) $current;
            Imagick::setResourceLimit($type, $limit);
        }

        try {
            $probe = self::reader(96);
            $probe->pingImageBlob($svg);
            $side = max(1, $probe->getImageWidth(), $probe->getImageHeight());
            $image = self::reader(96 * min(self::SVG_SIDE / $side, 64));
            $image->readImageBlob($svg);
            $image->setFormat('PNG32');

            return $image->getImageBlob();
        } finally {
            foreach ($before as $type => $limit) {
                Imagick::setResourceLimit($type, $limit);
            }
        }
    }

    // ImageMagick's own renderer (built without librsvg) paints gradients black and drops strokes.
    private static function drawsFaithfully(): bool
    {
        $probe = self::reader(96);
        $probe->readImageBlob(
            '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="10"><linearGradient id="g"><stop stop-color="#f00"/>'
            . '</linearGradient><rect width="10" height="10" fill="url(#g)"/>'
            . '<rect x="12" y="2" width="6" height="6" fill="none" stroke="#f00" stroke-width="4"/></svg>',
        );

        return (
            $probe->getImagePixelColor(5, 5)->getColor()['r'] === 255
            && $probe->getImagePixelColor(13, 5)->getColor()['a'] === 1
        );
    }

    private static function reader(float $density): Imagick
    {
        $image = new Imagick();
        $image->setBackgroundColor(new ImagickPixel('transparent'));
        $image->setResolution($density, $density);
        $image->setFormat('SVG');

        return $image;
    }

    /** @param int<1, max> $size */
    private static function fit(GdImage $source, int $size, int $inner, ?string $background): GdImage
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill(
            $canvas,
            0,
            0,
            $background === null
                ? (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127)
                : (int) hexdec(substr($background, 1)),
        );
        imagealphablending($canvas, $background !== null);

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = $inner / max($width, $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        imagecopyresampled(
            $canvas,
            $source,
            intdiv($size - $w, 2),
            intdiv($size - $h, 2),
            0,
            0,
            $w,
            $h,
            $width,
            $height,
        );

        return $canvas;
    }

    private static function clear(string $dir): void
    {
        foreach (self::names() as $file) {
            if (is_file($dir . '/' . $file)) {
                @unlink($dir . '/' . $file);
            }
            self::files()?->delete(self::DIR . '/' . $file);
        }
    }
}
