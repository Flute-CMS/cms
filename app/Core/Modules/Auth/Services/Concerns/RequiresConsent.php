<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services\Concerns;

use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Legal\Consents;

/** The consent gate of AuthenticationService; the host provides $config. */
trait RequiresConsent
{
    /**
     * Must stay the LAST guard before a session opens: the login surface parks a
     * login that only lacks the consent and finishes it once the tick is journaled.
     *
     * @throws ConsentRequiredException
     */
    protected function requireConsent(User $user): void
    {
        if (!$this->config->get('legal.consent.required', false)) {
            return;
        }

        $missing = app(Consents::class)->missing($user);
        if ($missing !== []) {
            throw new ConsentRequiredException($user, $missing);
        }
    }
}
