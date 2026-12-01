<?php

return [
    'regions' => [
        'start' => 'Début',
        'center' => 'Centre',
        'end' => 'Fin',
        'controls' => 'Contrôles',
    ],
    'fields' => [
        'holder' => 'Nom après ©',
        'region' => 'Emplacement',
        'show' => 'Afficher',
        'slot' => 'Widgets',
        'placement' => 'Ouvre',
    ],
    'about' => [
        'menu' => 'Les éléments du menu se configurent dans le panneau d\'administration. Ici, vous pouvez seulement déplacer le menu.',
        'links' => 'Les colonnes et liens du pied de page se configurent dans le panneau d\'administration.',
        'socials' => 'La liste des liens sociaux se configure dans le panneau d\'administration.',
        'copyright' => 'L\'année se met à jour automatiquement. Les liens légaux et le texte sous la ligne se configurent dans le panneau d\'administration.',
        'edit_menu' => 'Modifier le menu',
        'edit_links' => 'Modifier les liens',
        'edit_socials' => 'Modifier les liens sociaux',
        'edit_footer' => 'Modifier les textes du pied de page',
        'widgets' => 'Les modules placent leurs icônes d\'en-tête ici. Vous pouvez déplacer cet emplacement, et chaque icône se configure dans son propre module.',
        'widgets_none' => 'Aucun module ne place encore rien ici.',
        'widgets_more' => 'Sans nom : :count de plus',
        'search' => 'Recherche sur le site',
        'widgets_others' => ':count de plus sans nom',
        'widgets_go' => 'La suppression de ce bloc retire aussi ces éléments de l\'en-tête : :names.',
        'widgets_gone' => 'Bloc supprimé. Ces éléments ont été retirés de l\'en-tête avec lui : :names.',
        'edit_widget' => 'Configurer : :name',
    ],
    'placements' => [
        'bottom-start' => 'Bas, aligné à gauche',
        'bottom-end' => 'Bas, aligné à droite',
        'top-start' => 'Haut, aligné à gauche',
        'top-end' => 'Haut, aligné à droite',
    ],
    'slots' => [
        'logo' => 'À côté du logo',
        'logo-bare' => 'À côté du logo (sans fond)',
        'actions' => 'Côté droit de l\'en-tête',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => 'En-tête',
                'strip' => 'En-tête étroit',
                'sidebar' => 'Barre latérale',
                'footer' => 'Pied de page',
            ],
        ],
        'widgets' => [
            'label' => 'Widgets de module',
            'variants' => [
                'default' => 'Par défaut',
            ],
        ],
        'nav-menu' => [
            'label' => 'Menu supérieur',
            'variants' => [
                'default' => 'Par défaut',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'Menu de la barre latérale',
            'variants' => [
                'default' => 'Par défaut',
            ],
        ],
        'search' => [
            'label' => 'Recherche',
            'variants' => [
                'default' => 'Bouton',
                'sidebar' => 'Barre latérale',
            ],
        ],
        'notifications' => [
            'label' => 'Notifications',
            'variants' => [
                'default' => 'Cloche',
            ],
        ],
        'profile' => [
            'label' => 'Profil et connexion',
            'variants' => [
                'default' => 'Par défaut',
            ],
        ],
        'language' => [
            'label' => 'Langue',
            'variants' => [
                'default' => 'En-tête',
                'footer' => 'Pied de page',
            ],
        ],
        'theme' => [
            'label' => 'Thème',
            'variants' => [
                'default' => 'Menu',
                'segmented' => 'Boutons',
            ],
        ],
        'socials' => [
            'label' => 'Réseaux sociaux',
            'variants' => [
                'default' => 'Pied de page',
                'sidebar' => 'Barre latérale',
            ],
        ],
        'links' => [
            'label' => 'Liens du pied de page',
            'variants' => [
                'default' => 'Colonnes',
            ],
        ],
        'copyright' => [
            'label' => 'Copyright',
            'variants' => [
                'default' => 'Ligne',
            ],
        ],
        'crumbs' => [
            'label' => 'Fil d\'Ariane',
            'variants' => [
                'default' => 'Par défaut',
            ],
        ],
        'balance' => [
            'label' => 'Solde',
            'variants' => [
                'default' => 'Solde',
                'guest' => 'Rechargement invité',
            ],
        ],
    ],
];
