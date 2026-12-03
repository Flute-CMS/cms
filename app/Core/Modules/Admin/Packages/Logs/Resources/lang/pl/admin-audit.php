<?php

return [
    'title' => 'Dziennik bezpieczeństwa',
    'description' => 'Ten sam dziennik ze wszystkimi zdarzeniami, łącznie z logowaniami: widzisz, z jakiego adresu IP wykonano każdą czynność.',
    'empty' => 'Nie znaleziono wpisów audytu',
    'labels' => [
        'system' => 'System',
    ],
    'stats' => [
        'total' => 'Wpisy',
        'today' => 'Dzisiaj',
    ],
    'columns' => [
        'created_at' => 'Kiedy',
        'event' => 'Zdarzenie',
        'action' => 'Akcja',
        'entity' => 'Encja',
        'object' => 'Obiekt',
        'actor' => 'Kto',
        'ip' => 'IP',
        'payload' => 'Dane',
    ],
    'filters' => [
        'all_entities' => 'Wszystkie obiekty',
    ],
];
