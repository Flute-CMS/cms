<?php

return [
    'title' => 'Auditoria de segurança',
    'description' => 'O mesmo diário com todos os eventos, incluindo logins: você pode ver de qual endereço IP cada ação foi feita.',
    'empty' => 'Nenhum registro de auditoria encontrado',
    'labels' => [
        'system' => 'Sistema',
    ],
    'stats' => [
        'total' => 'Registros',
        'today' => 'Hoje',
    ],
    'columns' => [
        'created_at' => 'Quando',
        'event' => 'Evento',
        'action' => 'Ação',
        'entity' => 'Entidade',
        'object' => 'Objeto',
        'actor' => 'Quem',
        'ip' => 'IP',
        'payload' => 'Dados',
    ],
    'filters' => [
        'all_entities' => 'Todos os objetos',
    ],
];
