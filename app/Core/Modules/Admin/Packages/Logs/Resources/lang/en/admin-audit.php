<?php

return [
    'title' => 'Security audit',
    'description' => 'The same journal with every event, sign-ins included: you can see from which IP address each thing was done.',
    'empty' => 'No audit entries found',
    'labels' => [
        'system' => 'System',
    ],
    'stats' => [
        'total' => 'Entries',
        'today' => 'Today',
    ],
    'columns' => [
        'created_at' => 'When',
        'event' => 'Event',
        'action' => 'Action',
        'entity' => 'Entity',
        'object' => 'Object',
        'actor' => 'Who',
        'ip' => 'IP',
        'payload' => 'Payload',
    ],
    'filters' => [
        'all_entities' => 'All objects',
    ],
];
