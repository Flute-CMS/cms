<?php

return [
    'title' => 'Auditoría de seguridad',
    'description' => 'El mismo registro con todos los eventos, incluidos los inicios de sesión: puedes ver desde qué dirección IP se hizo cada cosa.',
    'empty' => 'No se encontraron entradas de auditoría',
    'labels' => [
        'system' => 'Sistema',
    ],
    'stats' => [
        'total' => 'Entradas',
        'today' => 'Hoy',
    ],
    'columns' => [
        'created_at' => 'Cuándo',
        'event' => 'Evento',
        'action' => 'Acción',
        'entity' => 'Entidad',
        'object' => 'Objeto',
        'actor' => 'Quién',
        'ip' => 'IP',
        'payload' => 'Carga útil',
    ],
    'filters' => [
        'all_entities' => 'Todos los objetos',
    ],
];
