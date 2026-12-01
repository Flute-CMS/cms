<?php

return [
    'title' => 'Auditoria de segurança',
    'description' => 'O mesmo registo com todos os eventos, incluindo inícios de sessão: podes ver a partir de que endereço IP cada ação foi realizada.',
    'empty' => 'Nenhum registo de auditoria encontrado',
    'labels' => [
        'system' => 'Sistema',
    ],
    'stats' => [
        'total' => 'Registos',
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
