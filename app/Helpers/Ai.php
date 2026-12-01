<?php

use Flute\Core\Ai\AiClient;

if (!function_exists('ai')) {
    /**
     * The Flute AI SDK for modules.
     * @return AiClient
     */
    function ai(): AiClient
    {
        return app(AiClient::class);
    }
}
