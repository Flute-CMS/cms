<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use DI\Container;
use Flute\Core\Ai\Capabilities\CapabilityRegistry;
use Flute\Core\Ai\Generators\AiGenerators;
use Flute\Core\Authorization\PolicyRegistry;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Events\StaffPeriodClosed;
use Flute\Core\Moderation\Kpi\Surfaces\KpiData;
use Flute\Core\Moderation\Kpi\Surfaces\KpiHistory;
use Flute\Core\Moderation\Kpi\Surfaces\KpiList;
use Flute\Core\Moderation\Kpi\Surfaces\KpiPanel;
use Flute\Core\Moderation\Kpi\Surfaces\KpiSettings;
use Flute\Core\Moderation\Kpi\Surfaces\KpiTab;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Webhooks\WebhookEvents;
use Throwable;

/** Staff numbers wired into the staff workplace, the player page, the profile, settings, tasks and the assistant. */
final class Boot
{
    public static function run(Container $container): void
    {
        $surfaces = $container->get(SurfaceRegistry::class);
        $surfaces->add(SurfaceKeys::STAFF_LIST, KpiList::class);
        $surfaces->add(SurfaceKeys::PLAYER_PANEL_SECTION, KpiPanel::class, 30, KpiPolicy::VIEW);
        $surfaces->add(SurfaceKeys::PLAYER_TAB, KpiTab::class, 64);
        $surfaces->add(SurfaceKeys::PLAYER_HISTORY, KpiHistory::class);
        $surfaces->add(SurfaceKeys::PRIVACY_CONTRIBUTOR, KpiData::class);
        $surfaces->add(SurfaceKeys::ADMIN_SETTINGS, KpiSettings::class, 88, KpiPolicy::MANAGE);

        $policies = $container->get(PolicyRegistry::class);
        $policies->register(StaffPeriod::class, KpiPolicy::class);
        $policies->register(StaffPeriodRow::class, KpiPolicy::class);
        WebhookEvents::register(StaffPeriodClosed::NAME, 'staff_kpi.webhooks.closed', KpiPolicy::VIEW);
        Lifecycle::listen();

        $scheduler = $container->get(TaskScheduler::class);
        $scheduler
            ->add('core.staff-kpi-period', [Tasks::class, 'draft'])
            ->daily(Settings::time('create_at', '04:00'))
            ->label('staff_kpi.tasks.period');
        $scheduler
            ->add('core.staff-kpi-risk', [Tasks::class, 'remind'])
            ->daily(Settings::time('risk_at', '10:00'))
            ->label('staff_kpi.tasks.risk');

        // The assistant reads these from queue workers and cron too: registered at boot, built on first use.
        $container->get(CapabilityRegistry::class)->register(StaffKpiCapability::class);
        Generators::register($container->get(AiGenerators::class));

        if (!is_installed()) {
            return;
        }
        try {
            notification_templates()->registerProvider(new Notifications());
            $container->get(ProfileOverviewService::class)->registerCard(new ProfileCard());
            api()->resources([new RowResource()]);
        } catch (Throwable $e) {
            logs()->error('Staff numbers: not wired into the profile, notices or the API: ' . $e->getMessage());
        }
    }
}
