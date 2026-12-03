<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Exceptions;

use RuntimeException;

/** A sticker file was not taken. The message is a code: `type`, `size`, `broken`, `lottie`, `video`. */
final class StickerRejected extends RuntimeException
{
}
