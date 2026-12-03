<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Presets;

use Flute\Core\Modules\Sections\Recipe\RecipeSchema;

final class BlockPreset
{
    public const SOURCE_THEME = Preset::SOURCE_THEME;

    public const SOURCE_USER = Preset::SOURCE_USER;

    public const TYPE_PATTERN = '/^[a-z0-9]+(?:[.\/-][a-z0-9]+)*$/';

    public const MAX_SETTINGS = 40;

    private function __construct(
        public readonly string $key,
        public readonly string $version,
        public readonly string $type,
        public readonly string $label,
        public readonly array $values,
        public readonly array $settings,
        public readonly array $meta,
    ) {
    }

    public static function fromArray(array $data, array $meta = []): self
    {
        $stamp = RecipeSchema::preset($data);
        $key = $stamp === null ? self::text($data['key'] ?? null) : $stamp['key'];

        if ($stamp === null) {
            throw new \InvalidArgumentException("Block preset key '{$key}' is not a lowercase dotted identifier.");
        }

        $version = self::text($data['version'] ?? null);

        if (preg_match(Preset::VERSION_PATTERN, $version) !== 1) {
            throw new \InvalidArgumentException("Block preset '{$key}' declares a non-semver version '{$version}'.");
        }

        $type = self::text($data['type'] ?? null);

        if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
            throw new \InvalidArgumentException("Block preset '{$key}' declares an unusable block type '{$type}'.");
        }

        $values = RecipeSchema::overrides(array_filter(
            [
                RecipeSchema::LAYOUT => $data[RecipeSchema::LAYOUT] ?? null,
                RecipeSchema::STYLE => $data[RecipeSchema::STYLE] ?? null,
            ],
            is_array(...),
        ));

        if ($values === []) {
            throw new \InvalidArgumentException("Block preset '{$key}' carries no known axis.");
        }

        $label = self::text($data['label'] ?? null);
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];

        if (count($settings) > self::MAX_SETTINGS) {
            throw new \InvalidArgumentException("Block preset '{$key}' carries too many settings.");
        }

        return new self(
            $key,
            $version,
            $type,
            $label === '' ? $key : $label,
            $values,
            $settings,
            array_merge(is_array($data['meta'] ?? null) ? $data['meta'] : [], $meta),
        );
    }

    public function base(): array
    {
        return ['key' => $this->key, 'version' => $this->version];
    }

    public function flat(): array
    {
        return RecipeSchema::flatten($this->values);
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

    public function toArray(): array
    {
        $out =
            [
                'key' => $this->key,
                'version' => $this->version,
                'type' => $this->type,
                'label' => $this->label,
            ] + $this->values;

        return $this->settings === [] ? $out : $out + ['settings' => $this->settings];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
