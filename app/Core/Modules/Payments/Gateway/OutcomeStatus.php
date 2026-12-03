<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

enum OutcomeStatus: string
{
    case Accepted = 'accepted';
    case Duplicate = 'duplicate';
    case Ignored = 'ignored';
    case Rejected = 'rejected';
    case Retry = 'retry';
}
