<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Tools;

/**
 * A write that can show what it would change before it runs. The preview
 * rides on the approval card, so the admin approves a diff, not a file name.
 */
interface PreviewInterface
{
    /** Unified-style `+`/`-` preview, or null when there is nothing to show. */
    public function preview(array $args): ?string;
}
