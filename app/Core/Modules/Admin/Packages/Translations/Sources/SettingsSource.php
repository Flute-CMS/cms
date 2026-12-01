<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Localization\TranslatableText;
use Flute\Core\Services\ConfigurationService;
use InvalidArgumentException;

/**
 * Every `translatable()` setting — core ones and any a module registers — with
 * the same section gate as the settings screen.
 */
final class SettingsSource implements TranslatableSource
{
    public function key(): string
    {
        return 'settings';
    }

    public function label(): string
    {
        return __('admin-translations.sources.settings');
    }

    public function permission(): string
    {
        return 'admin.system';
    }

    public function texts(): iterable
    {
        foreach ($this->definitions() as $definition) {
            $section = $this->registry()->section($definition->section);

            yield new TranslatableText(
                $definition->key,
                __($definition->label),
                LocaleText::configMap($definition->key),
                $definition->control === 'richtext' ? 'html' : 'text',
                $section !== null
                    ? SettingsPlacement::urlFor($section)
                    : (string) url('/admin/main-settings') . '#' . rawurlencode($definition->section),
                detail: $section !== null ? __($section->label) : null,
            );
        }
    }

    public function write(string $id, array $map): void
    {
        if (!isset($this->definitions()[$id])) {
            throw new InvalidArgumentException('Unknown setting ' . $id);
        }

        LocaleText::configStore($id, $map);
        /** @var ConfigurationService $config */
        $config = config();
        $config->save();
    }

    private function registry(): SettingsRegistry
    {
        /** @var SettingsRegistry */
        return app(SettingsRegistry::class);
    }

    /** @return array<string, SettingDefinition> */
    private function definitions(): array
    {
        $boss = user()->can('admin.boss');
        $out = [];

        foreach ($this->registry()->all() as $definition) {
            if (
                $definition instanceof SettingDefinition
                && $definition->translatable
                && ( $boss || !in_array($definition->section, SettingsPage::BOSS_SECTIONS, true) )
            ) {
                $out[$definition->key] = $definition;
            }
        }

        return $out;
    }
}
