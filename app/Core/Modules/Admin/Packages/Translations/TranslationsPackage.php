<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations;

use Flute\Admin\Packages\Translations\Sources\FooterSocialSource;
use Flute\Admin\Packages\Translations\Sources\FooterSource;
use Flute\Admin\Packages\Translations\Sources\LegalSource;
use Flute\Admin\Packages\Translations\Sources\NavbarSource;
use Flute\Admin\Packages\Translations\Sources\NotificationSource;
use Flute\Admin\Packages\Translations\Sources\PageSource;
use Flute\Admin\Packages\Translations\Sources\SettingsSource;
use Flute\Admin\Packages\Translations\Surfaces\LanguageAddSurface;
use Flute\Admin\Support\AbstractAdminPackage;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Legal\LegalDocuments;
use Flute\Core\Localization\TranslatableRegistry;

/**
 * The Translations screen and the core sources of translatable texts. Modules
 * add theirs to the same {@see TranslatableRegistry}.
 */
final class TranslationsPackage extends AbstractAdminPackage
{
    public function initialize(): void
    {
        parent::initialize();

        $this->loadRoutesFromFile('routes.php');
        $this->loadViews('Resources/views', 'admin-translations');
        $this->loadTranslations('Resources/lang');

        app(AdminSurfaceRegistry::class)->register(new LanguageAddSurface());

        /** @var TranslatableRegistry $registry */
        $registry = app(TranslatableRegistry::class);
        /** @var LegalDocuments $legal */
        $legal = app(LegalDocuments::class);

        $registry->register(new NavbarSource());
        $registry->register(new FooterSource());
        $registry->register(new FooterSocialSource());
        $registry->register(new PageSource());
        $registry->register(new NotificationSource());
        $registry->register(new LegalSource($legal));
        $registry->register(new SettingsSource());
    }

    public function getPermissions(): array
    {
        return ['admin'];
    }

    public function getPriority(): int
    {
        return 15;
    }
}
