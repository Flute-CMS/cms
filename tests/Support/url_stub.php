<?php

declare(strict_types = 1);

if (!function_exists('url')) {
    /** @param array<string, mixed> $params */
    function url(?string $path = null, array $params = []): string
    {
        return 'https://site.test/' . ltrim((string) $path, '/');
    }
}
