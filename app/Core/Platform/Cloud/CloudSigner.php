<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Cloud;

final class CloudSigner
{
    public static function hmacKey(string $hex): ?string
    {
        if (( strlen($hex) % 2 ) !== 0 || !ctype_xdigit($hex)) {
            return null;
        }

        $key = hex2bin($hex);

        return $key === false ? null : $key;
    }
}
