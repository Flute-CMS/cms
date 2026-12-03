<?php

use Flute\Core\Services\CookieService;

if (!function_exists('cookie')) {
    /**
     * @return ($key is null ? CookieService : mixed)
     */
    function cookie(?string $key = null, mixed $default = null): mixed
    {
        /** @var CookieService|null $instance */
        static $instance = null;

        // A worker rebuilds this service for every request; the copy kept here would be the first visitor's.
        if ($instance === null || defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $instance = app(CookieService::class);
        }

        return $key ? $instance->get($key, $default) : $instance;
    }
}
