<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Contracts;

/**
 * A surface a guest needs to sign in to an existing account: a ban by address (`BanCheckMiddleware`) leaves it open.
 */
interface SignInSurface extends WireSurface
{
}
