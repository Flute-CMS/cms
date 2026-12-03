<?php

declare(strict_types = 1);

namespace Flute\Core\Stakes;

/** Both calls run inside the caller's transaction and must be idempotent by `$ref`. */
interface Purse
{
    /** Takes the amount away; throws the purse's own refusal when the owner cannot cover it. */
    public function take(int $owner, int $amount, string $ref): void;

    public function give(int $owner, int $amount, string $ref): void;
}
