<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Fonts;

final class FontUploadException extends \RuntimeException
{
    public const REASON_NAME = 'name';

    public const REASON_TAKEN = 'taken';

    public const REASON_CONVERT = 'convert';

    public const REASON_FORMAT = 'format';

    public const REASON_SIGNATURE = 'signature';

    public const REASON_SIZE = 'size';

    public const REASON_FACES = 'faces';

    public const REASON_WRITE = 'write';

    private string $reason;

    public function __construct(string $reason, string $message)
    {
        parent::__construct($message);

        $this->reason = $reason;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
