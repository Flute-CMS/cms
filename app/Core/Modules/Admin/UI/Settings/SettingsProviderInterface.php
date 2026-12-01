<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

interface SettingsProviderInterface
{
    public function register(SettingsRegistry $registry): void;
}
