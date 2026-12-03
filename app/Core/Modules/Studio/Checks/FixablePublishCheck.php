<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

/**
 * A check whose issues carry a fix that is safe to apply without asking more:
 * it writes the draft only (undoable like any edit), never the live site.
 * `fix` data comes back from the client, so fix() validates it again.
 */
interface FixablePublishCheck extends PublishCheck
{
    /** The permission the editor needs for this fix (e.g. `sections.theme`). */
    public function right(): string;

    /** @return bool false = the data no longer applies (stale, refused) */
    public function fix(array $data): bool;
}
