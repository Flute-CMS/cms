<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi;

use Flute\Admin\Packages\StaffKpi\Home\KpiHome;
use Flute\Admin\Packages\StaffKpi\Surfaces\CreatePeriodSurface;
use Flute\Admin\Packages\StaffKpi\Surfaces\NormSurface;
use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Home\HomeProviderRegistry;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/** Staff numbers: the periods, a free interval, the norms; numbers of a person live on their player page. */
final class StaffKpiPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-staff-kpi');
        $this->registerScss('Resources/assets/sass/staff-kpi.scss');
        $surfaces = app(AdminSurfaceRegistry::class);
        $surfaces->register(new NormSurface());
        $surfaces->register(new RowSurface());
        $surfaces->register(new CreatePeriodSurface());
        app(HomeProviderRegistry::class)->register(new KpiHome());
        app(SurfaceRegistry::class)->add(SurfaceKeys::ADMIN_NAV, StaffKpiNav::class);
    }

    /** Entering the panel is enough: each screen asks for its own right. */
    public function getPermissions(): array
    {
        return ['admin'];
    }
}
