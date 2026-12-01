<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

enum OwnerRecoveryVerdict: string
{
    case Passed = 'passed';
    case Missing = 'missing';
    case Mismatch = 'mismatch';
    case Expired = 'expired';
}
