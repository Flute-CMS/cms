<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Admin\UI\Form\Fields\Color;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Database\Entities\Role;

/**
 * Display tab fields (colour, icon, show-as-icon, Discord role) for the role pane's one form.
 */
final class RoleFormFactory
{
    public function displayHtml(Role $role): string
    {
        $fields = [
            Component::make('grid', 'role-display-look')
                ->props(['columns' => 2])
                ->children([
                    Color::make('color', __('admin-roles.fields.color.label'))->value($role->color ?? ''),
                    Icon::make('icon', __('admin-roles.fields.icon.label'))->value($role->icon ?? ''),
                ]),
            SwitchField::make('show_icon', __('admin-roles.fields.show_icon.label'))
                ->help(__('admin-roles.fields.show_icon.help'))
                ->value($role->showIcon),
        ];

        $writer = new RoleWriter();
        if ($writer->discordAvailable()) {
            // Free entry stays: the id is still accepted while the bot is not set up or Discord is away.
            $fields[] = Picker::make('discord_role_id', __('admin-roles.fields.discord_role_id.label'))
                ->source('discord-roles')
                ->single()
                ->allowCustom()
                ->placeholder(__('admin-roles.fields.discord_role_id.placeholder'))
                ->help(__('admin-roles.fields.discord_role_id.help'))
                ->value($writer->discordRoleId($role) ?? '');
        }

        return AdminUI::renderer()->render(Schema::make($fields));
    }
}
