<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use RuntimeException;

/** The cosmetic does not exist, is disabled, or its kind is switched off site-wide. */
final class CosmeticUnavailableException extends RuntimeException
{
}
