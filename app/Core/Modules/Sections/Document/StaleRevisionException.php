<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

/** CAS conflict: expectedRevision mismatch — edits from another tab/session. */
final class StaleRevisionException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Stale revision: the page was modified concurrently.');
    }
}
