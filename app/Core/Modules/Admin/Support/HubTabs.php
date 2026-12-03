<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;

/**
 * Pages stay independently routable: the tab strip is presentation, not routing.
 */
final class HubTabs
{
    private const EXTENSIONS = [
        ['label' => 'admin-modules.tabs.installed', 'href' => '/admin/modules'],
        ['label' => 'admin-modules.tabs.browse', 'href' => '/admin/marketplace'],
        ['label' => 'admin-modules.tabs.themes', 'href' => '/admin/themes'],
    ];

    public static function extensions(): Component
    {
        return self::make('extensions-hub-tabs', self::EXTENSIONS);
    }

    /**
     * @return array{label: string, href: string}|null
     */
    public static function extensionsSection(string $path): ?array
    {
        $path = '/' . trim($path, '/');
        foreach (self::EXTENSIONS as $tab) {
            if ($path === $tab['href'] || str_starts_with($path, $tab['href'] . '/')) {
                return $tab;
            }
        }

        return null;
    }

    public static function pages(): Component
    {
        return self::make('pages-hub-tabs', [
            ['label' => 'admin-pages.tabs.pages', 'href' => '/admin/pages', 'exact' => true],
            ['label' => 'admin-pages.tabs.legal', 'href' => '/admin/pages/legal'],
        ]);
    }

    public static function acceptPayments(): Component
    {
        return self::make('accept-payments-tabs', [
            ['label' => 'admin-payment.accept.tab_methods', 'href' => '/admin/payment/gateways'],
            ['label' => 'admin.shell.nav.currency', 'href' => '/admin/currency'],
        ]);
    }

    public static function sales(): Component
    {
        return self::make('sales-tabs', [
            ['label' => 'admin-payment.title.invoices', 'href' => '/admin/payment/invoices'],
            ['label' => 'admin-payment.chargebacks.hub_tab', 'href' => '/admin/payment/chargebacks'],
            ['label' => 'admin-payment.events.hub_tab', 'href' => '/admin/payment/events'],
        ]);
    }

    public static function notifications(): Component
    {
        return self::make('notifications-hub-tabs', [
            [
                'label' => 'admin-notifications.menu.templates',
                'href' => '/admin/notification-templates',
                'exact' => true,
            ],
            ['label' => 'admin-emails.menu', 'href' => '/admin/email-templates'],
            ...(
                user()->can('admin.notifications')
                    ? [
                        [
                            'label' => 'admin-notifications.menu.broadcast',
                            'href' => '/admin/notification-templates/broadcast',
                        ],
                        [
                            'label' => 'admin-notifications.menu.journal',
                            'href' => '/admin/notification-templates/broadcasts',
                        ],
                    ]
                    : []
            ),
        ]);
    }

    public static function siteStructure(PageContext $ctx): Component
    {
        $tabs = [
            ['label' => 'admin-structure.tabs.header', 'href' => '/admin/structure', 'exact' => true],
            ['label' => 'admin-structure.tabs.footer', 'href' => '/admin/structure/footer'],
        ];
        if ($ctx->can('admin.system')) {
            $tabs[] = ['label' => 'admin-structure.tabs.profile', 'href' => '/admin/structure/profile'];
        }

        return self::make('structure-hub-tabs', $tabs);
    }

    public static function bots(PageContext $ctx): ?Component
    {
        $tabs = [];
        foreach ([
            ['Telegram',       '/admin/telegram', 'admin.boss'],
            ['Discord',        '/admin/discord',  'admin.socials'],
            ['admin-bots.tab', '/admin/bots',     'admin.socials'],
        ] as [
            $label,
            $href,
            $permission,
        ]) {
            if ($ctx->can($permission)) {
                $tabs[] = ['label' => $label, 'href' => $href];
            }
        }

        return count($tabs) > 1 ? self::make('bots-hub-tabs', $tabs) : null;
    }

    private static function make(string $id, array $tabs): Component
    {
        return Component::make('page-tabs', $id)->props(['tabs' => $tabs]);
    }
}
