<?php

use Flute\Core\App;

if (!function_exists('app')) {
    /**
     * @template T of object
     * @param  class-string<T>|string|null  $name
     * @return ($name is class-string<T> ? T : ($name is null ? App : mixed))
     */
    function app($name = null)
    {
        $app = App::getInstance();

        if ($name === null) {
            return $app;
        }

        return $app->get($name);
    }
}
