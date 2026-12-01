<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Services;

use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
use Flute\Core\Optimize\CompiledPaths;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class IconFinder
{
    private static array $fileContentCache = [];
    private static array $iconListCache = [];

    private static array $indexCache = [];

    private static array $datHandles = [];

    private Collection $directories;
    private string $width = '1em';
    private string $height = '1em';

    public function __construct()
    {
        $this->directories = collect();
    }

    public function registerIconDirectory(string $prefix, string $directory): self
    {
        $resolved = realpath($directory);

        $this->directories = $this->directories->merge([
            $prefix => $resolved !== false ? $resolved : rtrim($directory, '/\\'),
        ]);

        return $this;
    }

    /**
     * A stored Phosphor brand glyph (`ph.bold.discord-logo-bold`) is drawn as the brand's real mark from
     * Simple Icons, when that pack has it: values owners saved keep working and show the true logo.
     */
    public static function canonical(string $path): string
    {
        if (preg_match('/^ph\.[a-z]+\.([a-z0-9]+)-logo(?:-[a-z]+)?$/', $path, $m) !== 1) {
            return $path;
        }

        $brand = 'si.brands.' . $m[1];

        return app(self::class)->loadFile($brand) !== null ? $brand : $path;
    }

    public function loadFile(string $name): ?string
    {
        if (Str::contains($name, 'svg')) {
            $decoded = html_entity_decode($name, ENT_QUOTES | ENT_HTML5);
            if (Str::startsWith(trim($decoded), '<svg') && Str::contains($decoded, ['</svg>'])) {
                $svg = $this->sanitizeSvg($decoded);

                return $svg !== null ? SvgShape::currentColor($svg) : null;
            }
        }

        $prefix = Str::of($name)->before('.')->toString();
        $dir = $this->directories->get($prefix);

        if ($dir !== null) {
            return $this->getContent($name, $prefix, $dir);
        }

        return $this->directories
            ->map(fn($d) => $this->getContent($name, $prefix, $d))
            ->filter()
            ->first();
    }

    public function setSize(string $width = '1em', string $height = '1em'): self
    {
        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    public function getDefaultWidth(): string
    {
        return $this->width;
    }

    public function getDefaultHeight(): string
    {
        return $this->height;
    }

    public function getIconsInPackage(string $prefix, ?string $category = null): array
    {
        // The category names a sprite file that is included as PHP.
        if ($category !== null && $category !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $category) !== 1) {
            return [];
        }

        $cacheKey = 'icons.list.' . $prefix . '.' . ( $category ?? '_all' );

        if (isset(self::$iconListCache[$cacheKey])) {
            return self::$iconListCache[$cacheKey];
        }

        if (function_exists('cache')) {
            $icons = cache()->callback($cacheKey, fn() => $this->scanIconsInPackage($prefix, $category), 86400);
        } else {
            $icons = $this->scanIconsInPackage($prefix, $category);
        }

        self::$iconListCache[$cacheKey] = $icons;

        return $icons;
    }

    public function getCategoriesInPackage(string $prefix): array
    {
        $cacheKey = 'icons.categories.' . $prefix;

        if (isset(self::$iconListCache[$cacheKey])) {
            return self::$iconListCache[$cacheKey];
        }

        if (function_exists('cache')) {
            $result = cache()->callback($cacheKey, fn() => $this->scanCategoriesInPackage($prefix), 86400);
        } else {
            $result = $this->scanCategoriesInPackage($prefix);
        }

        self::$iconListCache[$cacheKey] = $result;

        return $result;
    }

    public function getPackages(): array
    {
        return $this->directories->keys()->toArray();
    }

    protected function getContent(string $name, string $prefix, string $dir): ?string
    {
        $file = Str::of($name)
            ->when($prefix !== $name, static fn($s) => $s->replaceFirst($prefix, ''))
            ->replaceFirst('.', '')
            ->replace('.', DIRECTORY_SEPARATOR);

        $relativePath = str_replace('\\', '/', (string) $file);
        if (
            $relativePath === ''
            || str_contains($relativePath, "\0")
            || str_contains($relativePath, '..')
            || str_starts_with($relativePath, '/')
            || preg_match('/^[A-Za-z]:/', $relativePath)
        ) {
            return null;
        }

        $cacheKey = $dir . '|' . $relativePath;

        if (array_key_exists($cacheKey, self::$fileContentCache)) {
            return self::$fileContentCache[$cacheKey];
        }

        $result = $this->seekFromIndex($dir, (string) $file);

        if ($result === null) {
            $path = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath) . '.svg';
            $content = @file_get_contents($path);
            $result = $content ? $this->sanitizeSvg($content) : null;
        }

        // A brand pack names each mark in a <title>: inlined, it is a second tooltip over the link that already names it.
        $result = $result !== null ? (string) preg_replace('~<title\b[^>]*>.*?</title>~is', '', $result) : null;
        // The packs carry a redundant namespace on every path: 45 bytes per icon in every page.
        $result = $result !== null ? str_replace(' xmlns:default="http://www.w3.org/2000/svg"', '', $result) : null;
        $result = $result !== null ? SvgShape::currentColor($result) : null;
        // Bounded: a missing name is remembered too, and the names come from requests.
        if (count(self::$fileContentCache) >= 2000) {
            self::$fileContentCache = [];
        }
        self::$fileContentCache[$cacheKey] = $result;

        return $result;
    }

    private function sanitizeSvg(string $svg): ?string
    {
        $clean = SvgSanitizer::sanitize(trim($svg));

        return $clean['removed'] === 0 ? trim($clean['svg']) : null;
    }

    protected function seekFromIndex(string $dir, string $relativePath): ?string
    {
        $parts = explode(DIRECTORY_SEPARATOR, $relativePath);
        $iconName = array_pop($parts);

        $packageName = basename($dir);
        $mapName = !empty($parts) ? $packageName . '-' . implode('-', $parts) : $packageName;

        $sourceDir = !empty($parts) ? $dir . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts) : $dir;

        $index = $this->loadIndex($mapName, $sourceDir);
        if ($index === false || !isset($index[$iconName])) {
            return null;
        }

        [$offset, $length] = $index[$iconName];

        return $this->readFromDat($mapName, $offset, $length);
    }

    /**
     * Load the index PHP file (opcached, tiny).
     *
     * @return array<string, array{0:int,1:int}>|false
     */
    protected function loadIndex(string $mapName, string $sourceDir): array|false
    {
        if (isset(self::$indexCache[$mapName])) {
            return self::$indexCache[$mapName];
        }

        $spritesDir = storage_path('app/icons/sprites');
        $idxPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.php';
        $datPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.dat';

        if (is_file($idxPath) && is_file($datPath) && !$this->isStale($idxPath, $sourceDir)) {
            $data = @include $idxPath;
            self::$indexCache[$mapName] = is_array($data) ? $data : false;

            return self::$indexCache[$mapName];
        }

        if ($this->autoCompile($sourceDir, $spritesDir, $mapName)) {
            $data = @include $idxPath;
            self::$indexCache[$mapName] = is_array($data) ? $data : false;

            return self::$indexCache[$mapName];
        }

        // Legacy: full PHP map (from previous format)
        $legacyPhp = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.php';
        if (is_file($legacyPhp) && !is_file($datPath)) {
            $map = @include $legacyPhp;
            if (is_array($map) && !empty($map) && is_string(reset($map))) {
                $this->migrateLegacyMap($map, $spritesDir, $mapName);
                $newData = @include $legacyPhp;
                self::$indexCache[$mapName] = is_array($newData) ? $newData : false;

                return self::$indexCache[$mapName];
            }
        }

        self::$indexCache[$mapName] = false;

        return false;
    }

    /**
     * A set whose source SVGs are on disk (the repo-shipped `flute` set) rebuilds
     * its sprite when a source is newer; vendor sets ship sprites only and skip this.
     */
    private function isStale(string $idxPath, string $sourceDir): bool
    {
        if (!is_dir($sourceDir)) {
            return false;
        }

        $built = (int) @filemtime($idxPath);

        foreach (glob($sourceDir . DIRECTORY_SEPARATOR . '*.svg') ?: [] as $file) {
            if ((int) @filemtime($file) > $built) {
                return true;
            }
        }

        return false;
    }

    protected function readFromDat(string $mapName, int $offset, int $length): ?string
    {
        if ($length < 1) {
            return null;
        }

        if (!isset(self::$datHandles[$mapName])) {
            $datPath = storage_path('app/icons/sprites') . DIRECTORY_SEPARATOR . $mapName . '.dat';
            $fh = @fopen($datPath, 'rb');
            self::$datHandles[$mapName] = $fh ?: false;
        }

        $fh = self::$datHandles[$mapName];
        if ($fh === false) {
            return null;
        }

        fseek($fh, $offset);
        $data = fread($fh, $length);

        return $data !== false ? $data : null;
    }

    protected function autoCompile(string $sourceDir, string $spritesDir, string $mapName): bool
    {
        if (!is_dir($sourceDir)) {
            return false;
        }

        $files = glob($sourceDir . DIRECTORY_SEPARATOR . '*.svg');
        if (empty($files)) {
            return false;
        }

        if (!is_dir($spritesDir)) {
            @mkdir($spritesDir, 0o775, true);
        }

        $index = [];
        $dataChunks = [];
        $offset = 0;

        foreach ($files as $file) {
            $svg = $this->sanitizeSvg((string) @file_get_contents($file));
            if ($svg === null) {
                continue;
            }
            $len = strlen($svg);
            $index[pathinfo($file, PATHINFO_FILENAME)] = [$offset, $len];
            $dataChunks[] = $svg;
            $offset += $len;
        }

        if (empty($index)) {
            return false;
        }

        $datPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.dat';
        $idxPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.php';

        return $this->writeSprite($datPath, $idxPath, $dataChunks, $index);
    }

    protected function migrateLegacyMap(array $map, string $spritesDir, string $mapName): void
    {
        $index = [];
        $dataChunks = [];
        $offset = 0;

        foreach ($map as $name => $svg) {
            $svg = $this->sanitizeSvg($svg);
            if ($svg === null) {
                continue;
            }
            $len = strlen($svg);
            $index[$name] = [$offset, $len];
            $dataChunks[] = $svg;
            $offset += $len;
        }

        $datPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.dat';
        $idxPath = $spritesDir . DIRECTORY_SEPARATOR . $mapName . '.php';

        $this->writeSprite($datPath, $idxPath, $dataChunks, $index);
    }

    /**
     * Atomic writes: a concurrent request reads either the old or the new
     * index/dat pair, never a truncated one. Data first, index second, so an
     * index never points past the end of its data file.
     */
    private function writeSprite(string $datPath, string $idxPath, array $dataChunks, array $index): bool
    {
        try {
            CompiledPaths::writeAtomic($datPath, implode('', $dataChunks));
            CompiledPaths::writeAtomic($idxPath, "<?php\nreturn " . var_export($index, true) . ";\n");
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    protected function scanIconsInPackage(string $prefix, ?string $category = null): array
    {
        $dir = $this->directories->get($prefix);
        if (!$dir) {
            return [];
        }

        $icons = [];

        try {
            $packageName = basename($dir);
            $spritesDir = storage_path('app/icons/sprites');

            if ($category) {
                $mapName = $packageName . '-' . $category;
                $index = $this->loadIndex($mapName, $dir . DIRECTORY_SEPARATOR . $category);

                if ($index !== false) {
                    foreach (array_keys($index) as $id) {
                        $icons[] = $category . '.' . $id;
                    }
                } elseif (is_dir($dir . DIRECTORY_SEPARATOR . $category)) {
                    foreach (glob($dir . DIRECTORY_SEPARATOR . $category . DIRECTORY_SEPARATOR . '*.svg')
                        ?: [] as $file) {
                        $icons[] = $category . '.' . pathinfo($file, PATHINFO_FILENAME);
                    }
                }
            } else {
                $flatIndex = $this->loadIndex($packageName, $dir);
                if ($flatIndex !== false) {
                    $icons = array_keys($flatIndex);
                } elseif (is_dir($dir)) {
                    foreach (glob($dir . DIRECTORY_SEPARATOR . '*.svg') ?: [] as $file) {
                        $icons[] = pathinfo($file, PATHINFO_FILENAME);
                    }
                }

                $idxFiles = glob($spritesDir . DIRECTORY_SEPARATOR . $packageName . '-*.php') ?: [];

                if (empty($idxFiles) && is_dir($dir)) {
                    foreach (glob($dir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $catDir) {
                        $catName = basename($catDir);
                        $catIndex = $this->loadIndex($packageName . '-' . $catName, $catDir);
                        if ($catIndex !== false) {
                            foreach (array_keys($catIndex) as $id) {
                                $icons[] = $catName . '.' . $id;
                            }
                        } else {
                            foreach (glob($catDir . DIRECTORY_SEPARATOR . '*.svg') ?: [] as $file) {
                                $icons[] = $catName . '.' . pathinfo($file, PATHINFO_FILENAME);
                            }
                        }
                    }
                } else {
                    foreach ($idxFiles as $mf) {
                        $catName = substr(basename($mf, '.php'), strlen($packageName) + 1);
                        $catIndex = $this->loadIndex(
                            $packageName . '-' . $catName,
                            $dir . DIRECTORY_SEPARATOR . $catName,
                        );
                        if ($catIndex !== false) {
                            foreach (array_keys($catIndex) as $id) {
                                $icons[] = $catName . '.' . $id;
                            }
                        }
                    }
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — an unreadable icon set lists what was read.
        }

        return $icons;
    }

    protected function scanCategoriesInPackage(string $prefix): array
    {
        $dir = $this->directories->get($prefix);
        if (!$dir) {
            return [];
        }

        $categories = [];

        try {
            $packageName = basename($dir);
            $spritesDir = storage_path('app/icons/sprites');

            foreach (glob($spritesDir . DIRECTORY_SEPARATOR . $packageName . '-*.php') ?: [] as $mf) {
                $categories[] = substr(basename($mf, '.php'), strlen($packageName) + 1);
            }

            if (is_dir($dir)) {
                $items = @scandir($dir) ?: [];
                foreach ($items as $item) {
                    if ($item === '.' || $item === '..' || $item === 'sprites') {
                        continue;
                    }
                    if (is_dir($dir . DIRECTORY_SEPARATOR . $item) && !in_array($item, $categories, true)) {
                        $categories[] = $item;
                    }
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — an unreadable icon set lists what was read.
        }

        return $categories;
    }
}
