<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Pages;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Roles\Handlers\AddRoleMembersAction;
use Flute\Admin\Packages\Roles\Handlers\DeleteRoleAction;
use Flute\Admin\Packages\Roles\Handlers\RemoveRoleMemberAction;
use Flute\Admin\Packages\Roles\Handlers\ReorderRolesAction;
use Flute\Admin\Packages\Roles\Handlers\SaveDiscordKeysAction;
use Flute\Admin\Packages\Roles\Handlers\SyncDiscordRolesAction;
use Flute\Admin\Packages\Roles\Handlers\TestDiscordConnectionAction;
use Flute\Admin\Packages\Roles\Handlers\ToggleDiscordSyncAction;
use Flute\Admin\Packages\Roles\Handlers\UpdateRoleAction;
use Flute\Admin\Packages\Roles\Support\DiscordPanelRenderer;
use Flute\Admin\Packages\Roles\Support\PermissionCatalogPresenter;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Authorization\Perm;
use Flute\Core\Database\Entities\Role;

/**
 * Rail shows only roles at or below the actor's rank; mutations ride the page wire with the per-record gate on the descriptor.
 * Escalation is guarded per permission in RoleWriter. Display and Permissions share one save bar; Members act at once.
 */
final class RoleEditorPage extends Page
{
    public function title(): ?string
    {
        return 'admin-roles.title.roles';
    }

    public function permission(): string|array|null
    {
        // Read tier: a role with only `admin.roles.view` opens the editor
        // read-only; write actions below still demand the bare `admin.roles`.
        return Perm::view('admin.roles');
    }

    public function schema(PageContext $ctx): Schema
    {
        $roles = $this->manageableRoles();
        $wanted = (int) $ctx->input('role');
        $selected = $roles[0] ?? null;
        foreach ($roles as $role) {
            if ($role->id === $wanted) {
                $selected = $role;
            }
        }

        $canWrite = (bool) user()->can('admin.roles');
        $writer = new RoleWriter();
        $discord = $canWrite && $writer->discordAvailable();
        $view = $discord && $ctx->input('view') === 'discord' ? 'discord' : 'role';

        $rail = (string) view('admin-roles::editor.roles-rail', [
            'roles' => $roles,
            'selectedId' => $view === 'role' ? $selected?->id : null,
            'canWrite' => $canWrite,
            'discord' => $discord,
            'discordActive' => $view === 'discord',
            'defaultRole' => (string) config('auth.default_role'),
            'members' => PermissionCatalogPresenter::memberCounts(array_map(
                static fn(Role $role): int => $role->id,
                $roles,
            )),
        ])->toHtml();

        $pane = $view === 'discord'
            ? (string) view('admin-roles::editor.discord-pane', [
                'enabled' => $writer->discordSyncEnabled(),
                'panel' => $writer->discordSyncEnabled() ? DiscordPanelRenderer::render() : '',
            ])->toHtml()
            : PermissionCatalogPresenter::renderPane($selected, (string) $ctx->input('tab', 'permissions'));

        $body =
            '<div class="flute-roles-editor'
            . ( $wanted > 0 || $view === 'discord' ? ' is-detail' : '' )
            . '" data-flute-component="roles-editor-body">'
            . $rail
            . $pane
            . '</div>';

        $children = [
            Component::make('page-header', 'roles-header')->props([
                'title' => 'admin-roles.title.roles',
                'description' => 'admin-roles.editor.description',
                'icon' => 'sl.linear.shield-check',
                'docs' => 'users/roles',
            ]),
            ...(
                OnboardingState::hintOpen('roles-default-role')
                && user()->can('admin.boss')
                && (string) config('auth.default_role') === ''
                    ? [Component::make('hint', 'roles-default-role')
                        ->props([
                            'key' => 'roles-default-role',
                            'title' => 'admin-roles.editor.default_role_title',
                            'text' => 'admin-roles.editor.default_role',
                        ])
                        ->children([Component::make('button', 'roles-default-role-action')->props([
                            'label' => 'admin-roles.editor.default_role_action',
                            'variant' => 'secondary',
                            'href' => SettingsPlacement::urlOf('access') . '~default_role',
                        ])])]
                    : []
            ),
            Component::make('raw', 'roles-editor-body')->prop('html', $body),
        ];

        return Schema::make($children);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        $record = $this->roleResolver();

        // Privilege changes: bare write permission, record gate, sudo.
        foreach ([
            'updateRole' => UpdateRoleAction::class,
            'addRoleMembers' => AddRoleMembersAction::class,
            'removeRoleMember' => RemoveRoleMemberAction::class,
        ] as $name => $handler) {
            $registry->register(
                ActionDescriptor::make($name)
                    ->requiresElevation()
                    ->authorize('admin.roles')
                    ->authorizeRecord($record, 'roles.update', 'admin.roles')
                    ->handler($handler),
            );
        }

        $registry->register(
            ActionDescriptor::make('deleteRole')
                ->requiresElevation()
                ->authorize('admin.roles')
                ->authorizeRecord($record, 'roles.delete', 'admin.roles')
                ->handler(DeleteRoleAction::class),
        );

        $registry->register(
            ActionDescriptor::make('reorderRoles')
                ->authorize('admin.roles')
                ->requiresElevation()
                ->handler(ReorderRolesAction::class),
        );

        $registry->register(
            ActionDescriptor::make('toggleDiscordSync')
                ->authorize('admin.roles')
                ->handler(ToggleDiscordSyncAction::class),
        );

        $registry->register(
            ActionDescriptor::make('testDiscordConnection')
                ->authorize('admin.roles')
                ->handler(TestDiscordConnectionAction::class),
        );

        $registry->register(
            ActionDescriptor::make('syncDiscordRoles')
                ->authorize('admin.roles')
                ->handler(SyncDiscordRolesAction::class),
        );

        // Bot credentials belong to the socials domain, so they carry its gate.
        $registry->register(
            ActionDescriptor::make('saveDiscordKeys')
                ->authorize('admin.socials')
                ->requiresElevation()
                ->handler(SaveDiscordKeysAction::class),
        );

        return $registry;
    }

    /**
     * @return list<Role>
     */
    private function manageableRoles(): array
    {
        $query = rep(Role::class)->select()->load('permissions');

        // The owner manages every role, their own top one too (RolePolicy); the last full-access role stays guarded.
        if (!user()->can('admin.boss')) {
            $query->where('priority', '<', user()->getHighestPriority());
        }

        /** @var list<Role> $roles */
        $roles = $query->orderBy('priority', 'DESC')->orderBy('name', 'ASC')->fetchAll();

        return $roles;
    }

    private function roleResolver(): callable
    {
        return static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0 ? Role::findByPK($id) : null;
    }
}
