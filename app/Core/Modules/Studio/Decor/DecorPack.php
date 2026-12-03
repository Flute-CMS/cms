<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Decor;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Skin\SkinSchema;

final class DecorPack
{
    public const MANIFEST = 'decor.json';

    public const KEY_PATTERN = '/^[a-z0-9]+(?:[.\-][a-z0-9]+)*$/';

    public const VERSION_PATTERN = '/^\d+\.\d+\.\d+$/';

    public const CONTRACTS = [1];

    public const PUBLIC_DIRECTORY = 'assets/decor';

    public const SOURCE_THEME = 'theme';

    public const SOURCE_USER = 'user';

    public const REASON_UNKNOWN_TOKEN = 'unknown_token';

    public const REASON_INVALID_VALUE = 'invalid_value';

    public const REASON_CONTRACT = 'contract';

    public const REASON_FONT = 'font';

    public const SKIN_TOKENS = [
        'shape',
        'radius.scale',
        'surface.style',
        'elevation',
        'density',
        'type.scale',
        'font.body',
        'font.display',
        'motion',
        'motion.speed',
    ];

    public const FONT_TOKENS = ['font.body', 'font.display'];

    public const FONT_FORMATS = ['woff2', 'woff'];

    private function __construct(
        public readonly string $key,
        public readonly string $version,
        public readonly int $contract,
        public readonly string $label,
        public readonly array $skin,
        public readonly array $decor,
        public readonly array $fonts,
        public readonly array $dropped,
        public readonly array $meta,
    ) {
    }

    public static function fromArray(array $data, array $meta): self
    {
        $key = self::text($data['key'] ?? null);

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Decor pack key '{$key}' is not a lowercase dotted identifier.");
        }

        $version = self::text($data['version'] ?? null);

        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new \InvalidArgumentException("Decor pack '{$key}' declares a non-semver version '{$version}'.");
        }

        $meta = array_merge($meta, [
            'slug' => self::slugOf($key),
            'description' => self::text($data['description'] ?? null),
            'author' => self::text($data['author'] ?? null),
            'icons' => self::relative(self::text($data['icons'] ?? null)),
            'preview' => self::relative(self::text($data['preview'] ?? null)),
            'requires' => is_array($data['requires'] ?? null) ? $data['requires'] : [],
        ]);

        $directory = self::text($meta['directory'] ?? null);
        $baseUrl = '/' . self::PUBLIC_DIRECTORY . '/' . $meta['slug'];
        $dropped = [];
        $fonts = self::fonts(is_array($data['fonts'] ?? null) ? $data['fonts'] : [], $directory, $dropped);
        $contract = is_int($data['contract'] ?? null) ? (int) $data['contract'] : 0;

        if (!in_array($contract, self::CONTRACTS, true)) {
            $dropped[] = ['key' => 'contract', 'reason' => self::REASON_CONTRACT, 'value' => (string) $contract];
        }

        [$skin, $decor] = self::tokens(
            is_array($data['tokens'] ?? null) ? $data['tokens'] : [],
            $fonts,
            $directory,
            $baseUrl,
            $dropped,
        );

        $label = self::text($data['label'] ?? null);

        return new self(
            $key,
            $version,
            $contract,
            $label === '' ? $key : $label,
            $skin,
            $decor,
            $fonts,
            $dropped,
            $meta,
        );
    }

    public function isSupported(): bool
    {
        return in_array($this->contract, self::CONTRACTS, true);
    }

    public function base(): array
    {
        return ['pack' => $this->key, 'version' => $this->version];
    }

    public function slug(): string
    {
        return (string) ( $this->meta['slug'] ?? self::slugOf($this->key) );
    }

    public function name(): string
    {
        return (string) ( $this->meta['name'] ?? $this->slug() );
    }

    public function source(): string
    {
        return ( $this->meta['source'] ?? null ) === self::SOURCE_USER ? self::SOURCE_USER : self::SOURCE_THEME;
    }

    public function directory(): string
    {
        return (string) ( $this->meta['directory'] ?? '' );
    }

    public function baseUrl(): string
    {
        return '/' . self::PUBLIC_DIRECTORY . '/' . $this->slug();
    }

    public function description(): string
    {
        return (string) ( $this->meta['description'] ?? '' );
    }

    public function preview(): ?string
    {
        $preview = $this->meta['preview'] ?? null;

        return is_string($preview) && $preview !== '' ? $this->baseUrl() . '/' . $preview : null;
    }

    public function iconDirectory(): ?string
    {
        $icons = $this->meta['icons'] ?? null;

        return is_string($icons) && $icons !== '' ? rtrim($icons, '/') : null;
    }

    public function locks(): array
    {
        return array_key_exists('shape', $this->skin) ? ['radius'] : [];
    }

    public function files(): array
    {
        $files = [];

        foreach (DecorCss::assets($this->decor) as $url) {
            $files[] = substr((string) $url, strlen($this->baseUrl()) + 1);
        }

        foreach ($this->fonts as $font) {
            foreach ($font['files'] as $file) {
                $files[] = (string) $file;
            }
        }

        $preview = $this->meta['preview'] ?? null;

        if (is_string($preview) && $preview !== '') {
            $files[] = $preview;
        }

        return array_values(array_unique($files));
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'version' => $this->version,
            'contract' => $this->contract,
            'label' => $this->label,
            'skin' => $this->skin,
            'decor' => $this->decor,
            'fonts' => $this->fonts,
            'dropped' => $this->dropped,
        ];
    }

    public static function slugOf(string $key): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($key)) ?? '';

        return trim($slug, '-');
    }

    private static function tokens(
        array $tokens,
        array $fonts,
        string $directory,
        string $baseUrl,
        array &$dropped,
    ): array {
        $skin = [];
        $decor = [];
        $map = self::skinMap();

        foreach ($tokens as $rawProperty => $value) {
            $property = (string) $rawProperty;

            if (isset($map[$property])) {
                $skin = self::skinToken($map[$property], $value, $fonts, $skin, $dropped);

                continue;
            }

            if (!DecorCss::has($property)) {
                $dropped[] = ['key' => $property, 'reason' => self::REASON_UNKNOWN_TOKEN];

                continue;
            }

            $safe = DecorCss::sanitize($property, $value, $directory, $baseUrl);

            if ($safe === null) {
                $dropped[] = ['key' => $property, 'reason' => self::REASON_INVALID_VALUE];

                continue;
            }

            $decor[$property] = $safe;
        }

        return [$skin, $decor];
    }

    private static function skinToken(string $token, mixed $value, array $fonts, array $skin, array &$dropped): array
    {
        if (in_array($token, self::FONT_TOKENS, true) && is_string($value)) {
            $value = self::fontStack($value, $fonts);
        }

        $validated = SkinSchema::validate([$token => $value]);

        if ($validated['values'] === []) {
            $dropped[] = ['key' => SkinSchema::cssProperty($token), 'reason' => self::REASON_INVALID_VALUE];

            return $skin;
        }

        return array_replace($skin, $validated['values']);
    }

    private static function fontStack(string $value, array $fonts): string
    {
        foreach ($fonts as $font) {
            if (strcasecmp((string) $font['family'], trim($value)) === 0) {
                return FontRegistry::stack((string) $font['family']);
            }
        }

        return $value;
    }

    private static function skinMap(): array
    {
        $map = [];

        foreach (self::SKIN_TOKENS as $token) {
            $map[SkinSchema::cssProperty($token)] = $token;
        }

        return $map;
    }

    private static function fonts(array $entries, string $directory, array &$dropped): array
    {
        $fonts = [];

        foreach ($entries as $entry) {
            $family = is_array($entry) ? FontRegistry::sanitizeFamily(self::text($entry['family'] ?? null)) : '';

            if ($family === '') {
                $dropped[] = ['key' => 'fonts', 'reason' => self::REASON_FONT];

                continue;
            }

            $files = self::fontFiles(is_array($entry['files'] ?? null) ? $entry['files'] : [], $directory, $dropped);

            if ($files === []) {
                continue;
            }

            $fonts[] = [
                'family' => $family,
                'files' => $files,
                'weight' => self::text($entry['weight'] ?? null) ?: '400',
                'style' => self::text($entry['style'] ?? null) === 'italic' ? 'italic' : 'normal',
            ];
        }

        return $fonts;
    }

    private static function fontFiles(array $entries, string $directory, array &$dropped): array
    {
        $files = [];

        foreach ($entries as $entry) {
            $file = self::relative(self::text($entry));
            $extension = $file === null ? '' : strtolower(pathinfo($file, PATHINFO_EXTENSION));

            if ($file === null || !in_array($extension, self::FONT_FORMATS, true)) {
                $dropped[] = ['key' => 'fonts', 'reason' => self::REASON_FONT, 'value' => self::text($entry)];

                continue;
            }

            $files[] = $file;
        }

        return $files;
    }

    private static function relative(string $path): ?string
    {
        $path = trim($path, '/');

        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        return preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]*$#', $path) === 1 ? $path : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
