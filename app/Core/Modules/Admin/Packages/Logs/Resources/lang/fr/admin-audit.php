<?php

return [
    'title' => 'Journal d\'audit',
    'description' => 'Le même journal avec tous les événements, connexions comprises : vous pouvez voir depuis quelle adresse IP chaque action a été effectuée.',
    'empty' => 'Aucune entrée d\'audit trouvée',
    'labels' => [
        'system' => 'Système',
    ],
    'stats' => [
        'total' => 'Entrées',
        'today' => 'Aujourd\'hui',
    ],
    'columns' => [
        'created_at' => 'Quand',
        'event' => 'Événement',
        'action' => 'Action',
        'entity' => 'Entité',
        'object' => 'Objet',
        'actor' => 'Qui',
        'ip' => 'IP',
        'payload' => 'Données',
    ],
    'filters' => [
        'all_entities' => 'Tous les objets',
    ],
];
