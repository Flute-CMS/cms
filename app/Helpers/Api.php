<?php

use Flute\Core\Api\ApiManager;

if (!function_exists('api')) {
    /**
     * The REST API SDK facade: register resources and token abilities, or build response envelopes.
     *
     * @return ApiManager
     */
    function api(): ApiManager
    {
        return app(ApiManager::class);
    }
}
