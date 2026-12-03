<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

use Flute\Core\Cache\DiskStamp;
use Flute\Core\Http\CspNonce;
use Flute\Core\Template\AssetBundler;

trait AssetBundling
{
    public function isBundlingEnabled(): bool
    {
        return $this->bundleAssets;
    }

    /**
     * Prewarms bundles for the core library assets under public/assets/{css,js}/libs; never throws, so warmup cannot abort.
     *
     * @return array<string, bool> "css"/"js" => warmed
     */
    public function warmCoreAssetBundles(): array
    {
        $results = ['css' => false, 'js' => false];

        if (!$this->bundleAssets) {
            return $results;
        }

        try {
            $bundler = new AssetBundler($this->minifyAssets, $this->publicRoot);

            $cssFiles = $this->globExistingFiles('public/assets/css/libs/*.css');
            if ($cssFiles !== []) {
                $results['css'] = $bundler->bundleCss($cssFiles) !== null;
            }

            $jsFiles = $this->globExistingFiles('public/assets/js/libs/*.js');
            if ($jsFiles !== []) {
                $results['js'] = $bundler->bundleJs($jsFiles) !== null;
            }
        } catch (\Throwable $e) {
            logs('templates')->warning('Asset bundle warmup failed: ' . $e->getMessage());
        }

        return $results;
    }

    /**
     * @return array<int, string> absolute paths matching a BASE_PATH-relative glob, deterministically
     *                            ordered (sorted) so the prewarmed bundle hash is stable.
     */
    private function globExistingFiles(string $relativeGlob): array
    {
        $matches = glob(BASE_PATH . $relativeGlob) ?: [];
        sort($matches);

        return array_values(array_filter($matches, static fn(string $f): bool => is_file($f)));
    }

    /**
     * Renders an ordered run of `at(...)` expressions as bundle tags, or per file when bundling is off or yields nothing usable.
     *
     * @param array<int, string> $expressions ordered `at(...)` directive expressions
     * @param 'css'|'js'          $type
     */
    public function renderAssetGroup(array $expressions, string $type): string
    {
        if ($type !== 'css' && $type !== 'js') {
            return '';
        }

        $expressions = $this->expandDeclaredBundles($expressions);

        if ($this->bundleAssets) {
            // Custom renderers supply their own bundle tag. The stock renderer can reuse its file partition.
            if (static::class === self::class) {
                [$bundled, $passthrough] = $this->bundleGroup($expressions, $type);
            } else {
                $bundled = $this->renderBundledTag($expressions, $type);
                $passthrough = $bundled === '' ? [] : $this->partitionAssetGroup($expressions, $type)[1];
            }
            if ($bundled !== '') {
                $rest = $this->renderPerFile($passthrough, skipEmpty: true);

                return $rest === '' ? $bundled : $bundled . "\n" . $rest;
            }
        }

        return $this->renderPerFile($expressions);
    }

    /**
     * `<folder>/bundles.json#<name>` stands for the files that declaration lists under the name, relative to its
     * folder: the sources in a checkout, the prebuilt file a bundle-only package ships in their place.
     *
     * @param array<int, string> $expressions
     * @return list<string>
     */
    private function expandDeclaredBundles(array $expressions): array
    {
        $expanded = [];

        foreach ($expressions as $expression) {
            if (preg_match('/^(.+\/bundles\.json)#([\w.-]+)$/', (string) $expression, $reference) === 1) {
                array_push($expanded, ...$this->declaredBundle($reference[1], $reference[2]));
            } else {
                $expanded[] = $expression;
            }
        }

        return $expanded;
    }

    /**
     * Never throws: a bundle that is not declared or misses a file is logged and left out whole, since a part of an
     * ordered run breaks the scripts after the gap.
     *
     * @return list<string>
     */
    private function declaredBundle(string $declaration, string $name): array
    {
        $declared = json_decode((string) @file_get_contents($this->resolveFilePath($declaration)), true);
        $files = is_array($declared) ? $declared[$name] ?? null : null;

        if (!is_array($files) || $files === [] || array_filter($files, is_string(...)) !== $files) {
            logs('templates')->error("Bundle {$declaration}#{$name} is not declared");

            return [];
        }

        $folder = dirname($declaration);
        $expressions = array_values(array_map(static fn(string $file): string => $folder . '/' . $file, $files));
        $missing = array_filter($expressions, fn(string $file): bool => !is_file($this->resolveFilePath($file)));

        if ($missing !== []) {
            logs('templates')->error(
                "Bundle {$declaration}#{$name} is left out, its files are missing: " . implode(', ', $missing),
            );

            return [];
        }

        return $expressions;
    }

    /**
     * Per-file fallback; output is byte-identical to a sequence of individual `@at` directives.
     *
     * @param array<int, string> $expressions
     */
    private function renderPerFile(array $expressions, bool $skipEmpty = false): string
    {
        $out = [];

        foreach ($expressions as $expression) {
            if (is_string($expression) && $expression !== '') {
                $out[] = $this->assetFunction($expression, false);
            }
        }

        return implode("\n", $skipEmpty ? array_filter($out, static fn(string $tag): bool => $tag !== '') : $out);
    }

    /**
     * Content-hashed bundle tags for the local files of an ordered at() run; '' when bundling is off or nothing qualifies.
     * Split into size-bounded contiguous chunks, order kept for the cascade, so each bundle stays under the autoprefixer's byte limit.
     * Never throws: a bundling error fails closed to '' and degrades to per-file rendering.
     *
     * @param array<int, string> $expressions ordered `at(...)` directive expressions
     * @param 'css'|'js'          $type
     */
    public function renderBundledTag(array $expressions, string $type): string
    {
        if (!$this->bundleAssets || $type !== 'css' && $type !== 'js') {
            return '';
        }

        return $this->bundleGroup($expressions, $type)[0];
    }

    /**
     * @param array<int, string> $expressions
     * @param 'css'|'js'          $type
     * @return array{string, list<string>} bundle tags and the original expressions that go through the per-file pipeline
     */
    private function bundleGroup(array $expressions, string $type): array
    {
        try {
            [$bundles, $passthrough] = DiskStamp::remember(
                'assets.'
                    . sha1(serialize([
                        $expressions,
                        $type,
                        DiskStamp::applies() ? $this->getThemeFallbackOrder() : [],
                        $this->minifyAssets,
                    ])),
                fn(): array => $this->buildGroup($expressions, $type),
                fn(array $built): bool => (
                    array_filter($built[0], fn(string $path): bool => !is_file($this->publicRoot . $path)) === []
                ),
            );
            $tags = [];

            foreach ($bundles as $relativePath) {
                $version = @filemtime($this->publicRoot . $relativePath) ?: time();
                $url = url($relativePath) . "?v={$version}";

                $tags[] = $type === 'css'
                    ? "<link rel=\"preload\" href=\"{$url}\" as=\"style\">\n<link href=\"{$url}\" rel=\"stylesheet\">"
                    : '<script src="' . $url . '" defer' . CspNonce::attribute() . '></script>';
            }

            return [implode("\n", $tags), $passthrough];
        } catch (\Throwable $e) {
            logs('templates')->warning('Asset bundling failed, falling back to per-file: ' . $e->getMessage());

            return ['', []];
        }
    }

    /**
     * @param array<int, string> $expressions
     * @param 'css'|'js'          $type
     * @return array{0: array{list<string>, list<string>}, 1: list<string>} the bundles' public paths with the
     *                                                                     expressions left out, then every input file
     */
    private function buildGroup(array $expressions, string $type): array
    {
        [$files, $passthrough] = $this->partitionAssetGroup($expressions, $type);
        if ($files === []) {
            return [[[], []], []];
        }

        $bundler = new AssetBundler($this->minifyAssets, $this->publicRoot);
        $bundles = [];

        foreach ($this->chunkBySize($files) as $chunk) {
            $relativePath = $type === 'css' ? $bundler->bundleCss($chunk) : $bundler->bundleJs($chunk);
            if ($relativePath !== null) {
                $bundles[] = $relativePath;
            }
        }

        return [[$bundles, $passthrough], $files];
    }

    /**
     * Splits into contiguous chunks under bundleChunkMaxBytes, keeping order; an oversized file becomes its own chunk.
     *
     * @param array<int, string> $files absolute paths in render order
     * @return array<int, array<int, string>>
     */
    private function chunkBySize(array $files): array
    {
        $chunks = [];
        $current = [];
        $currentBytes = 0;

        foreach ($files as $file) {
            $size = (int) ( @filesize($file) ?: 0 );

            if ($current !== [] && ( $currentBytes + $size ) > $this->bundleChunkMaxBytes) {
                $chunks[] = $current;
                $current = [];
                $currentBytes = 0;
            }

            $current[] = $file;
            $currentBytes += $size;
        }

        if ($current !== []) {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Resolves each expression once for both the bundle inputs and the per-file fallback.
     *
     * @param array<int, string> $expressions
     * @param 'css'|'js'          $type
     * @return array{list<string>, list<string>} absolute local paths and remaining expressions, each in render order
     */
    private function partitionAssetGroup(array $expressions, string $type): array
    {
        $files = [];
        $passthrough = [];

        foreach ($expressions as $expression) {
            if (!is_string($expression) || $expression === '') {
                continue;
            }

            if (\Nette\Utils\Validators::isUrl($expression)) {
                $passthrough[] = $expression;

                continue;
            }

            $resolved = $this->applyAssetReplacement($expression);
            $filePath = $this->resolveFilePath($resolved);
            $extension = $this->getFileExtension($resolved, $filePath);

            if ($extension === $type && is_file($filePath)) {
                $files[] = $filePath;
            } else {
                $passthrough[] = $expression;
            }
        }

        return [$files, $passthrough];
    }
}
