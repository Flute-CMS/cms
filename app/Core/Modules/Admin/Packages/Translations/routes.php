<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Translations\Controllers\LanguageController;
use Flute\Admin\Packages\Translations\Controllers\TranslationsCountController;
use Flute\Admin\Packages\Translations\Pages\InterfaceTranslationsPage;
use Flute\Admin\Packages\Translations\Pages\LanguagesPage;
use Flute\Admin\Packages\Translations\Pages\TranslationsPage;
use Flute\Core\Router\Router;

Router::page(TranslationsPage::URL, TranslationsPage::class);
Router::page(InterfaceTranslationsPage::URL, InterfaceTranslationsPage::class);
Router::page(LanguagesPage::URL, LanguagesPage::class);

router()->get('/admin/translations/languages/{code}/export', [LanguageController::class, 'export'])->middleware(
    'can:admin.translate',
);
router()
    ->post('/admin/translations/languages/{code}/import', [LanguageController::class, 'import'])
    ->middleware([
        'can:admin.translate',
        'csrf',
    ]);
router()
    ->post('/admin/translations/languages/{code}/draft', [LanguageController::class, 'draft'])
    ->middleware([
        'can:admin.translate',
        'can:admin.ai',
        'csrf',
        'throttle:user,120,60',
    ]);

// Sidebar badge refresh after any translatable save (flute:i18n.changed).
router()->get('/admin/translations/count', [TranslationsCountController::class, 'count'])->middleware(
    'can:admin.translate',
);
