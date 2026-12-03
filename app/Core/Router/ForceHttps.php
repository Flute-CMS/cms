<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

use Symfony\Component\HttpFoundation\Request;

final class ForceHttps
{
    /** Health probes and the installer are answered over whatever the server speaks. */
    private const EXEMPT = '#^/(health|install)(/|$)#';

    /**
     * The https address for a plain-http request, or null when it is answered as it is.
     * `isSecure()` already trusts the configured proxies and a private peer behind an https app.url.
     */
    public static function target(Request $request, string $appUrl, bool $enabled): ?string
    {
        if (!$enabled || !str_starts_with($appUrl, 'https://') || $request->isSecure()) {
            return null;
        }

        if (preg_match(self::EXEMPT, $request->getPathInfo()) === 1) {
            return null;
        }

        $configured = parse_url($appUrl) ?: [];
        $host = $configured['host'] ?? '';
        $origin =
            $host !== '' && strcasecmp($host, $request->getHost()) === 0
                ? 'https://' . $host . ( isset($configured['port']) ? ':' . $configured['port'] : '' )
                : 'https://' . $request->getHost();

        return $origin . $request->getRequestUri();
    }
}
