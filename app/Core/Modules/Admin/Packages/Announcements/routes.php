<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Announcements\Pages\AnnouncementEditPage;
use Flute\Admin\Packages\Announcements\Pages\AnnouncementListPage;
use Flute\Core\Router\Router;

Router::page('/admin/announcements', AnnouncementListPage::class);
Router::page('/admin/announcements/new', AnnouncementEditPage::class); // before the {id} catch-all
Router::page('/admin/announcements/{id}', AnnouncementEditPage::class);
