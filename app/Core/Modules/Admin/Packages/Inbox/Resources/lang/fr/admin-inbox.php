<?php

return [
    'title' => 'Signalements et demandes',
    'description' => 'Tout ce qui attend un modérateur : signalements, demandes, candidatures et contenus en cours de vérification',
    'open_desk' => 'Poste de modération',
    'columns' => [
        'item' => 'Élément',
        'author' => 'De',
        'state' => 'État',
        'age' => 'Quand',
        'claim' => 'Traité par',
    ],
    'claim' => [
        'free' => 'Non pris en charge',
        'taken' => 'En cours',
        'mine' => 'Les miens',
    ],
    'urgent' => 'Urgent',
    'waiting' => 'En attente',
    'empty' => [
        'items' => 'Rien ici, tout est à jour.',
        'no_sources_title' => 'Aucune file pour l\'instant',
        'no_sources_text' => 'Cette liste se remplit dès que vous installez un module avec des signalements, des demandes ou des candidatures.',
        'no_sources_action' => 'Ouvrir le catalogue',
        'no_access_title' => 'Aucun accès à une file',
        'no_access_text' => 'Votre rôle ne dispose d\'aucune autorisation pour une file. Demandez au propriétaire du projet de vous en accorder une.',
        'foreign_title' => 'Aucun accès à cette file',
        'foreign_text' => 'Votre rôle ne dispose d\'aucune autorisation pour celle-ci. Vos propres files restent accessibles.',
        'foreign_back' => 'Retour à mes files',
    ],
    'done' => 'Terminé',
    'gone' => 'Cet élément est déjà traité ou ne vous est pas accessible.',
    'bulk_done' => 'Traités : :done. Ignorés : :skipped.',
    'none_selected' => 'Sélectionnez au moins un élément.',
];
