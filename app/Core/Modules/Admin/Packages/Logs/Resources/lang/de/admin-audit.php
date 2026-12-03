<?php

return [
    'title' => 'Sicherheitsaudit',
    'description' => 'Dasselbe Journal mit allen Ereignissen, Anmeldungen inklusive: Du siehst, von welcher IP-Adresse jede Aktion ausgeführt wurde.',
    'empty' => 'Keine Audit-Einträge gefunden',
    'labels' => [
        'system' => 'System',
    ],
    'stats' => [
        'total' => 'Einträge',
        'today' => 'Heute',
    ],
    'columns' => [
        'created_at' => 'Wann',
        'event' => 'Ereignis',
        'action' => 'Aktion',
        'entity' => 'Entität',
        'object' => 'Objekt',
        'actor' => 'Wer',
        'ip' => 'IP',
        'payload' => 'Nutzdaten',
    ],
    'filters' => [
        'all_entities' => 'Alle Objekte',
    ],
];
