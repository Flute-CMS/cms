<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Services;

use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Flute\Core\Update\Package\IonCubePaths;

final class InstallationGrantService
{
    public function __construct(
        private readonly PlatformInstallationStore $store,
        private readonly PlatformClient $client,
        private readonly ModuleLicence $licence,
    ) {
    }

    public function refreshIfDue(): void
    {
        $encoded = array_map(basename(...), IonCubePaths::encodedDirectories(path('app/Modules')));
        if ($encoded === []) {
            return;
        }

        $token = $this->store->installationToken();
        if ($token !== null) {
            InstallationGrantCache::refreshIfDue(
                storage_path(InstallationGrantCache::DIRECTORY),
                $token,
                $this->client->installationGrant(...),
                DomainCheck::siteHost(),
                early: $this->licence->awaitsGrant($encoded),
            );
        }
    }
}
