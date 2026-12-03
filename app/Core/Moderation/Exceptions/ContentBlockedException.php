<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Exceptions;

use RuntimeException;

/** The text holds a word the site refuses. The message is translated and safe to show to the author. */
final class ContentBlockedException extends RuntimeException
{
    /**
     * @param string $word the offending word as the author wrote it
     * @param ?string $field which of the texts given to the gate, to put the error beside it
     */
    public function __construct(
        public readonly string $word,
        public readonly ?string $field = null,
    ) {
        parent::__construct(__('moderation.gate.blocked', ['word' => $word]));
    }
}
