<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use RuntimeException;

/** A refused step; `reason` names it, the message is the translated phrase for the person who asked. */
final class KpiDenied extends RuntimeException
{
    /** @param array<string, string> $errors field => message, for a form */
    public function __construct(
        public readonly string $reason,
        public readonly array $errors = [],
    ) {
        parent::__construct((string) __('staff_kpi.denied.' . $reason));
    }
}
