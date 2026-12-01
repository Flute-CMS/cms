<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review\Events;

/**
 * A moderator dismissed a finding of a source; the source may count it against whatever check of its own raised
 * those lines. Dispatched by the engine behind {@see \Flute\Core\Ai\Review\Findings}.
 */
final class FindingDismissed
{
    public const NAME = 'flute.ai.review.finding_dismissed';

    /** The moderator says the lines break no rule: the check that raised them was wrong. */
    public const FALSE_POSITIVE = 'false_positive';

    /**
     * @param string $subject the material's speaker key the finding was about
     * @param list<string> $utterances the quoted line ids
     * @param string $reason `false_positive`, `context`, `duplicate` or `other`
     */
    public function __construct(
        public readonly string $source,
        public readonly string $ref,
        public readonly string $ruleId,
        public readonly string $subject,
        public readonly array $utterances,
        public readonly string $reason,
        public readonly ?int $userId,
    ) {
    }
}
