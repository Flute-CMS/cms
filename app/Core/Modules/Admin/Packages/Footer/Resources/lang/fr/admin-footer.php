<?php

return [
    'title' => 'Pied de page',
    'description' => 'Gérez les éléments du pied de page et les liens sociaux',
    'tabs' => [
        'main_elements' => 'Éléments principaux',
        'social' => 'Réseaux sociaux',
    ],
    'table' => [
        'title' => 'Titre',
        'icon' => 'Icône',
        'url' => 'URL',
        'actions' => 'Actions',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Liens principaux',
            'description' => 'Cette page répertorie tous les éléments de pied de page créés dans Flute',
        ],
        'social_links' => [
            'title' => 'Liens sociaux du pied de page',
            'description' => 'Cette page répertorie tous les réseaux sociaux affichés dans le pied de page du site',
        ],
    ],
    'buttons' => [
        'create' => 'Créer',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Créer un élément de pied de page',
            'edit_title' => 'Modifier l\'élément de pied de page',
            'fields' => [
                'title' => [
                    'label' => 'Titre',
                    'placeholder' => 'Saisissez le titre de l\'élément',
                    'help' => 'Titre de l\'élément de pied de page',
                ],
                'icon' => [
                    'label' => 'Icône',
                    'placeholder' => 'Saisissez l\'icône (ex. : sl.linear.home)',
                    'help' => 'Identifiant de l\'icône (facultatif)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Saisissez l\'URL (ex. : /contact)',
                    'help' => 'Adresse du lien. Laissez vide si l\'élément a des sous-éléments.',
                ],
                'new_tab' => [
                    'label' => 'Ouvrir dans un nouvel onglet',
                    'help' => 'Fonctionne uniquement si une URL est définie',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Créer un réseau social',
            'edit_title' => 'Modifier le réseau social',
            'fields' => [
                'name' => [
                    'label' => 'Nom',
                    'placeholder' => 'Saisissez le nom du réseau social',
                    'help' => 'Nom du réseau social (ex. : Discord)',
                ],
                'icon' => [
                    'label' => 'Icône',
                    'placeholder' => 'Saisissez l\'icône (ex. : si.brands.discord)',
                    'help' => 'Identifiant de l\'icône, ex. « si.brands.discord »',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Saisissez l\'URL (ex. : https://discord.gg/yourpage)',
                    'help' => 'Lien vers votre page de réseau social',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Voulez-vous vraiment supprimer cet élément de pied de page ?',
        'delete_social' => 'Voulez-vous vraiment supprimer ce réseau social ?',
    ],
    'messages' => [
        'url_invalid' => 'Un lien commence par /, # ou https://',
        'url_required' => 'Un lien est requis',
        'invalid_sort_data' => 'Données de tri invalides.',
        'item_created' => 'Élément de pied de page créé.',
        'item_updated' => 'Élément de pied de page mis à jour.',
        'item_deleted' => 'Élément de pied de page supprimé.',
        'item_not_found' => 'Élément de pied de page introuvable.',
        'social_created' => 'Réseau social créé.',
        'social_updated' => 'Réseau social mis à jour.',
        'social_deleted' => 'Réseau social supprimé.',
        'social_not_found' => 'Réseau social introuvable.',
        'item_has_children' => 'Impossible de supprimer l\'élément de pied de page car il contient des sous-éléments.',
    ],
    'empty' => [
        'title' => 'Aucun élément de pied de page',
        'sub' => 'Créez des éléments à afficher dans le pied de page du site',
        'socials' => [
            'title' => 'Aucun lien social',
            'sub' => 'Ajoutez des liens vers vos réseaux sociaux',
        ],
    ],
    'position' => 'Ordre',
    'nothing_selected' => 'Rien n\'est sélectionné.',
    'items_tab' => 'Éléments principaux',
    'socials_tab' => 'Réseaux sociaux',
    'add_item' => 'Ajouter un élément',
    'add_social' => 'Ajouter un réseau',
    'reorder_note_title' => 'Glisser pour réorganiser',
    'reorder_note_text' => 'Faites glisser les éléments par la poignée pour modifier leur ordre, ou déposez-en un sur un autre pour l\'imbriquer (deux niveaux maximum). Les modifications sont enregistrées automatiquement.',
    'tree_empty' => 'Aucun élément de pied de page pour l\'instant. Utilisez « Ajouter un élément » pour en créer un.',
    'preview' => [
        'title' => 'Aperçu du pied de page',
    ],
];
