<?php

use Flute\Core\Scheduler\Legacy\LegacyScheduler;

if (!function_exists('scheduler')) {
    function scheduler(): LegacyScheduler
    {
        return app(LegacyScheduler::class);
    }
}
