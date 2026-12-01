<?php

return [
    'ttl' => [
        'bans' => 21600,
        'games' => 86400,
        'recent' => 21600,
        'level' => 86400,
        'friends' => 21600,
        'groups' => 3600,
        'inventory' => 3600,
    ],
    'negative_ttl' => [
        'summary' => 300,
        'vanity' => 300,
        'bans' => 3600,
        'games' => 21600,
        'recent' => 21600,
        'level' => 21600,
        'friends' => 21600,
        'groups' => 3600,
        'inventory' => 3600,
    ],
    'stale_ttl' => 604800,
];
