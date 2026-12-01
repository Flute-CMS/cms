<?php

declare(strict_types = 1);

use Flute\Admin\Packages\StaffKpi\Pages\NormListPage;
use Flute\Admin\Packages\StaffKpi\Pages\PeriodListPage;
use Flute\Admin\Packages\StaffKpi\Pages\PeriodPage;
use Flute\Admin\Packages\StaffKpi\Pages\RangePage;
use Flute\Admin\Packages\StaffKpi\Pages\TeamPage;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Core\Router\Router;

Router::page(StaffKpiNav::LIST, TeamPage::class);
Router::page(StaffKpiNav::PERIODS, PeriodListPage::class);
Router::page(StaffKpiNav::RANGE, RangePage::class);
Router::page(StaffKpiNav::NORMS, NormListPage::class);
Router::page(StaffKpiNav::LIST . '/{period}', PeriodPage::class); // after the fixed addresses
