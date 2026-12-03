<?php

use Flute\Core\Composer\ComposerManager;

if (!function_exists('composer')) {
    function composer(): ComposerManager
    {
        static $instance = null;

        if ($instance === null) {
            $instance = new ComposerManager();
        }

        return $instance;
    }
}
