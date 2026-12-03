<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Tools;

/**
 * Opt-out of "full" mode auto-approval: asked before a write runs unattended; read tools are unaffected.
 */
interface AlwaysApproveInterface
{
    public function requiresApproval(array $args): bool;
}
