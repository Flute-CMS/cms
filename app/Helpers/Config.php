<?php

use Flute\Core\Services\ConfigurationService;

if (!function_exists('config')) {
    /**
     * @return ($key is null ? ConfigurationService : mixed)
     */
    function config(?string $key = null, mixed $default = null): mixed
    {
        /** @var ConfigurationService|null $instance */
        static $instance = null;

        if ($instance === null) {
            $instance = app(ConfigurationService::class);
        }

        return $key ? $instance->get($key) ?? $default : $instance;
    }
}
