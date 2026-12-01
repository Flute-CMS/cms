<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use RuntimeException;

/**
 * A media-library refusal the user should read: the message is a translation
 * key (`media.errors.*`); `$usage` lists where a file is still used.
 */
final class MediaException extends RuntimeException
{
    /**
     * @param list<string> $usage
     * @param array<string, string|int> $params translation placeholders
     */
    public function __construct(
        string $key,
        public readonly array $usage = [],
        public readonly int $status = 422,
        public readonly array $params = [],
    ) {
        parent::__construct($key);
    }
}
