<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Exceptions;

use RuntimeException;

/**
 * A comment or a reaction was refused. The message is a code: `access`, `empty`, `too_long`,
 * `parent`, `window`, `duplicate`, `gone`, `state`, `key`.
 */
final class DiscussionDenied extends RuntimeException
{
}
