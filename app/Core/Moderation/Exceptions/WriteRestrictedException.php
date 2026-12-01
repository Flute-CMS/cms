<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Exceptions;

use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\WriteRestrictions;
use RuntimeException;

/** The user may not write here now. The message is translated and safe to show to that user. */
final class WriteRestrictedException extends RuntimeException
{
    public function __construct(
        public readonly WriteRestriction $restriction,
    ) {
        parent::__construct(__('moderation.restricted.' . ( $restriction->until === null ? 'forever' : 'until' ), [
            'until' => WriteRestrictions::untilText($restriction->until),
            'reason' => $restriction->reason,
        ]));
    }
}
