<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Listeners\ActionsSearchListener;
use Flute\Admin\Packages\Search\Listeners\SidebarSearchListener;
use Flute\Admin\Packages\Search\Listeners\SurfaceSearchListener;
use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Support\AbstractAdminPackage;

class SearchPackage extends AbstractAdminPackage
{
    /**
     * {@inheritdoc}
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadTranslations('Resources/lang');

        $this->loadViews('Resources/views', 'admin-search');

        events()->addListener(AdminSearchEvent::NAME, [SidebarSearchListener::class, 'handle']);
        events()->addListener(AdminSearchEvent::NAME, [ActionsSearchListener::class, 'handle']);
        events()->addListener(AdminSearchEvent::NAME, [SurfaceSearchListener::class, 'handle']);

        $this->registerActions();
    }

    /**
     * {@inheritdoc}
     */
    public function getPermissions(): array
    {
        return ['admin'];
    }

    public function getPriority(): int
    {
        return 0;
    }

    /**
     * Actions the palette runs: an `href` screen, a `surface:<id>` opened in place, a `tip`, or a chrome action.
     */
    protected function registerActions(): void
    {
        // key, icon, lang key, client action, href, permission, tip, place among the home's quick actions
        $actions = [
            ['server-add', 'sl.linear.server-2', 'server_add', '', '/admin/servers/add', 'admin.servers', '', 30],
            ['server-import', 'sl.linear.import', 'server_import', '', '/admin/servers/import', 'admin.servers', ''],
            [
                'gateway-add',
                'sl.linear.card-send',
                'gateway_add',
                '',
                '/admin/payment/gateways/add',
                'admin.payments',
                '',
            ],
            [
                'balance-give',
                'sl.linear.wallet-money',
                'balance_give',
                'surface:players.balance',
                '',
                'admin.payments',
                '@ ',
            ],
            ['role-assign', 'sl.linear.shield-user', 'role_assign', 'surface:players.role', '', 'admin.roles', '@ '],
            ['player-ban', 'sl.linear.forbidden-circle', 'player_ban', 'surface:players.ban', '', 'admin.users', '@ '],
            ['role-create', 'sl.linear.shield-plus', 'role_create', 'surface:roles.create', '', 'admin.roles', ''],
            ['page-create', 'sl.linear.document-add', 'page_create', 'surface:pages.form', '', 'admin.pages', '', 20],
            [
                'announcement-create',
                'sl.linear.volume-loud',
                'announcement_create',
                '',
                '/admin/announcements/new',
                'admin.announcements',
                '',
                40,
            ],
            [
                'promo-create',
                'sl.linear.ticket-sale',
                'promo_create',
                'surface:payment.promo.create',
                '',
                'admin.payments',
                '',
            ],
            [
                'broadcast',
                'sl.linear.bell-bing',
                'broadcast',
                '',
                '/admin/notification-templates/broadcast',
                'admin.notifications',
                '',
            ],
            ['module-install', 'sl.linear.widget-add', 'module_install', '', '/admin/marketplace', 'admin.boss', ''],
            ['cache-clear', 'sl.linear.restart', 'cache_clear', '', '/admin/diagnostics/environment', 'admin.boss', ''],
            ['login-provider', 'sl.linear.login-3', 'login_provider', '', '/admin/socials', 'admin.socials.view', ''],
            ['ai-open', 'flute.ai', 'ai_open', 'ai-open', '', 'admin.ai', ''],
            ['theme-toggle', 'sl.linear.monitor', 'theme_toggle', 'theme-toggle', '', 'admin', ''],
            ['theme-dark', 'sl.linear.moon', 'theme_dark', 'theme-dark', '', 'admin', ''],
            ['theme-light', 'sl.linear.sun-2', 'theme_light', 'theme-light', '', 'admin', ''],
            ['site-open', 'sl.linear.global', 'site_open', 'site-open', '', 'admin', ''],
            ['width-toggle', 'sl.linear.transfer-horizontal', 'width_toggle', 'width-toggle', '', 'admin', ''],
            ['motion-toggle', 'sl.linear.spedometer-low', 'motion_toggle', 'motion-toggle', '', 'admin', ''],
        ];

        foreach ($actions as $action) {
            [$key, $icon, $langKey, $client, $href, $permission, $tip] = $action;
            AdminActionsRegistry::register(
                $key,
                __("search.actions.{$langKey}.title"),
                $icon,
                $client,
                __("search.actions.{$langKey}.keywords"),
                $href,
                $permission,
                $tip,
                $action[7] ?? 0,
            );
        }
    }
}
