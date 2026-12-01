<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\UI\PageContext;

/** A form field kept out of sight, the tab order and screen readers: only a bot fills it. */
final class Honeypot
{
    public const FIELD = 'flute_hp';

    public static function isTripped(PageContext $context): bool
    {
        $value = $context->input(self::FIELD);

        return is_string($value) ? trim($value) !== '' : $value !== null;
    }
}
