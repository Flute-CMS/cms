<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

/** Entity stand-in with no policy registered, for AdminAuthorization default tests. */
final class AdminAuthzProbeRecord
{
    public function __construct(
        public int $id = 1,
    ) {
    }
}
