<?php

declare(strict_types = 1);

/**
 * Stands in for bootstrap/vendor-http.php: the release comes from $GLOBALS['flute_vendor_stub_release'], nothing is fetched.
 */

function flute_vendor_http_json(string $url, int $timeout = 20): ?array
{
    return $GLOBALS['flute_vendor_stub_release'];
}

function flute_vendor_url_allowed(string $url): bool
{
    return true;
}

function flute_vendor_http_body(string $url, int $timeout = 20): ?string
{
    return str_repeat('cd', 32) . "\n";
}
