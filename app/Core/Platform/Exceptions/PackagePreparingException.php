<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Exceptions;

final class PackagePreparingException extends PlatformException
{
    public readonly int $retryAfter;

    public function __construct(?string $requestId, string $header)
    {
        parent::__construct('Package is being prepared', 'release.encoding_pending', $requestId, httpStatus: 503);

        $seconds = ctype_digit($header) ? (int) $header : ( strtotime($header) ?: time() + 2 ) - time();
        $this->retryAfter = max(1, min(300, $seconds));
    }
}
