<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Pages;

/**
 * Interface phrases (i18n files) per site language; edits are stored as overrides, never in the files.
 */
final class InterfaceTranslationsPage extends TranslationsPage
{
    public const URL = '/admin/translations/interface';

    protected const SCOPE = 'interface';

    protected const PER_PAGE = 100;

    public function title(): ?string
    {
        return 'admin-translations.scopes.interface';
    }

    public function permission(): string|array|null
    {
        return 'admin.translate';
    }
}
