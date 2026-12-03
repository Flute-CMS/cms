<?php

return [
    'name' => getenv('APP_NAME') ?: 'Flute',
    'url' => $_ENV['APP_URL'] ?? '',
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'debug' => false,
];
