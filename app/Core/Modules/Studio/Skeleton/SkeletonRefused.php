<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

/**
 * A refused site template write: the English message stays for AI tools and logs; `reason` + `params`
 * let the editor show it in the admin's language (`studio.skeleton.refused.<reason>`).
 */
final class SkeletonRefused extends \InvalidArgumentException
{
    /** @param array<string, string|int> $params */
    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly array $params = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
