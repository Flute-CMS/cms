<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Integrations without a standalone page (webhooks, chat role sync). Hidden until a module adds a setting to it.
 */
final class IntegrationsSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'integrations';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.plug-circle', 72)->navGroup(self::N . 'features');
    }

    protected function definitions(): array
    {
        return [];
    }
}
