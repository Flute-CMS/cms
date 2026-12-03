<?php

use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Modules\Auth\Services\AuthService;

if (!function_exists('auth')) {
    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    function auth(): AuthService
    {
        static $instance = null;

        // A worker rebuilds this service for every request; the copy kept here would be the first visitor's.
        if ($instance === null || defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $instance = app(AuthService::class);
        }

        return $instance;
    }
}
