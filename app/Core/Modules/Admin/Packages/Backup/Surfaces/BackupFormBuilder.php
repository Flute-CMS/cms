<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Surfaces;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Theme\ThemeManager;

/**
 * One target select (what to back up); the module / theme select appears only
 * for the single-module / single-theme target.
 */
final class BackupFormBuilder
{
    public const FORM_ID = 'backup-create-form';

    public static function build(string $action, BackupService $service): Component
    {
        $targets = [];
        foreach (['full', 'cms', 'modules', 'themes', 'module', 'theme'] as $target) {
            $targets[$target] = __('admin-backup.targets.' . $target);
        }

        $modules = self::moduleOptions($service);
        $themes = self::themeOptions($service);
        $activeTheme = app(ThemeManager::class)->getCurrentTheme();

        $targetField = Select::make('target', __('admin-backup.fields.target.label'))
            ->options($targets)
            ->help(__('admin-backup.fields.target.help'))
            ->default('full')
            ->required();

        $moduleField = Select::make('moduleKey', __('admin-backup.fields.module.label'))
            ->options($modules)
            ->prop('allowEmpty', false)
            ->default((string) ( array_key_first($modules) ?? '' ));

        $themeField = Select::make('themeKey', __('admin-backup.fields.theme.label'))
            ->options($themes)
            ->prop('allowEmpty', false)
            ->default(isset($themes[$activeTheme]) ? $activeTheme : (string) ( array_key_first($themes) ?? '' ));

        $submitButton = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => 'admin-backup.actions.create',
        ]);

        return Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields([
                $targetField,
                Component::make('when', self::FORM_ID . '-module')
                    ->props(['field' => 'target', 'value' => 'module'])
                    ->child($moduleField),
                Component::make('when', self::FORM_ID . '-theme')
                    ->props(['field' => 'target', 'value' => 'theme'])
                    ->child($themeField),
                $submitButton,
            ])
            ->rules([
                'target' => ['required'],
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function moduleOptions(BackupService $service): array
    {
        $options = [];

        foreach ($service->getAvailableModules() as $module) {
            $key = (string) ( $module->key ?? '' );
            if ($key === '') {
                continue;
            }
            $name = isset($module->name) ? __((string) $module->name) : $key;
            $options[$key] = $name;
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function themeOptions(BackupService $service): array
    {
        $options = [];

        foreach ($service->getAvailableThemes() as $theme) {
            $key = (string) ( $theme['key'] ?? '' );
            if ($key === '') {
                continue;
            }
            $options[$key] = (string) ( $theme['name'] ?? $key );
        }

        return $options;
    }
}
