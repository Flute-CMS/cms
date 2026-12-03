<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

/**
 * The terms of a staff-reviewed checkout: the sum (with a unique minor-unit tail when `$tail`), validity, proof limits and review time.
 */
final class ProofReview
{
    public function __construct(
        public readonly Money $amount,
        public readonly bool $tail,
        public readonly int $payMinutes,
        public readonly int $maxFileMb,
        public readonly int $maxOpen,
        public readonly int $perDay,
        public readonly int $reviewHours = 2,
        public readonly int $proofDays = 90,
        public readonly ?Money $due = null,
    ) {
    }

    /** The exact sum the payer transfers, set by the core. */
    public function withDue(Money $due): self
    {
        return new self(...array_merge(get_object_vars($this), ['due' => $due]));
    }

    public function dueText(): string
    {
        $due = $this->due ?? $this->amount;

        return $due->decimal() . ' ' . $due->currency;
    }
}
