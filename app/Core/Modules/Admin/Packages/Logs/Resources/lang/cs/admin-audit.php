<?php

return [
    'title' => 'Bezpečnostní audit',
    'description' => 'Stejný deník se všemi událostmi včetně přihlášení: u každé akce vidíte, z jaké IP adresy byla provedena.',
    'empty' => 'Nenalezeny žádné záznamy auditu',
    'labels' => [
        'system' => 'Systém',
    ],
    'stats' => [
        'total' => 'Záznamy',
        'today' => 'Dnes',
    ],
    'columns' => [
        'created_at' => 'Kdy',
        'event' => 'Událost',
        'action' => 'Akce',
        'entity' => 'Entita',
        'object' => 'Objekt',
        'actor' => 'Kdo',
        'ip' => 'IP',
        'payload' => 'Data',
    ],
    'filters' => [
        'all_entities' => 'Všechny objekty',
    ],
];
