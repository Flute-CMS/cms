<?php

use Flute\Core\Support\FluteEventDispatcher;

if (!function_exists('events')) {
    function events(): FluteEventDispatcher
    {
        return app()->get(FluteEventDispatcher::class);
    }
}
