<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Pages\Pages\LegalDocumentsPage;
use Flute\Admin\Packages\Pages\Pages\PageListPage;
use Flute\Core\Router\Router;

Router::page(LegalDocumentsPage::URL, LegalDocumentsPage::class);
Router::page('/admin/pages', PageListPage::class);
