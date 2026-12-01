<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

/**
 * The core permission catalog.
 *
 * Declarations of the core permissions, seeded into the PermissionRegistry.
 *
 * Groups are descriptive metadata for the permissions UI; they never affect authorization.
 */
final class CorePermissions
{
    /**
     * @return list<array{name:string,desc:string,group:string,implies:list<string>,source:string}>
     */
    public static function declarations(): array
    {
        $admin = static fn(string $name): array => [
            'name' => $name,
            'desc' => 'permissions.' . $name,
            'group' => 'admin',
            'implies' => [],
            'source' => 'core',
        ];

        $sections = static fn(string $name): array => [
            'name' => $name,
            'desc' => 'permissions.' . $name,
            'group' => 'sections',
            'implies' => [],
            'source' => 'core',
        ];

        // Read/write tier: the write permission (admin.X) transitively implies its
        // read sibling (admin.X.view), so anyone who can manage a domain can also
        // read it, and a role granted only admin.X.view is read-only. Gates read
        // screens on .view and mutating actions on the bare write name. Same SDK
        // (Perm::readWrite) modules use to declare their own tiered domains.
        $tiered = [
            'admin.ai',
            'admin.stats',
            'admin.system',
            'admin.servers',
            'admin.navigation',
            'admin.footer',
            'admin.gateways',
            'admin.modules',
            'admin.payments',
            'admin.templates',
            'admin.themes',
            'admin.update',
            'admin.roles',
            'admin.users',
            'admin.pages',
            'admin.socials',
            'admin.notifications',
            'admin.translate',
            'admin.currency',
            'admin.redirects',
            'admin.announcements',
        ];

        $decls = [
            $admin('admin.boss'),
            $admin('admin'),
            $admin('admin.permissions'),
            $admin('admin.search'),
            $admin('admin.journal'),
            $admin('admin.journal.view_all'),
            $admin('admin.platform'),
            $admin('admin.stickers'),
            $sections('sections.edit'),
            $sections('sections.publish'),
            [
                'name' => 'moderation.team',
                'desc' => 'permissions.moderation.team',
                'group' => 'moderation',
                'implies' => [],
                'source' => 'core',
            ],
            [
                'name' => 'moderation.notes',
                'desc' => 'permissions.moderation.notes',
                'group' => 'moderation',
                'implies' => [],
                'source' => 'core',
            ],
        ];

        foreach ($tiered as $name) {
            array_push($decls, ...Perm::readWrite($name, 'admin', 'core'));
        }

        // Moderating what users write: the view right opens the queue and the lists, the bare one decides.
        array_push($decls, ...Perm::readWrite('admin.moderation', 'moderation', 'core'));
        // Staff numbers: the view right sees everyone's, the bare one keeps norms and decides, payout closes and pays.
        array_push($decls, ...Perm::readWrite('admin.staff_kpi', 'moderation', 'core'));
        // Crediting a transfer by its proof: a staff right of its own, apart from the payments admin.
        $decls[] = [
            'name' => 'admin.payments.confirm',
            'desc' => 'permissions.admin.payments.confirm',
            'group' => 'moderation',
            'implies' => [],
            'source' => 'core',
        ];
        $decls[] = [
            'name' => 'admin.staff_kpi.payout',
            'desc' => 'permissions.admin.staff_kpi.payout',
            'group' => 'moderation',
            'implies' => [],
            'source' => 'core',
        ];

        // sections.css is separate from sections.edit on purpose: custom CSS is
        // code executed in every visitor's browser, not another styling control
        foreach (['sections.theme', 'sections.packs', 'sections.css'] as $name) {
            array_push($decls, ...Perm::readWrite($name, 'sections', 'core'));
        }

        return $decls;
    }
}
