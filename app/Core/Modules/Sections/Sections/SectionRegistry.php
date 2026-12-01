<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

final class SectionRegistry
{
    /** @var array<string, class-string<Section>> */
    private array $sections = [];

    /** @var array<string, true> keys registered without loading their class, checked when one is read */
    private array $unchecked = [];

    /** @param class-string<Section> $sectionClass */
    public function register(string $sectionClass): void
    {
        if (!is_subclass_of($sectionClass, Section::class)) {
            throw new \InvalidArgumentException("{$sectionClass} is not a Section");
        }

        $key = $sectionClass::key();
        if (isset($this->sections[$key])) {
            throw new \InvalidArgumentException("Section key '{$key}' is already registered");
        }

        $this->sections[$key] = $sectionClass;
    }

    /**
     * The class is loaded, and checked to be the section the key names, only when a page or the palette reads it.
     *
     * @param class-string<Section> $sectionClass
     */
    public function lazy(string $key, string $sectionClass): void
    {
        if (isset($this->sections[$key])) {
            throw new \InvalidArgumentException("Section key '{$key}' is already registered");
        }

        $this->sections[$key] = $sectionClass;
        $this->unchecked[$key] = true;
    }

    private function check(string $key): void
    {
        if (!isset($this->unchecked[$key])) {
            return;
        }

        unset($this->unchecked[$key]);
        $class = $this->sections[$key];

        if (!is_subclass_of($class, Section::class) || $class::key() !== $key) {
            unset($this->sections[$key]);

            if (function_exists('logs')) {
                logs()->error("{$class} is not the section '{$key}' it was registered as");
            }
        }
    }

    public function has(string $key): bool
    {
        $this->check($key);

        return isset($this->sections[$key]);
    }

    /** @return class-string<Section>|null */
    public function get(string $key): ?string
    {
        $this->check($key);

        return $this->sections[$key] ?? null;
    }

    /** @return array<string, class-string<Section>> */
    public function all(): array
    {
        array_map($this->check(...), array_keys($this->unchecked));

        return $this->sections;
    }
}
