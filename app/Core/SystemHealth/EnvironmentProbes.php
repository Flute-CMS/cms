<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth;

use Flute\Core\SystemHealth\Checks\CronBeatCheck;
use Flute\Core\SystemHealth\Checks\DegradedModulesCheck;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Flute\Core\SystemHealth\Checks\GrantCheck;
use Flute\Core\SystemHealth\Checks\IonCubeCheck;
use Flute\Core\SystemHealth\Checks\ModuleFilesCheck;
use Flute\Core\SystemHealth\Checks\PackageTargetCheck;
use Flute\Core\SystemHealth\Checks\PlatformLinkCheck;
use Flute\Core\SystemHealth\Checks\PlatformSyncCheck;
use Flute\Core\SystemHealth\Checks\StorageWritableCheck;
use Flute\Core\SystemHealth\Checks\WorkerIonCubeCheck;

/**
 * What a moved or reinstalled site depends on, in the order an admin reads it.
 * Each result carries `details.reason`: `idle` means the check does not apply here.
 */
final class EnvironmentProbes
{
    /** @var list<class-string<Contracts\HealthProbe>> */
    public const ALL = [
        DomainCheck::class,
        PlatformLinkCheck::class,
        PlatformSyncCheck::class,
        IonCubeCheck::class,
        PackageTargetCheck::class,
        WorkerIonCubeCheck::class,
        GrantCheck::class,
        StorageWritableCheck::class,
        CronBeatCheck::class,
        DegradedModulesCheck::class,
        ModuleFilesCheck::class,
    ];
}
