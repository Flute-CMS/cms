<?php

return [
    'title' => 'Navigation',
    'description' => 'Cette page répertorie tous les éléments de navigation créés dans Flute',
    'reorder_hint' => 'Faites glisser les éléments par la poignée pour les réorganiser, ou déposez-en un sur un autre pour l\'imbriquer (jusqu\'à trois niveaux). Vous pouvez aussi utiliser les flèches haut/bas. Les modifications sont enregistrées automatiquement.',
    'preview' => [
        'title' => 'Aperçu de la barre de navigation',
    ],
    'table' => [
        'title' => 'Titre',
        'actions' => 'Actions',
    ],
    'buttons' => [
        'create' => 'Créer un élément',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'move_up' => 'Monter',
        'move_down' => 'Descendre',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Élément parent',
            'help' => 'Imbriquez cet élément sous un autre. Laissez vide pour un élément de premier niveau.',
            'none' => 'Aucun parent (premier niveau)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Créer un élément de navigation',
            'edit_title' => 'Modifier l\'élément de navigation',
            'fields' => [
                'title' => [
                    'label' => 'Titre',
                    'placeholder' => 'Saisissez le titre de l\'élément',
                    'help' => 'Titre de l\'élément de navigation',
                ],
                'description' => [
                    'label' => 'Description',
                    'placeholder' => 'Saisissez la description de l\'élément (facultatif)',
                    'help' => 'Description facultative de l\'élément de navigation',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Saisissez l\'URL (ex. : /home)',
                    'help' => 'Adresse du lien. Laissez vide si l\'élément a des enfants.',
                ],
                'new_tab' => [
                    'label' => 'Ouvrir dans un nouvel onglet',
                    'help' => 'Fonctionne uniquement si une URL est définie',
                ],
                'icon' => [
                    'label' => 'Icône',
                    'placeholder' => 'Saisissez l\'icône (ex. : sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Visibilité',
                    'help' => 'Qui peut voir cet élément de navigation',
                    'options' => [
                        'all' => 'Tous',
                        'guests' => 'Invités uniquement',
                        'logged_in' => 'Utilisateurs connectés uniquement',
                    ],
                ],
                'visibility' => [
                    'label' => 'Type d\'affichage',
                    'help' => 'Où cet élément sera affiché',
                    'options' => [
                        'all' => 'Tous',
                        'desktop' => 'Ordinateur uniquement',
                        'mobile' => 'Mobile uniquement',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Rôles',
                'help' => 'Quels rôles peuvent voir cet élément. Si aucun n\'est sélectionné, il est visible par tous les utilisateurs',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Voulez-vous vraiment supprimer cet élément de navigation ?',
    ],
    'messages' => [
        'url_invalid' => 'Un lien commence par /, # ou https://',
        'invalid_sort_data' => 'Données de tri non valides.',
        'item_created' => 'Élément de navigation créé.',
        'item_updated' => 'Élément de navigation mis à jour.',
        'item_deleted' => 'Élément de navigation supprimé.',
        'item_not_found' => 'Élément de navigation introuvable.',
        'item_has_children' => 'Impossible de supprimer un élément ayant des éléments enfants.',
        'reordered' => 'Ordre de navigation mis à jour.',
        'parent_locked' => 'Cet élément se trouve dans un élément de menu destiné à un rôle supérieur. Seule une personne de ce rang peut le déplacer.',
        'delete_locked' => 'Enregistré. Les éléments destinés à un rôle supérieur ont été conservés : :items. Seule une personne de ce rang peut les supprimer.',
        'too_deep' => 'Non enregistré. «:item» contient des éléments destinés à un rôle supérieur et, à cet endroit, ils dépasseraient :levels niveaux de profondeur. Placez «:item» plus haut.',
    ],
    'empty' => [
        'title' => 'Aucun élément de navigation',
        'sub' => 'Créez des éléments pour construire la navigation du site',
    ],
];
