<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Pages;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Modules\Pages\ModuleViewPage;
use Flute\Admin\Packages\Modules\Support\ModuleResolver;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Shell\ModuleNav;

/**
 * One module's own settings page (/admin/modules/{key}/settings), drawn and saved like the site settings.
 */
final class ModuleSettingsPage extends SettingsPage
{
    public function title(): ?string
    {
        return 'admin-main-settings.module.title';
    }

    public function permission(): string|array|null
    {
        return null;
    }

    public function exists(PageContext $ctx): bool
    {
        return SettingsPlacement::hasPage($this->key($ctx));
    }

    /** Whoever may edit one of the module's sections; nothing else. */
    public function authorize(PageContext $ctx): bool
    {
        return $this->sections($ctx, app(SettingsRegistry::class)) !== [];
    }

    protected function sections(PageContext $ctx, SettingsRegistry $registry): array
    {
        return SettingsPlacement::moduleSections($registry, $this->key($ctx), $ctx);
    }

    protected function path(PageContext $ctx): string
    {
        return SettingsPlacement::modulePath($this->key($ctx));
    }

    protected function header(PageContext $ctx): Component
    {
        $module = ModuleResolver::resolve($this->key($ctx));
        $sections = $this->sections($ctx, app(SettingsRegistry::class));
        // One section has no rail: the header names it in the admin's language.
        $only = count($sections) === 1 ? $sections[0] : null;

        return Component::make('page-header', 'settings-header')->props([
            'title' => $only !== null ? $only->label : $module?->title() ?? $this->key($ctx),
            'description' =>
                $only !== null && $only->description !== ''
                    ? $only->description
                    : 'admin-main-settings.module.description',
            // The module's own mark: its one section's icon, else the icon of its sidebar entry.
            'icon' =>
                $only !== null && $only->icon !== ''
                    ? $only->icon
                    : (
                        isset(ModuleNav::contributions()[$this->key($ctx)])
                            ? ModuleNav::contributions()[$this->key($ctx)][0]->icon
                            : 'sl.linear.settings'
                    ),
            // A module with sidebar screens reaches its settings as their last tab, not from the module card.
            'back' => $ctx->can('admin.boss') && !isset(ModuleNav::contributions()[$this->key($ctx)])
                ? ['label' => 'admin-main-settings.module.back', 'href' => ModuleViewPage::url($this->key($ctx))]
                : null,
        ]);
    }

    private function key(PageContext $ctx): string
    {
        return (string) $ctx->routeParam('key', '');
    }
}
