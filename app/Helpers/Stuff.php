<?php

use Flute\Core\Services\ThrottlerService;

if (!function_exists('throttler')) {
    function throttler(): ThrottlerService
    {
        return app(ThrottlerService::class);
    }
}

if (!function_exists('throttle')) {
    /**
     * Per-IP rate limit for a named action; same budget as FluteComponent::throttle().
     *
     * @throws \Flute\Core\Exceptions\TooManyRequestsException
     */
    function throttle(string $key, int $maxRequest = 5, int $perMinute = 60, int $burstiness = 5): void
    {
        throttler()->throttle(['action' => $key, request()->ip()], $maxRequest, $perMinute, $burstiness);
    }
}
