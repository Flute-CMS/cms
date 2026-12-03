<?php

use Flute\Core\ModulesManager\ModuleManager;

if (!function_exists('module_active')) {
    /** Composer autoloads a module's classes whether or not it is switched on, so a soft dependency asks this, not class_exists(). */
    function module_active(string $key): bool
    {
        return is_installed() && app(ModuleManager::class)->getActive()->has($key);
    }
}
