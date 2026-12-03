<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Surfaces;

use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroup;
use Flute\Core\Servers\ServerGroups;

/**
 * Create/edit modal of a server group, servers included, so a group is made in one step.
 */
final class ServerGroupFormBuilder
{
    public const FORM_ID = 'server-group-form';

    private const PALETTE = [
        'blue' => '#1570ef',
        'green' => '#17b26a',
        'teal' => '#15b79e',
        'orange' => '#f79009',
        'red' => '#f04438',
        'pink' => '#ee46bc',
        'purple' => '#7a5af8',
        'gray' => '#667085',
    ];

    /**
     * @param list<int> $preselected servers ticked on the list when the modal was opened
     */
    public static function form(?ServerGroup $group, string $action, array $preselected = []): Form
    {
        $isEdit = $group !== null;
        $members = $isEdit ? app(ServerGroups::class)->serverIdsIn($group->id) : $preselected;

        $fields = [
            Input::make('name', __('admin-server.groups.fields.name'))
                ->required()
                ->value($group->name ?? ''),
            Picker::make('color', __('admin-server.groups.fields.color'))
                ->options(self::palette((string) $group?->color))
                ->single()
                ->required()
                ->value($group->color ?? self::PALETTE['blue']),
            Picker::make('servers', __('admin-server.groups.fields.servers'))
                ->options(self::servers())
                ->help(__('admin-server.groups.servers_help'))
                ->value(array_map('strval', $members)),
            Input::make('description', __('admin-server.groups.fields.description'))->value($group->description ?? ''),
        ];

        if ($isEdit) {
            $fields[] = Hidden::make('id')->value((string) $group->id);
        }

        $fields[] = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'def.create',
        ]);

        return Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields($fields)
            ->rules(['name' => ['required', 'max:255']]);
    }

    /** @return array<int, string> */
    private static function servers(): array
    {
        $options = [];
        foreach (Server::findAll() as $server) {
            $options[$server->id] = $server->name;
        }

        return $options;
    }

    /**
     * Ready-made colours; a colour saved before the palette stays selectable.
     *
     * @return array<string, array{label: string, color: string}>
     */
    private static function palette(string $current): array
    {
        $options = [];
        foreach (self::PALETTE as $name => $hex) {
            $options[$hex] = ['label' => (string) __('admin-server.groups.colors.' . $name), 'color' => $hex];
        }

        $current = strtolower($current);
        if ($current !== '' && !isset($options[$current])) {
            $options[$current] = ['label' => (string) __('admin-server.groups.colors.custom'), 'color' => $current];
        }

        return $options;
    }
}
