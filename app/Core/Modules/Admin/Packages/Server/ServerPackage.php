<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server;

use Flute\Admin\Packages\Search\Services\SlashCommandsRegistry;
use Flute\Admin\Packages\Server\Home\ServerHomeProvider;
use Flute\Admin\Packages\Server\Listeners\ServerSearchListener;
use Flute\Admin\Packages\Server\Surfaces\ServerEditSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Home\HomeProviderRegistry;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;

class ServerPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadViews('Resources/views', 'admin-server');

        $this->loadRoutesFromFile('routes.php');

        $this->loadTranslations('Resources/lang');

        $this->registerScss('Resources/assets/sass/server.scss');
        $this->registerScss('Resources/assets/sass/game-menu.scss');

        SlashCommandsRegistry::register('server', __('admin-server.search_servers'), 'sl.linear.server');

        \Flute\Admin\UI\Support\ChartSources::register(
            Support\PlayerHistoryChart::SOURCE,
            Support\PlayerHistoryChart::PERMISSION,
            Support\PlayerHistoryChart::resolve(...),
        );
        \Flute\Admin\UI\Support\ChartSources::register(
            Support\PlayerHistoryChart::SOURCE_ALL,
            Support\PlayerHistoryChart::PERMISSION,
            Support\PlayerHistoryChart::online(...),
        );
        \Flute\Admin\UI\Support\ChartSources::describe(
            Support\PlayerHistoryChart::SOURCE_ALL,
            Support\PlayerHistoryChart::GROUP_LABEL,
            Support\PlayerHistoryChart::TREND_LABEL,
        );
        \Flute\Admin\UI\Home\TrendWidget::add(
            'online',
            Support\PlayerHistoryChart::SOURCE_ALL,
            Support\PlayerHistoryChart::TREND_LABEL,
            30,
        );

        events()->addSubscriber(new ServerSearchListener());

        $registry = app(AdminSurfaceRegistry::class);
        $registry->register(new ServerEditSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerPlayerSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerActionSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\GameMenuItemSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerConnectTokenSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerLinkCommandSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\PanelConnectionSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerGroupCreateSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerGroupEditSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerGroupsSurface());
        $registry->register(new \Flute\Admin\Packages\Server\Surfaces\ServerGroupAddSurface());

        app(HomeProviderRegistry::class)->register(new ServerHomeProvider());

        app(\Flute\Core\Surfaces\SurfaceRegistry::class)->add(
            \Flute\Core\Surfaces\SurfaceKeys::SERVER_TAB,
            Support\ServerDeliveriesTab::class,
            null,
            'admin.servers.view',
        );
    }

    public function getPermissions(): array
    {
        return ['admin', 'admin.servers'];
    }

    public function getPriority(): int
    {
        return 11;
    }
}
