<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Tools;

/**
 * Last check before a call runs: domain invariants this tool must never break (e.g. deleting the active theme).
 * Arguments are already normalized, so guard() judges the site's state, not the payload shape.
 */
interface ToolGuardInterface
{
    /** Refusal reason when this specific call must not run, or null when it is safe. */
    public function guard(array $args): ?string;
}
