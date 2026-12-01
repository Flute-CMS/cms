<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Cosmetics: avatar frames and profile effects, on site-wide, equippable by a set of roles (empty = everyone).
 */
final class CosmeticsSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'cosmetics';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.crown-minimalistic', 75)->navGroup(self::N . 'features');
    }

    protected function definitions(): array
    {
        $roleOptions = $this->roleChoices();

        return [
            $this
                ->defG('cosmetics.frames_enabled')
                ->input('frames_enabled')
                ->group(self::G . 'cosmetics')
                ->control('switch')
                ->label(self::L . 'cosmetics_frames_enabled')
                ->help(self::H . 'cosmetics_frames_enabled')
                ->default(true),
            $this
                ->defG('cosmetics.effects_enabled')
                ->input('effects_enabled')
                ->group(self::G . 'cosmetics')
                ->control('switch')
                ->label(self::L . 'cosmetics_effects_enabled')
                ->help(self::H . 'cosmetics_effects_enabled')
                ->default(true),
            $this
                ->defG('cosmetics.colors_enabled')
                ->input('colors_enabled')
                ->group(self::G . 'cosmetics')
                ->control('switch')
                ->label(self::L . 'cosmetics_colors_enabled')
                ->help(self::H . 'cosmetics_colors_enabled')
                ->default(true),
            $this
                ->defG('cosmetics.allowed_roles')
                ->input('allowed_roles')
                ->group(self::G . 'cosmetics_access')
                ->within('frames_enabled,effects_enabled,colors_enabled')
                ->control('multiselect')
                ->options($roleOptions)
                ->props(['source' => 'roles'])
                ->label(self::L . 'cosmetics_allowed_roles')
                ->help(self::H . 'cosmetics_allowed_roles')
                ->default([]),
        ];
    }

    /**
     * Plain id => name map; the coloured row is drawn by the roles option view, not built here.
     *
     * @return array<int, string>
     */
    private function roleChoices(): array
    {
        return self::roleNames();
    }
}
