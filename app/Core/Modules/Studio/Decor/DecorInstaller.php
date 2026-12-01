<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Decor;

use Flute\Core\Modules\Studio\Fonts\FontUploader;
use Flute\Core\Modules\Studio\Fonts\FontUploadException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class DecorInstaller
{
    public const STATUS_OK = 'ok';

    public const STATUS_DEGRADED = 'degraded';

    public const STATUS_FAIL = 'fail';

    public const MAX_ASSET_BYTES = 524288;

    public const REASON_CONTRACT = 'unsupported_contract';

    public const REASON_MISSING = 'missing_file';

    public const REASON_HEAVY = 'file_too_large';

    public const REASON_FONT = 'font_rejected';

    public const REASON_EMPTY = 'no_tokens';

    private FontUploader $fonts;

    private ?string $publicRoot;

    public function __construct(?FontUploader $fonts = null, ?string $publicRoot = null)
    {
        $this->fonts = $fonts ?? new FontUploader();
        $this->publicRoot = $publicRoot === null ? null : rtrim(str_replace('\\', '/', $publicRoot), '/');
    }

    public function check(DecorPack $pack): array
    {
        $errors = [];

        if (!$pack->isSupported()) {
            $errors[] = [
                'reason' => self::REASON_CONTRACT,
                'value' => (string) $pack->contract,
            ];
        }

        if ($pack->skin === [] && $pack->decor === []) {
            $errors[] = ['reason' => self::REASON_EMPTY, 'value' => $pack->key];
        }

        $errors = array_merge($errors, $this->assets($pack), $this->fontFiles($pack));

        return [
            'key' => $pack->key,
            'version' => $pack->version,
            'contract' => $pack->contract,
            'source' => $pack->source(),
            'directory' => $pack->directory(),
            'skin' => $pack->skin,
            'decor' => $pack->decor,
            'fonts' => $pack->fonts,
            'icons' => $this->icons($pack),
            'dropped' => $pack->dropped,
            'errors' => $errors,
            'status' => $this->status($errors, $pack->dropped),
        ];
    }

    public function install(DecorPack $pack): array
    {
        $report = $this->check($pack);

        if ($report['status'] === self::STATUS_FAIL) {
            return $report;
        }

        $report['published'] = $this->publish($pack);
        $report['errors'] = array_merge($report['errors'], $this->registerFonts($pack));
        $report['status'] = $this->status($report['errors'], $report['dropped']);

        return $report;
    }

    public function publish(DecorPack $pack): int
    {
        $source = $pack->directory();
        $target = $this->target($pack);
        $copied = 0;

        foreach ($this->walk($source) as $relative) {
            $from = $source . '/' . $relative;
            $to = $target . '/' . $relative;

            if ((int) @filesize($from) > self::MAX_ASSET_BYTES) {
                continue;
            }

            if (is_file($to) && (int) @filemtime($to) >= (int) @filemtime($from)) {
                continue;
            }

            $this->directory(dirname($to));
            $this->put($to, $this->contents($from));
            $copied++;
        }

        return $copied;
    }

    public function target(DecorPack $pack): string
    {
        $root = $this->publicRoot ?? rtrim(str_replace('\\', '/', public_path(DecorPack::PUBLIC_DIRECTORY)), '/');

        return $root . '/' . $pack->slug();
    }

    private function contents(string $file): string
    {
        $raw = (string) @file_get_contents($file);

        return strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg' ? SvgSanitizer::clean($raw) : $raw;
    }

    private function walk(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $directory,
            \FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }

            if (!in_array(strtolower($file->getExtension()), DecorCss::ASSETS, true)) {
                continue;
            }

            $files[] = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($directory))), '/');
        }

        sort($files);

        return $files;
    }

    private function assets(DecorPack $pack): array
    {
        $errors = [];

        foreach ($pack->files() as $relative) {
            $path = $pack->directory() . '/' . $relative;

            if (!is_file($path)) {
                $errors[] = ['reason' => self::REASON_MISSING, 'value' => (string) $relative];

                continue;
            }

            if ((int) @filesize($path) > self::MAX_ASSET_BYTES) {
                $errors[] = ['reason' => self::REASON_HEAVY, 'value' => (string) $relative];
            }
        }

        return $errors;
    }

    private function fontFiles(DecorPack $pack): array
    {
        $errors = [];

        foreach ($pack->fonts as $font) {
            foreach ($font['files'] as $relative) {
                $path = $pack->directory() . '/' . $relative;
                $extension = strtolower(pathinfo((string) $relative, PATHINFO_EXTENSION));
                $signature = FontUploader::SIGNATURES[$extension] ?? '';

                if (!is_file($path)) {
                    continue;
                }

                if ((int) @filesize($path) > FontUploader::MAX_BYTES) {
                    $errors[] = ['reason' => self::REASON_HEAVY, 'value' => (string) $relative];

                    continue;
                }

                if ((string) @file_get_contents($path, false, null, 0, 4) !== $signature) {
                    $errors[] = ['reason' => self::REASON_FONT, 'value' => (string) $relative];
                }
            }
        }

        return $errors;
    }

    private function registerFonts(DecorPack $pack): array
    {
        $errors = [];

        foreach ($pack->fonts as $font) {
            foreach ($font['files'] as $relative) {
                $path = $pack->directory() . '/' . $relative;

                if (!is_file($path)) {
                    continue;
                }

                try {
                    $this->fonts->upload(
                        new UploadedFile($path, basename((string) $relative), null, null, true),
                        (string) $font['family'],
                        (string) $font['weight'],
                        (string) $font['style'],
                    );
                } catch (FontUploadException $exception) {
                    $errors[] = [
                        'reason' => self::REASON_FONT,
                        'value' => (string) $relative,
                        'note' => $exception->getMessage(),
                    ];
                }
            }
        }

        return $errors;
    }

    private function icons(DecorPack $pack): array
    {
        $directory = $pack->iconDirectory();

        if ($directory === null) {
            return [];
        }

        $icons = [];

        foreach (glob($pack->directory() . '/' . $directory . '/*.svg') ?: [] as $file) {
            $icons[] = basename((string) $file, '.svg');
        }

        sort($icons);

        return $icons;
    }

    private function status(array $errors, array $dropped): string
    {
        if ($errors !== []) {
            return self::STATUS_FAIL;
        }

        return $dropped === [] ? self::STATUS_OK : self::STATUS_DEGRADED;
    }

    private function directory(string $path): string
    {
        if (!is_dir($path) && !mkdir($path, 0o775, true) && !is_dir($path)) {
            throw new \RuntimeException("Unable to create the decor directory '{$path}'.");
        }

        return $path;
    }

    private function put(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write the decor asset '{$path}'.");
        }
    }
}
