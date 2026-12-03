<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class FontUploader
{
    public const MAX_BYTES = 2097152;

    public const MAX_FACES = 8;

    public const SIGNATURES = ['woff2' => 'wOF2', 'woff' => 'wOFF'];

    public const CONVERTIBLE = ['ttf', 'otf', 'ttc', 'eot'];

    public const RESERVED = [
        'inherit',
        'initial',
        'unset',
        'revert',
        'none',
        'sans-serif',
        'serif',
        'monospace',
        'cursive',
        'fantasy',
        'system-ui',
        'ui-sans-serif',
        'ui-serif',
        'ui-monospace',
        'math',
        'emoji',
    ];

    private FontRegistry $registry;

    public function __construct(?FontRegistry $registry = null)
    {
        $this->registry = $registry ?? new FontRegistry();
    }

    public function upload(UploadedFile $file, string $family, string $weight = '400', string $style = 'normal'): array
    {
        $family = FontRegistry::sanitizeFamily($family);
        $slug = FontRegistry::slug($family);
        $weight = $this->weight($weight);
        $style = $this->style($style);
        $this->assertSize($file);
        $format = $this->format($file);
        $this->assertNameIsFree($family, $slug);

        $name = $weight . '-' . $style . '.' . $format;
        $faces = $this->merge($this->faces($slug), ['weight' => $weight, 'style' => $style, 'file' => $name]);

        return $this->store($slug, $family, $faces, $file->getPathname(), $name);
    }

    public function remove(string $slug): bool
    {
        $slug = FontRegistry::slug($slug);
        $family = $slug === '' ? null : $this->registry->get($slug);

        if ($family === null || $family['source'] !== FontRegistry::SOURCE_USER) {
            return false;
        }

        foreach ([$this->registry->userDirectory(), $this->registry->publicDirectory()] as $root) {
            $this->purge($root . '/' . $slug);
        }

        $this->registry->forget();

        return true;
    }

    private function store(string $slug, string $family, array $faces, string $source, string $name): array
    {
        $stored = $this->directory($this->registry->userDirectory() . '/' . $slug);
        $published = $this->directory($this->registry->publicDirectory() . '/' . $slug);
        $meta = ['slug' => $slug, 'family' => $family, 'faces' => array_values($faces)];

        $this->put($stored . '/' . $name, (string) file_get_contents($source));
        $this->put($published . '/' . $name, (string) file_get_contents($source));
        $this->put(
            $stored . '/' . FontRegistry::META,
            (string) json_encode(
                $meta,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
        );

        $this->registry->forget();

        return $this->registry->get($slug) ?? $meta;
    }

    private function faces(string $slug): array
    {
        $meta = @file_get_contents($this->registry->userDirectory() . '/' . $slug . '/' . FontRegistry::META);
        $data = $meta === false ? null : json_decode($meta, true);
        $faces = [];

        foreach (is_array($data['faces'] ?? null) ? $data['faces'] : [] as $face) {
            if (is_array($face) && is_string($face['file'] ?? null)) {
                $faces[basename(str_replace('\\', '/', $face['file']))] = [
                    'weight' => (string) ( $face['weight'] ?? '400' ),
                    'style' => (string) ( $face['style'] ?? 'normal' ),
                    'file' => basename(str_replace('\\', '/', $face['file'])),
                ];
            }
        }

        return $faces;
    }

    private function merge(array $faces, array $face): array
    {
        $faces[(string) $face['file']] = $face;

        if (count($faces) > self::MAX_FACES) {
            throw new FontUploadException(
                FontUploadException::REASON_FACES,
                'A font family can hold at most ' . self::MAX_FACES . ' faces. Remove one before adding another.',
            );
        }

        return $faces;
    }

    private function format(UploadedFile $file): string
    {
        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (in_array($extension, self::CONVERTIBLE, true)) {
            throw new FontUploadException(
                FontUploadException::REASON_CONVERT,
                strtoupper($extension)
                . ' fonts are not accepted: they are several times heavier than WOFF2. '
                . 'Convert the file to WOFF2 (for example at fonts.google.com or with fonttools) and upload it again.',
            );
        }

        if (!isset(self::SIGNATURES[$extension])) {
            throw new FontUploadException(
                FontUploadException::REASON_FORMAT,
                'Only WOFF2 (recommended) and WOFF font files can be uploaded.',
            );
        }

        $this->assertSignature($file, $extension);

        return $extension;
    }

    private function assertSignature(UploadedFile $file, string $extension): void
    {
        $handle = @fopen($file->getPathname(), 'rb');
        $head = $handle === false ? '' : (string) fread($handle, 4);

        if ($handle !== false) {
            fclose($handle);
        }

        if ($head !== self::SIGNATURES[$extension]) {
            throw new FontUploadException(
                FontUploadException::REASON_SIGNATURE,
                'The file contents are not a '
                . strtoupper($extension)
                . ' font. '
                . 'Renaming another file to .'
                . $extension
                . ' does not convert it.',
            );
        }
    }

    private function assertSize(UploadedFile $file): void
    {
        $size = (int) @filesize($file->getPathname());

        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new FontUploadException(
                FontUploadException::REASON_SIZE,
                'A font file must be between 1 byte and ' . (int) ( self::MAX_BYTES / 1024 ) . ' KB.',
            );
        }
    }

    private function assertNameIsFree(string $family, string $slug): void
    {
        if ($family === '' || $slug === '') {
            throw new FontUploadException(
                FontUploadException::REASON_NAME,
                'A font family name may contain letters, digits, spaces and hyphens only.',
            );
        }

        if (in_array(strtolower($family), self::RESERVED, true)) {
            throw new FontUploadException(
                FontUploadException::REASON_TAKEN,
                "'{$family}' is a reserved CSS font name. Pick another name.",
            );
        }

        foreach ($this->registry->all() as $known) {
            $sameName = strcasecmp((string) $known['family'], $family) === 0 || $known['slug'] === $slug;

            if ($sameName && $known['source'] !== FontRegistry::SOURCE_USER) {
                throw new FontUploadException(
                    FontUploadException::REASON_TAKEN,
                    "The name '{$family}' is already used by a font of the site. Pick another name.",
                );
            }
        }
    }

    private function weight(string $weight): string
    {
        $weight = ['normal' => '400', 'bold' => '700'][strtolower(trim($weight))] ?? trim($weight);

        return in_array($weight, FontRegistry::WEIGHTS, true) ? $weight : '400';
    }

    private function style(string $style): string
    {
        $style = strtolower(trim($style));

        return in_array($style, FontRegistry::STYLES, true) ? $style : 'normal';
    }

    private function directory(string $path): string
    {
        if (!is_dir($path) && !mkdir($path, 0o775, true) && !is_dir($path)) {
            throw new FontUploadException(
                FontUploadException::REASON_WRITE,
                "Unable to create the font directory '{$path}'.",
            );
        }

        return $path;
    }

    private function put(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new FontUploadException(
                FontUploadException::REASON_WRITE,
                "Unable to write the font file '{$path}'.",
            );
        }
    }

    private function purge(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
