<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

final class ModuleBlocks
{
    private const KEY_PATTERN = '/^[a-z0-9]+\.[a-z0-9-]+$/';

    private static array $blocks = [];

    public static function register(string $key, string $class, ?SectionRegistry $registry = null): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Invalid module block key '{$key}' (expected 'owner.name')");
        }
        if (!is_subclass_of($class, Section::class)) {
            throw new \InvalidArgumentException("{$class} is not a Section");
        }
        if ($class::key() !== $key) {
            throw new \InvalidArgumentException("Module block '{$key}' does not match {$class}::key()");
        }

        self::$blocks[$key] = $class;
        ( $registry ?? app(SectionRegistry::class) )->register($class);
    }

    /**
     * Registers by key alone, the class stays unloaded until the block is read. A key already taken is left as it is.
     *
     * @param class-string<Section> $class
     */
    public static function lazy(string $key, string $class, ?SectionRegistry $registry = null): void
    {
        if (isset(self::$blocks[$key])) {
            return;
        }
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException("Invalid module block key '{$key}' (expected 'owner.name')");
        }

        self::$blocks[$key] = $class;
        ( $registry ?? app(SectionRegistry::class) )->lazy($key, $class);
    }

    public static function has(string $key): bool
    {
        return isset(self::$blocks[$key]);
    }

    public static function all(): array
    {
        return self::$blocks;
    }

    public static function of(string $owner): array
    {
        $out = [];

        foreach (self::$blocks as $key => $class) {
            if (self::ownerOf((string) $key) === $owner) {
                $out[(string) $key] = $class;
            }
        }

        return $out;
    }

    public static function ownerOf(string $key): string
    {
        return (string) strstr($key, '.', true);
    }
}
