<?php

return [
    'title' => 'Informes y solicitudes',
    'description' => 'Todo lo que espera a un moderador: informes, solicitudes, candidaturas y contenido en revisión',
    'open_desk' => 'Mesa de moderación',
    'columns' => [
        'item' => 'Elemento',
        'author' => 'De',
        'state' => 'Estado',
        'age' => 'Cuándo',
        'claim' => 'Atendido por',
    ],
    'claim' => [
        'free' => 'Sin asignar',
        'taken' => 'En curso',
        'mine' => 'Míos',
    ],
    'urgent' => 'Urgente',
    'waiting' => 'En espera',
    'empty' => [
        'items' => 'No hay nada aquí, todo al día.',
        'no_sources_title' => 'Aún no hay colas',
        'no_sources_text' => 'Esta lista se llena cuando instalas un módulo con informes, solicitudes o candidaturas.',
        'no_sources_action' => 'Abrir el catálogo',
        'no_access_title' => 'Sin acceso a ninguna cola',
        'no_access_text' => 'Tu rol no tiene permiso para ninguna cola. Pide al propietario del proyecto que te conceda uno.',
        'foreign_title' => 'Sin acceso a esta cola',
        'foreign_text' => 'Tu rol no tiene permiso para ella. Tus propias colas siguen disponibles.',
        'foreign_back' => 'Volver a mis colas',
    ],
    'done' => 'Hecho',
    'gone' => 'Este elemento ya está gestionado o no está disponible para ti.',
    'bulk_done' => 'Procesados: :done. Omitidos: :skipped.',
    'none_selected' => 'Selecciona al menos un elemento.',
];
