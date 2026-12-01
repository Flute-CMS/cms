<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use DI\ContainerBuilder;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Moderation\ContentReports;
use Flute\Core\Moderation\Controllers\StaffController;
use Flute\Core\Moderation\Controllers\StaffNotesController;
use Flute\Core\Moderation\Controllers\StaffPeekController;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxActions;
use Flute\Core\Moderation\PlayerSearch;
use Flute\Core\Moderation\ReasonPresets;
use Flute\Core\Moderation\ReportableRegistry;
use Flute\Core\Moderation\Reports\ReportButton;
use Flute\Core\Moderation\Reports\ReportsQueue;
use Flute\Core\Moderation\Restrictions\RestrictionsActivity;
use Flute\Core\Moderation\Restrictions\RestrictionsList;
use Flute\Core\Moderation\Surfaces\InboxNav;
use Flute\Core\Moderation\Surfaces\LiftRestriction;
use Flute\Core\Moderation\Surfaces\RestrictWriting;
use Flute\Core\Moderation\Surfaces\StaffMenuItem;
use Flute\Core\Moderation\Surfaces\WriteRestrictionBadge;
use Flute\Core\Moderation\Surfaces\WriteRestrictionLine;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Core\Players\Actor;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Surfaces\QuickActionSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Wire\WireRegistry;

class ModerationServiceProvider extends AbstractServiceProvider
{
    public function register(ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            Inbox::class => \DI\autowire(),
            PlayerSearch::class => \DI\autowire(),
            ReasonPresets::class => \DI\autowire(),
            WriteRestrictions::class => \DI\autowire(),
            ReportableRegistry::class => \DI\autowire(),
            ContentReports::class => \DI\autowire(),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        $registry = $container->get(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::ADMIN_NAV, InboxNav::class);
        $registry->add(SurfaceKeys::USER_MENU_ITEM, StaffMenuItem::class);
        $registry->add(
            SurfaceKeys::USER_CARD_ACTION,
            RestrictWriting::class,
            permission: WriteRestrictions::PERMISSION,
        );
        $registry->add(
            SurfaceKeys::USER_CARD_ACTION,
            LiftRestriction::class,
            permission: WriteRestrictions::PERMISSION,
        );
        $registry->add(SurfaceKeys::USER_CARD_LINE, WriteRestrictionLine::class);
        $registry->add(SurfaceKeys::PLAYER_BADGE, WriteRestrictionBadge::class);
        $registry->add(SurfaceKeys::STAFF_LIST, RestrictionsList::class);
        $registry->add(SurfaceKeys::STAFF_ACTIVITY, RestrictionsActivity::class);
        $registry->add(SurfaceKeys::MODERATION_INBOX, ReportsQueue::class);
        $container
            ->get(TaskScheduler::class)
            ->add('core.moderation-orphans', [ContentReports::class, 'sweep'])
            ->hourly()
            ->label('moderation.queues.reports_sweep');
        \Flute\Core\Moderation\Kpi\Boot::run($container);

        if (!is_installed()) {
            return;
        }

        router()->registerAttributeRoutesFromClass(StaffController::class);
        router()->registerAttributeRoutesFromClass(StaffPeekController::class);
        router()->registerAttributeRoutesFromClass(StaffNotesController::class);

        if ($container->has(WireRegistry::class)) {
            $container->get(WireRegistry::class)->register(
                new QuickActionSurface(ServerCard::ACTIONS_SURFACE, static function (PageContext $context): array {
                    $id = (int) $context->input('server', 0);
                    $server = $id > 0 ? Server::findByPK($id) : null;

                    return (
                        $server instanceof Server
                            ? app(ServerCard::class)->runnable($server, Actor::fromUser(user()->getCurrentUser()))
                            : []
                    );
                }),
            );
            $container->get(WireRegistry::class)->register(
                new QuickActionSurface(ReportButton::SURFACE, static fn(PageContext $context): array => app(ReportButton::class)->entries(
                    $context,
                )),
            );
            $container->get(WireRegistry::class)->register(
                new QuickActionSurface(Inbox::ACTIONS_SURFACE, static fn(PageContext $context): array => app(InboxActions::class)->entries(
                    $context,
                )),
            );
        }
    }
}
