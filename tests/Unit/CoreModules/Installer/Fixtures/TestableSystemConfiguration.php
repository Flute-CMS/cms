<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer\Fixtures;

use Flute\Core\Modules\Installer\Services\SystemConfiguration;

final class TestableSystemConfiguration extends SystemConfiguration
{
    public function detectSiteUrlForTest(): string
    {
        return $this->detectSiteUrl();
    }
}
