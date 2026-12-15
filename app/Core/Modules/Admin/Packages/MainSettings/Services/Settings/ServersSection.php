<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Which connect address a visitor gets when a server has spare addresses (config/servers.php).
 */
final class ServersSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'servers';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.server', 73)
            ->navGroup(self::N . 'features')
            ->docs(self::G . 'servers_connect', 'site/settings-features#servers');
    }

    protected function definitions(): array
    {
        return [
            $this->number('connect_auto_hours', 12, 1, 720),
            $this->number('connect_own_days', 30, 1, 365),
            $this->number('connect_check_ms', 2500, 500, 10000),
        ];
    }

    private function number(string $key, int $default, int $min, int $max): SettingDefinition
    {
        return $this
            ->defG('servers.' . $key)
            ->input('servers_' . $key)
            ->group(self::G . 'servers_connect')
            ->control('number')
            ->props(['min' => $min, 'max' => $max, 'step' => 1])
            ->label(self::L . 'servers_' . $key)
            ->help(self::H . 'servers_' . $key)
            ->default((string) $default);
    }
}
