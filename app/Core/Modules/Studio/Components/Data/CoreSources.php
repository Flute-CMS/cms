<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/** The component sources core ships: core data only (servers, payments, members, menu, socials) and `json`, any public JSON API. Modules add theirs the same way. */
final class CoreSources
{
    public const ALL = [
        ServersSource::class,
        PlayersOnlineSource::class,
        PurchasesRecentSource::class,
        DonorsTopSource::class,
        UsersNewSource::class,
        UsersOnlineSource::class,
        SiteStatsSource::class,
        SocialsSource::class,
        NavigationSource::class,
        JsonSource::class,
    ];

    public static function register(SurfaceRegistry $surfaces): void
    {
        foreach (self::ALL as $order => $class) {
            $surfaces->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, $class, $order * 10);
        }
    }
}
