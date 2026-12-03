<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Presets;

use Flute\Core\Modules\Studio\Skin\SkinSchema;

final class Preset
{
    public const KEY_PATTERN = '/^[a-z0-9]+(?:[.\-][a-z0-9]+)*$/';

    public const VERSION_PATTERN = '/^\d+\.\d+\.\d+$/';

    public const SOURCE_THEME = 'theme';

    public const SOURCE_USER = 'user';

    private function __construct(
        public readonly string $key,
        public readonly string $version,
        public readonly string $label,
        public readonly array $values,
        public readonly array $meta,
    ) {
    }

    public static function fromArray(array $data, array $meta = []): self
    {
        $key = self::text($data['key'] ?? null);

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Preset key '{$key}' is not a lowercase dotted identifier.");
        }

        $version = self::text($data['version'] ?? null);

        if (preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw new \InvalidArgumentException("Preset '{$key}' declares a non-semver version '{$version}'.");
        }

        $label = self::text($data['label'] ?? null);
        $validated = SkinSchema::validate(is_array($data['values'] ?? null) ? $data['values'] : []);

        $meta = array_merge(is_array($data['meta'] ?? null) ? $data['meta'] : [], $meta);

        if ($validated['dropped'] !== []) {
            $meta['dropped'] = $validated['dropped'];
        }

        return new self($key, $version, $label === '' ? $key : $label, $validated['values'], $meta);
    }

    public function value(string $token): array|string|null
    {
        return $this->values[$token] ?? null;
    }

    public function source(): string
    {
        $source = $this->meta['source'] ?? null;

        return $source === self::SOURCE_USER ? self::SOURCE_USER : self::SOURCE_THEME;
    }

    public function isUserDefined(): bool
    {
        return $this->source() === self::SOURCE_USER;
    }

    public function dropped(): array
    {
        return is_array($this->meta['dropped'] ?? null) ? $this->meta['dropped'] : [];
    }

    public function base(): array
    {
        return ['preset' => $this->key, 'version' => $this->version];
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'version' => $this->version,
            'label' => $this->label,
            'values' => $this->values,
            'meta' => $this->meta,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
