<?php

use Flute\Core\Services\SessionService;

if (!function_exists('session')) {
    /**
     * @return ($key is null ? SessionService : mixed)
     */
    function session(?string $key = null, mixed $default = null): mixed
    {
        /** @var SessionService */
        $sessionService = app(SessionService::class);

        return $key ? $sessionService->get($key, $default) : $sessionService;
    }
}
