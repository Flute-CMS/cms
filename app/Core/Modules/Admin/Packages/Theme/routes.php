<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Theme\Controllers\ThemeExportController;
use Flute\Admin\Packages\Theme\Controllers\ThemePreviewImageController;
use Flute\Admin\Packages\Theme\Pages\ThemeListPage;
use Flute\Admin\Packages\Theme\Pages\ThemeMarketPage;
use Flute\Admin\Packages\Theme\Pages\ThemeViewPage;
use Flute\Core\Router\Router;

Router::page('/admin/themes', ThemeListPage::class);
// Before the {key} catch-all: `market` is not a theme key.
Router::page('/admin/themes/market/{slug}', ThemeMarketPage::class)->where('slug', '[A-Za-z0-9_.\-]{1,128}');
Router::page('/admin/themes/{key}', ThemeViewPage::class)->where('key', '[A-Za-z0-9_\-]{1,64}');

// A file body cannot ride the action wire: "Download theme" (Studio's theme menu, the theme page) links here.
router()
    ->get('admin/themes/{key}/export', [ThemeExportController::class, 'export'])
    ->where('key', '[A-Za-z0-9_\-]{1,64}')
    ->middleware(['can:admin.boss'])
    ->name('admin.themes.export');

router()
    ->get('admin/themes/{key}/preview.webp', [ThemePreviewImageController::class, 'show'])
    ->where('key', '[A-Za-z0-9_\-]{1,64}')
    ->middleware(['can:admin.boss'])
    ->name('admin.themes.preview');
