<?php

use DI\DependencyException;
use DI\NotFoundException;
use Flute\Core\Services\BreadcrumbService;

if (!function_exists('breadcrumb')) {
    /**
     * @throws DependencyException
     * @throws NotFoundException
     */
    function breadcrumb(?string $key = null): BreadcrumbService
    {
        static $instance = null;

        // A worker rebuilds this service for every request; the copy kept here would be the first visitor's.
        if ($instance === null || defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $instance = app(BreadcrumbService::class);
        }

        return $instance;
    }
}
