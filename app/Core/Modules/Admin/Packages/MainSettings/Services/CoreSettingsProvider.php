<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services;

use Flute\Admin\Packages\MainSettings\Services\Settings\AccessSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\BillingSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\BrandingSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\CommunitySection;
use Flute\Admin\Packages\MainSettings\Services\Settings\CosmeticsSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\DiscussionSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\FooterSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\IntegrationsSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\LegalSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\LocalizationSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\MailingSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\MaintenanceSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\NotificationsSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\PlatformSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\RetentionSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SecuritySection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SeoSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\ServersSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SiteSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\StorageSection;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;

final class CoreSettingsProvider implements SettingsProviderInterface
{
    public function register(SettingsRegistry $registry): void
    {
        foreach ($this->sections() as $provider) {
            $provider->register($registry);
        }
    }

    /** @return list<SettingsProviderInterface> */
    private function sections(): array
    {
        return [
            new SiteSection(),
            new BrandingSection(),
            new SeoSection(),
            new FooterSection(),
            new AccessSection(),
            new SecuritySection(),
            new MaintenanceSection(),
            new MailingSection(),
            new NotificationsSection(),
            new BillingSection(),
            new LegalSection(),
            new IntegrationsSection(),
            new LocalizationSection(),
            new PlatformSection(),
            new StorageSection(),
            new CosmeticsSection(),
            new DiscussionSection(),
            new CommunitySection(),
            new ServersSection(),
            new RetentionSection(),
        ];
    }
}
