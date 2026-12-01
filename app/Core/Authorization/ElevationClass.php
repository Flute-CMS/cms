<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

/**
 * How fresh the confirmed login must be for an action: {@see self::Strict} for whatever cannot be taken back
 * (money, rights, credentials, code), {@see self::Moderation} for reversible moderation of another account.
 */
enum ElevationClass: string
{
    case Strict = 'strict';
    case Moderation = 'moderation';
}
