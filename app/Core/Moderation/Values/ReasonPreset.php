<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

/**
 * A ready reason a module offers in the restriction form — a rule clause, a stock phrase.
 * A hint, not a limit: the moderator may still type a reason and pick another term.
 */
final class ReasonPreset
{
    /**
     * @param string $label what the moderator picks, e.g. "3.2 Insults"
     * @param string $reason the text stored with the restriction and shown to the user
     * @param ?int $seconds the term this reason suggests; null leaves it to the moderator
     * @param ?string $url the rule clause, shown to the user beside the reason
     */
    public function __construct(
        public readonly string $label,
        public readonly string $reason,
        public readonly ?int $seconds = null,
        public readonly ?string $url = null,
    ) {
    }
}
