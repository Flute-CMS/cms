<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

/**
 * What kind of device the request came from. A phone or a tablet is mobile;
 * the browser's own `Sec-CH-UA-Mobile` hint wins, the User-Agent answers for the rest.
 */
final class Device
{
    private const MOBILE = '/Android|iPhone|iPad|iPod|Mobile|Opera Mini|Opera Mobi|IEMobile|Windows Phone|BlackBerry|BB10|webOS|Silk|Kindle/i';

    public function __construct(
        private readonly ?string $userAgent = null,
        private readonly ?string $hint = null,
    ) {
    }

    public function isMobile(): bool
    {
        $headers = $this->userAgent === null ? request()->headers : null;
        $hint = $this->hint ?? $headers?->get('Sec-CH-UA-Mobile');

        if ($hint === '?1') {
            return true;
        }

        return preg_match(self::MOBILE, $this->userAgent ?? (string) $headers?->get('User-Agent')) === 1;
    }
}
