<?php

return [
    'regions' => [
        'start' => 'Anfang',
        'center' => 'Mitte',
        'end' => 'Ende',
        'controls' => 'Steuerung',
    ],
    'fields' => [
        'holder' => 'Name nach ©',
        'region' => 'Platz',
        'show' => 'Anzeigen',
        'slot' => 'Widgets',
        'placement' => 'Öffnet',
    ],
    'about' => [
        'menu' => 'Menüpunkte werden im Adminbereich eingerichtet. Hier kannst du das Menü nur verschieben.',
        'links' => 'Footer-Spalten und Links werden im Adminbereich eingerichtet.',
        'socials' => 'Die Liste der Social-Links wird im Adminbereich eingerichtet.',
        'copyright' => 'Das Jahr aktualisiert sich automatisch. Rechtliche Links und der Text unter der Linie werden im Adminbereich eingerichtet.',
        'edit_menu' => 'Menü bearbeiten',
        'edit_links' => 'Links bearbeiten',
        'edit_socials' => 'Social-Links bearbeiten',
        'edit_footer' => 'Footer-Texte bearbeiten',
        'widgets' => 'Module platzieren ihre Header-Symbole hier. Du kannst diese Stelle verschieben, und jedes Symbol wird im jeweiligen Modul eingerichtet.',
        'widgets_none' => 'Noch platziert kein Modul etwas hier.',
        'widgets_more' => 'Unbenannt: :count weitere',
        'search' => 'Website-Suche',
        'widgets_others' => ':count weitere ohne Namen',
        'widgets_go' => 'Beim Löschen dieses Blocks werden auch diese aus dem Header entfernt: :names.',
        'widgets_gone' => 'Block gelöscht. Damit wurden diese aus dem Header entfernt: :names.',
        'edit_widget' => 'Einrichten: :name',
    ],
    'placements' => [
        'bottom-start' => 'Unten, linksbündig',
        'bottom-end' => 'Unten, rechtsbündig',
        'top-start' => 'Oben, linksbündig',
        'top-end' => 'Oben, rechtsbündig',
    ],
    'slots' => [
        'logo' => 'Neben dem Logo',
        'logo-bare' => 'Neben dem Logo (ohne Hintergrund)',
        'actions' => 'Rechte Seite des Headers',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => 'Header',
                'strip' => 'Schmaler Header',
                'sidebar' => 'Seitenleiste',
                'footer' => 'Footer',
            ],
        ],
        'widgets' => [
            'label' => 'Modul-Widgets',
            'variants' => [
                'default' => 'Standard',
            ],
        ],
        'nav-menu' => [
            'label' => 'Top-Menü',
            'variants' => [
                'default' => 'Standard',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'Seitenleisten-Menü',
            'variants' => [
                'default' => 'Standard',
            ],
        ],
        'search' => [
            'label' => 'Suche',
            'variants' => [
                'default' => 'Button',
                'sidebar' => 'Seitenleiste',
            ],
        ],
        'notifications' => [
            'label' => 'Benachrichtigungen',
            'variants' => [
                'default' => 'Glocke',
            ],
        ],
        'profile' => [
            'label' => 'Profil und Anmeldung',
            'variants' => [
                'default' => 'Standard',
            ],
        ],
        'language' => [
            'label' => 'Sprache',
            'variants' => [
                'default' => 'Header',
                'footer' => 'Footer',
            ],
        ],
        'theme' => [
            'label' => 'Theme',
            'variants' => [
                'default' => 'Menü',
                'segmented' => 'Buttons',
            ],
        ],
        'socials' => [
            'label' => 'Socials',
            'variants' => [
                'default' => 'Footer',
                'sidebar' => 'Seitenleiste',
            ],
        ],
        'links' => [
            'label' => 'Footer-Links',
            'variants' => [
                'default' => 'Spalten',
            ],
        ],
        'copyright' => [
            'label' => 'Copyright',
            'variants' => [
                'default' => 'Zeile',
            ],
        ],
        'crumbs' => [
            'label' => 'Brotkrümelnavigation',
            'variants' => [
                'default' => 'Standard',
            ],
        ],
        'balance' => [
            'label' => 'Guthaben',
            'variants' => [
                'default' => 'Guthaben',
                'guest' => 'Gastaufladung',
            ],
        ],
    ],
];
