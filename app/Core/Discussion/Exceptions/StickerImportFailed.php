<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Exceptions;

use RuntimeException;

/**
 * A Telegram pack import stopped. The message is a code: `no_token`, `bad_link`, `not_found`, `busy`, `size`,
 * `network`, `api`.
 */
final class StickerImportFailed extends RuntimeException
{
}
