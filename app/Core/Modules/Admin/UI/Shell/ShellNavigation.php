<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

/**
 * Core Product Shell navigation tree (static data), split out of ProductShell so its logic stays readable.
 *
 * @phpstan-import-type NavGroup from ProductShell
 */
final class ShellNavigation
{
    /**
     * "Go to" chords: `g` then the letter opens the item (shell-product-nav.js).
     * Keyed by item key; shown in the rail tooltip.
     */
    public const SHORTCUTS = [
        'home' => 'h',
        'ai' => 'a',
        'pages' => 'g',
        'players' => 'p',
        'roles' => 'r',
        'servers' => 's',
        'sales' => 'i',
        'payments' => 'm',
        'extensions' => 'e',
        'settings' => 't',
        'diagnostics' => 'x',
    ];

    /**
     * Grouped product navigation wired to real admin routes; items without a backing route are omitted.
     * @return list<NavGroup>
     */
    public static function definition(): array
    {
        return [
            [
                'key' => 'home',
                'label' => 'admin.shell.nav.home',
                'items' => [
                    ProductShell::item(
                        'home',
                        'admin.shell.nav.home',
                        'sl.linear.home-2',
                        '/admin',
                        'admin',
                        also: ['/admin/analytics'],
                    ),
                ],
            ],
            [
                'key' => 'content',
                'label' => 'admin.shell.nav.site',
                'items' => [
                    // Studio runs on the live site, not in the panel: a plain link out.
                    ProductShell::item(
                        'studio',
                        'admin.shell.nav.studio',
                        'sl.linear.pallete-2',
                        '/?studio=1',
                        'sections.theme',
                        external: true,
                    ),
                    ProductShell::item(
                        'pages',
                        'admin.shell.nav.pages',
                        'sl.linear.document-text',
                        '/admin/pages',
                        'admin.pages.view',
                    ),
                    // Header menu, footer and socials share one screen (/admin/structure). It is gated on the bare 'admin' capability, or a nav-only viewer gets a 403.
                    ProductShell::item(
                        'structure',
                        'admin.shell.nav.menu_footer',
                        'sl.linear.hamburger-menu',
                        '/admin/structure',
                        'admin',
                        also: ['/admin/structure/footer'],
                    ),
                    ProductShell::item(
                        'announcements',
                        'admin.shell.nav.announcements',
                        'sl.linear.volume-loud',
                        '/admin/announcements',
                        'admin.announcements.view',
                    ),
                    ProductShell::item(
                        'stickers',
                        'admin-stickers.title',
                        'sl.linear.smile-circle',
                        '/admin/stickers',
                        'admin.stickers',
                    ),
                    ProductShell::item(
                        'redirects',
                        'admin.shell.nav.redirects',
                        'sl.linear.routing',
                        '/admin/redirects',
                        'admin.redirects.view',
                    ),
                    ...(
                        self::multilingual()
                            ? [
                                ProductShell::item(
                                    'translations',
                                    'admin.shell.nav.translations',
                                    'sl.linear.global',
                                    '/admin/translations',
                                    'admin',
                                    also: ['/admin/translations/interface', '/admin/translations/languages'],
                                ),
                            ] : []
                    ),
                ],
            ],
            [
                'key' => 'community',
                'label' => 'admin.shell.nav.players_area',
                'items' => [
                    ProductShell::item(
                        'players',
                        'admin.shell.nav.players',
                        'sl.linear.users-group-rounded',
                        '/admin/players',
                        'admin.users.view',
                    ),
                    ProductShell::item(
                        'roles',
                        'admin.shell.nav.roles',
                        'sl.linear.shield-check',
                        '/admin/roles',
                        'admin.roles.view',
                    ),
                ],
            ],
            [
                'key' => 'servers',
                'label' => 'admin.shell.nav.servers',
                'items' => [
                    ProductShell::item(
                        'servers',
                        'admin.shell.nav.servers',
                        'sl.linear.server',
                        '/admin/servers',
                        'admin.servers.view',
                        also: [
                            '/admin/servers/import',
                            '/admin/servers/menu',
                            '/admin/servers/panels',
                        ],
                    ),
                ],
            ],
            [
                'key' => 'monetization',
                'label' => 'admin.shell.nav.store',
                'items' => [
                    ProductShell::item(
                        'payments',
                        'admin.shell.nav.accept_payments',
                        'sl.linear.card',
                        '/admin/payment/gateways',
                        'admin.payments',
                        also: ['/admin/currency', '/admin/payment/gateways/add'],
                    ),
                    ProductShell::item(
                        'sales',
                        'admin.shell.nav.sales',
                        'sl.linear.bill-list',
                        '/admin/payment/invoices',
                        'admin.payments',
                        also: ['/admin/payment/chargebacks', '/admin/payment/events'],
                    ),
                    ProductShell::item(
                        'promo_codes',
                        'admin.shell.nav.promo_codes',
                        'sl.linear.ticket-sale',
                        '/admin/payment/promo-codes',
                        'admin.payments',
                    ),
                    // Both screens hide when their cosmetic types are off in Settings → Cosmetics.
                    ...(
                        self::cosmeticsOn(
                            'cosmetics.frames_enabled',
                            'cosmetics.effects_enabled',
                            'cosmetics.colors_enabled',
                        )
                            ? [
                                ProductShell::item(
                                    'avatar_frames',
                                    'admin.shell.nav.avatar_frames',
                                    'sl.linear.crop',
                                    match (true) {
                                        self::cosmeticsOn('cosmetics.frames_enabled') => '/admin/avatar-frames',
                                        self::cosmeticsOn('cosmetics.effects_enabled') => '/admin/profile-effects',
                                        default => '/admin/nickname-styles',
                                    },
                                    'admin.boss',
                                    true,
                                    also: [
                                        '/admin/profile-frames',
                                        '/admin/profile-effects',
                                        '/admin/nickname-styles',
                                        '/admin/cosmetic-packs',
                                    ],
                                ),
                            ] : []
                    ),
                ],
            ],
            // Modules add their rows here: games, rewards and other things players do on the site.
            [
                'key' => 'activities',
                'label' => 'admin.shell.nav.activities',
                'items' => [],
            ],
            [
                'key' => 'settings',
                'label' => 'admin.shell.nav.settings',
                'items' => [
                    ProductShell::item(
                        'settings',
                        'admin.shell.nav.site_settings',
                        'sl.linear.settings',
                        '/admin/main-settings',
                        'admin.system',
                    ),
                    ProductShell::item(
                        'socials',
                        'admin.shell.nav.login_providers',
                        'sl.linear.login-3',
                        '/admin/socials',
                        'admin.socials.view',
                    ),
                    ProductShell::item(
                        'notifications',
                        'admin.shell.nav.notification_templates',
                        'sl.linear.bell',
                        '/admin/notification-templates',
                        'admin.notifications.view',
                        also: [
                            '/admin/notification-templates/broadcast',
                            '/admin/email-templates',
                            '/admin/email-templates/layout',
                        ],
                    ),
                    // Telegram and Discord bots are two tabs of one area; an admin
                    // who may only manage sign-in networks gets the Discord tab alone.
                    ProductShell::item(
                        'bots',
                        'admin.shell.nav.bots',
                        'sl.linear.chat-round-line',
                        '/admin/telegram',
                        'admin.boss',
                        also: ['/admin/discord'],
                        fallback: [
                            'permission' => 'admin.socials',
                            'href' => '/admin/discord',
                            'also' => [],
                        ],
                    ),
                    ProductShell::item(
                        'extensions',
                        'admin.shell.nav.extensions',
                        'sl.linear.widget',
                        '/admin/modules',
                        'admin.boss',
                        also: ['/admin/marketplace', '/admin/themes'],
                    ),
                ],
            ],
            [
                'key' => 'maintenance',
                'label' => 'admin.shell.nav.maintenance',
                'items' => [
                    ProductShell::item(
                        'update',
                        'admin.shell.nav.update',
                        'sl.linear.refresh-circle',
                        '/admin/update',
                        'admin.boss',
                    ),
                    ProductShell::item(
                        'backups',
                        'admin.shell.nav.backups',
                        'sl.linear.archive',
                        '/admin/backups',
                        'admin.boss',
                    ),
                    ProductShell::item(
                        'journal',
                        'admin.shell.nav.journal',
                        'sl.linear.clipboard-list',
                        '/admin/journal',
                        'admin.journal',
                        also: ['/admin/audit'],
                    ),
                    ProductShell::item(
                        'diagnostics',
                        'admin.shell.nav.diagnostics',
                        'sl.linear.bug',
                        '/admin/diagnostics/errors',
                        'admin.boss',
                        also: ['/admin/logs', '/admin/diagnostics/module-files', '/admin/diagnostics/environment'],
                        // Log files alone for admins who may read them but not errors.
                        fallback: [
                            'permission' => 'admin.system',
                            'href' => '/admin/logs',
                            'label' => 'admin.shell.nav.logs',
                            'icon' => 'sl.linear.document-text',
                            'also' => [],
                        ],
                    ),
                    ProductShell::item(
                        'about',
                        'admin.shell.nav.about',
                        'sl.linear.info-circle',
                        '/admin/about-system',
                        'admin.boss',
                    ),
                ],
            ],
            [
                'key' => 'developer',
                'label' => 'admin.shell.nav.developer',
                'collapsed' => true,
                'items' => [
                    ProductShell::item(
                        'scheduler',
                        'admin.shell.nav.scheduler',
                        'sl.linear.stopwatch',
                        '/admin/diagnostics/scheduler',
                        'admin.boss',
                    ),
                    ProductShell::item(
                        'api_keys',
                        'admin.shell.nav.api_keys',
                        'sl.linear.key',
                        '/admin/api-keys',
                        'admin.boss',
                    ),
                    ProductShell::item(
                        'api_integrations',
                        'admin.shell.nav.api_integrations',
                        'sl.linear.plug-circle',
                        '/admin/oauth-clients',
                        'admin.boss',
                    ),
                    ProductShell::item(
                        'webhooks',
                        'admin.shell.nav.webhooks',
                        'sl.linear.link-round',
                        '/admin/webhooks',
                        'admin.boss',
                    ),
                ],
            ],
        ];
    }

    /**
     * Without a booted container (unit tests) the config lookup throws; the item then stays visible.
     */
    private static function multilingual(): bool
    {
        try {
            return count(\Flute\Core\Localization\Languages::editable()) > 1;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function cosmeticsOn(string ...$keys): bool
    {
        try {
            foreach ($keys as $key) {
                if (\Flute\Core\Services\CosmeticsService::flag($key)) {
                    return true;
                }
            }

            return false;
        } catch (\Throwable) {
            return true;
        }
    }
}
