<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Controllers;

use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /admin/translations/count — the sidebar badge after a save
 * (`flute:i18n.changed`), without reloading the page. Cached, cheap.
 */
final class TranslationsCountController extends BaseController
{
    public function count(): Response
    {
        return $this->json(['count' => TranslationRows::untranslatedCount()]);
    }
}
