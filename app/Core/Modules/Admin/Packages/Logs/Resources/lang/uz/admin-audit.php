<?php

return [
    'title' => 'Xavfsizlik auditi',
    'description' => 'Har bir voqea, jumladan tizimga kirishlar ham shu jurnalda: har bir amal qaysi IP manzildan bajarilganini ko\'rishingiz mumkin.',
    'empty' => 'Audit yozuvlari topilmadi',
    'labels' => [
        'system' => 'Tizim',
    ],
    'stats' => [
        'total' => 'Yozuvlar',
        'today' => 'Bugun',
    ],
    'columns' => [
        'created_at' => 'Qachon',
        'event' => 'Voqea',
        'action' => 'Amal',
        'entity' => 'Obyekt turi',
        'object' => 'Obyekt',
        'actor' => 'Kim',
        'ip' => 'IP',
        'payload' => 'Ma\'lumotlar',
    ],
    'filters' => [
        'all_entities' => 'Barcha obyektlar',
    ],
];
