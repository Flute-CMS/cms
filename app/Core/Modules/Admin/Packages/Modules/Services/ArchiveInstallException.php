<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Services;

use RuntimeException;

/**
 * A module or theme archive could not be installed. The message is safe to show; errorCode is the stable machine code.
 */
final class ArchiveInstallException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly string $stage = 'verify',
        public readonly int $status = 400,
    ) {
        parent::__construct($message);
    }

    /** @param array<string, scalar> $params */
    public static function of(string $errorCode, array $params = [], string $stage = 'verify', int $status = 400): self
    {
        return new self($errorCode, __('admin-modules.upload.errors.' . $errorCode, $params), $stage, $status);
    }
}
