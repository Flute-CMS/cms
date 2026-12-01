<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

final class SettingsRegistry
{
    /** @var array<string, SettingsSection> */
    private array $sections = [];

    /** @var list<SettingDefinition> */
    private array $definitions = [];

    public function addSection(SettingsSection $section): self
    {
        $this->sections[$section->id] = $section;

        return $this;
    }

    public function add(SettingDefinition ...$definitions): self
    {
        foreach ($definitions as $definition) {
            $this->definitions[] = $definition;
        }

        return $this;
    }

    public function register(SettingDefinition ...$definitions): self
    {
        return $this->add(...$definitions);
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /** First definition registered under this key, across all sections. */
    public function get(string $key): ?SettingDefinition
    {
        foreach ($this->definitions as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        return null;
    }

    /** @return list<SettingDefinition> in registration order */
    public function all(): array
    {
        return $this->definitions;
    }

    /** @return list<SettingsSection> ordered by `order`, then registration */
    public function sections(): array
    {
        $sections = array_values($this->sections);
        usort($sections, static fn(SettingsSection $a, SettingsSection $b): int => $a->order <=> $b->order);

        return $sections;
    }

    public function section(string $id): ?SettingsSection
    {
        return $this->sections[$id] ?? null;
    }

    /** @return list<SettingDefinition> in registration order */
    public function definitionsFor(string $sectionId): array
    {
        return array_values(array_filter(
            $this->definitions,
            static fn(SettingDefinition $definition): bool => $definition->section === $sectionId,
        ));
    }
}
