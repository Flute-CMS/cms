<?php

return [
    'regions' => [
        'start' => 'Začátek',
        'center' => 'Střed',
        'end' => 'Konec',
        'controls' => 'Ovládací prvky',
    ],
    'fields' => [
        'holder' => 'Název za ©',
        'region' => 'Umístění',
        'show' => 'Zobrazit',
        'slot' => 'Widgety',
        'placement' => 'Otevírá',
    ],
    'about' => [
        'menu' => 'Položky menu se nastavují v administraci. Zde můžete menu pouze přesouvat.',
        'links' => 'Sloupce a odkazy v zápatí se nastavují v administraci.',
        'socials' => 'Seznam odkazů na sociální sítě se nastavuje v administraci.',
        'copyright' => 'Rok se aktualizuje automaticky. Právní odkazy a text pod čarou se nastavují v administraci.',
        'edit_menu' => 'Upravit menu',
        'edit_links' => 'Upravit odkazy',
        'edit_socials' => 'Upravit odkazy na sociální sítě',
        'edit_footer' => 'Upravit texty zápatí',
        'widgets' => 'Moduly sem umisťují ikony do záhlaví. Toto místo můžete přesunout a každá ikona se nastavuje ve svém modulu.',
        'widgets_none' => 'Zatím sem žádný modul nic neumisťuje.',
        'widgets_more' => 'Nepojmenované: :count další',
        'search' => 'Hledání na webu',
        'widgets_others' => ':count další bez názvu',
        'widgets_go' => 'Smazáním tohoto bloku se ze záhlaví odstraní také: :names.',
        'widgets_gone' => 'Blok smazán. Spolu s ním byly ze záhlaví odstraněny: :names.',
        'edit_widget' => 'Nastavit: :name',
    ],
    'placements' => [
        'bottom-start' => 'Dolů, zarovnáno vlevo',
        'bottom-end' => 'Dolů, zarovnáno vpravo',
        'top-start' => 'Nahoru, zarovnáno vlevo',
        'top-end' => 'Nahoru, zarovnáno vpravo',
    ],
    'slots' => [
        'logo' => 'Vedle loga',
        'logo-bare' => 'Vedle loga (bez pozadí)',
        'actions' => 'Pravá strana záhlaví',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => 'Záhlaví',
                'strip' => 'Úzké záhlaví',
                'sidebar' => 'Postranní panel',
                'footer' => 'Zápatí',
            ],
        ],
        'widgets' => [
            'label' => 'Widgety modulů',
            'variants' => [
                'default' => 'Výchozí',
            ],
        ],
        'nav-menu' => [
            'label' => 'Horní menu',
            'variants' => [
                'default' => 'Výchozí',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'Menu postranního panelu',
            'variants' => [
                'default' => 'Výchozí',
            ],
        ],
        'search' => [
            'label' => 'Hledání',
            'variants' => [
                'default' => 'Tlačítko',
                'sidebar' => 'Postranní panel',
            ],
        ],
        'notifications' => [
            'label' => 'Oznámení',
            'variants' => [
                'default' => 'Zvonek',
            ],
        ],
        'profile' => [
            'label' => 'Profil a přihlášení',
            'variants' => [
                'default' => 'Výchozí',
            ],
        ],
        'language' => [
            'label' => 'Jazyk',
            'variants' => [
                'default' => 'Záhlaví',
                'footer' => 'Zápatí',
            ],
        ],
        'theme' => [
            'label' => 'Motiv',
            'variants' => [
                'default' => 'Menu',
                'segmented' => 'Tlačítka',
            ],
        ],
        'socials' => [
            'label' => 'Sociální sítě',
            'variants' => [
                'default' => 'Zápatí',
                'sidebar' => 'Postranní panel',
            ],
        ],
        'links' => [
            'label' => 'Odkazy v zápatí',
            'variants' => [
                'default' => 'Sloupce',
            ],
        ],
        'copyright' => [
            'label' => 'Autorská práva',
            'variants' => [
                'default' => 'Řádek',
            ],
        ],
        'crumbs' => [
            'label' => 'Drobečková navigace',
            'variants' => [
                'default' => 'Výchozí',
            ],
        ],
        'balance' => [
            'label' => 'Zůstatek',
            'variants' => [
                'default' => 'Zůstatek',
                'guest' => 'Dobití pro hosty',
            ],
        ],
    ],
];
