<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Database\Entities\Role;

abstract class SectionProvider implements SettingsProviderInterface
{
    protected const L = 'admin-main-settings.labels.';
    protected const P = 'admin-main-settings.placeholders.';
    protected const H = 'admin-main-settings.popovers.';
    protected const E = 'admin-main-settings.examples.';
    protected const G = 'admin-main-settings.groups.';
    /** Settings rail headings. */
    protected const N = 'admin-main-settings.nav.';

    /** @var array<int, string>|null */
    private static ?array $roleNames = null;

    abstract protected function sectionId(): string;

    abstract protected function section(): SettingsSection;

    /** @return list<SettingDefinition> */
    abstract protected function definitions(): array;

    public function register(SettingsRegistry $registry): void
    {
        $registry->addSection($this->section());
        $registry->add(...$this->definitions());
    }

    /** Persisted from its config key by SettingsPersister. */
    protected function defG(string $configKey): SettingDefinition
    {
        return SettingDefinition::make($configKey)->section($this->sectionId());
    }

    /**
     * Ready-made values for a number the admin picks instead of typing. The stored
     * value (or the default) stays selectable when it is not in the list.
     *
     * @param array<int, string> $presets value => label key under options.duration
     * @param string $unit label key for a value outside the list
     * @return callable(): array<int, string>
     */
    protected function presets(string $key, array $presets, string $unit, int $default = 0): callable
    {
        return function () use ($key, $presets, $unit, $default): array {
            $label = static fn(string $name, int $n): string => (string) __('admin-main-settings.options.duration.'
            . $name, [':n' => $n, '%count%' => $n]);

            $options = [];
            foreach ($presets as $value => $name) {
                $options[$value] = $label($name, $value);
            }

            $stored = $this->stored($key);
            $current = is_numeric($stored) ? (int) $stored : $default;
            if (!isset($options[$current])) {
                $options[$current] = $label($unit, $current);
            }

            return $options;
        };
    }

    /** Stored value; null when no app is booted (a bare unit test builds sections too). */
    protected function stored(string $key): mixed
    {
        return function_exists('config') ? config($key) : null;
    }

    protected function siteName(): string
    {
        return function_exists('transConfig') ? trim(transConfig('app.name')) : '';
    }

    /** Scheme and host of the address the admin has open, '' outside a request. */
    protected function requestOrigin(): string
    {
        try {
            return rtrim((string) request()->getSchemeAndHttpHost(), '/');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * A free list of IP addresses; the admin's own address is offered in the list.
     *
     * @return array<string, mixed>
     */
    protected function ipListProps(): array
    {
        try {
            $ip = (string) request()->getClientIp();
        } catch (\Throwable) {
            $ip = '';
        }

        return [
            'source' => '',
            'custom' => true,
            'options' => $ip === ''
                ? []
                : [$ip => ['label' => $ip, 'desc' => (string) __('admin-main-settings.options.my_ip')]],
        ];
    }

    protected function makeSection(string $icon, int $order, string $rail = ''): SettingsSection
    {
        $id = $this->sectionId();

        $section = SettingsSection::make($id)
            ->label('admin-main-settings.sections.' . $id)
            ->description('admin-main-settings.sections.' . $id . '_description')
            ->icon($icon)
            ->order($order);

        return $rail === '' ? $section : $section->rail($rail);
    }

    /**
     * Role id => name, read once per request for every section that offers a role picker.
     *
     * @return array<int, string>
     */
    protected static function roleNames(): array
    {
        if (self::$roleNames === null) {
            self::$roleNames = [];
            foreach (Role::findAll() as $role) {
                self::$roleNames[(int) $role->id] = (string) $role->name;
            }
        }

        return self::$roleNames;
    }
}
