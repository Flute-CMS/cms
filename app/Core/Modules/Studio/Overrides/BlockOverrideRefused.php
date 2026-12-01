<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

/**
 * A refused block override write: the English message stays for AI tools and logs; `kind` + `params`
 * let the editor show the reason in the admin's language (`studio.blocks.refused.<kind>`).
 */
final class BlockOverrideRefused extends \InvalidArgumentException
{
    /** @param array<string, string|int> $params */
    public function __construct(
        string $message,
        public readonly string $kind,
        public readonly array $params = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
