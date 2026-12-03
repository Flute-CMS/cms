<?php

return [
    'title' => 'Säkerhetsgranskning',
    'description' => 'Samma journal med varje händelse, inklusive inloggningar: du kan se från vilken IP-adress varje sak utfördes.',
    'empty' => 'Inga granskningsposter hittades',
    'labels' => [
        'system' => 'System',
    ],
    'stats' => [
        'total' => 'Poster',
        'today' => 'Idag',
    ],
    'columns' => [
        'created_at' => 'När',
        'event' => 'Händelse',
        'action' => 'Åtgärd',
        'entity' => 'Entitet',
        'object' => 'Objekt',
        'actor' => 'Vem',
        'ip' => 'IP',
        'payload' => 'Data',
    ],
    'filters' => [
        'all_entities' => 'Alla objekt',
    ],
];
