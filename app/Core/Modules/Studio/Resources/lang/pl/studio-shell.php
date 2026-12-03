<?php

return [
    'regions' => [
        'start' => 'Początek',
        'center' => 'Środek',
        'end' => 'Koniec',
        'controls' => 'Sterowanie',
    ],
    'fields' => [
        'holder' => 'Nazwa po ©',
        'region' => 'Miejsce',
        'show' => 'Pokaż',
        'slot' => 'Widgety',
        'placement' => 'Otwiera',
    ],
    'about' => [
        'menu' => 'Pozycje menu ustawia się w panelu administracyjnym. Tutaj możesz jedynie przesuwać menu.',
        'links' => 'Kolumny i linki stopki ustawia się w panelu administracyjnym.',
        'socials' => 'Listę linków społecznościowych ustawia się w panelu administracyjnym.',
        'copyright' => 'Rok aktualizuje się sam. Linki prawne i tekst pod linią ustawia się w panelu administracyjnym.',
        'edit_menu' => 'Edytuj menu',
        'edit_links' => 'Edytuj linki',
        'edit_socials' => 'Edytuj linki społecznościowe',
        'edit_footer' => 'Edytuj teksty stopki',
        'widgets' => 'Moduły umieszczają tutaj swoje ikony nagłówka. Możesz przesunąć to miejsce, a każda ikona jest ustawiana w swoim module.',
        'widgets_none' => 'Żaden moduł jeszcze nic tutaj nie umieszcza.',
        'widgets_more' => 'Bez nazwy: :count więcej',
        'search' => 'Wyszukiwanie w witrynie',
        'widgets_others' => ':count więcej bez nazwy',
        'widgets_go' => 'Usunięcie tego bloku usuwa także z nagłówka: :names.',
        'widgets_gone' => 'Blok usunięty. Wraz z nim z nagłówka usunięto: :names.',
        'edit_widget' => 'Skonfiguruj: :name',
    ],
    'placements' => [
        'bottom-start' => 'Dół, wyrównanie do lewej',
        'bottom-end' => 'Dół, wyrównanie do prawej',
        'top-start' => 'Góra, wyrównanie do lewej',
        'top-end' => 'Góra, wyrównanie do prawej',
    ],
    'slots' => [
        'logo' => 'Obok logo',
        'logo-bare' => 'Obok logo (bez tła)',
        'actions' => 'Prawa strona nagłówka',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'Logo',
            'variants' => [
                'default' => 'Nagłówek',
                'strip' => 'Wąski nagłówek',
                'sidebar' => 'Pasek boczny',
                'footer' => 'Stopka',
            ],
        ],
        'widgets' => [
            'label' => 'Widgety modułów',
            'variants' => [
                'default' => 'Domyślny',
            ],
        ],
        'nav-menu' => [
            'label' => 'Górne menu',
            'variants' => [
                'default' => 'Domyślny',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'Menu paska bocznego',
            'variants' => [
                'default' => 'Domyślny',
            ],
        ],
        'search' => [
            'label' => 'Wyszukiwanie',
            'variants' => [
                'default' => 'Przycisk',
                'sidebar' => 'Pasek boczny',
            ],
        ],
        'notifications' => [
            'label' => 'Powiadomienia',
            'variants' => [
                'default' => 'Dzwonek',
            ],
        ],
        'profile' => [
            'label' => 'Profil i logowanie',
            'variants' => [
                'default' => 'Domyślny',
            ],
        ],
        'language' => [
            'label' => 'Język',
            'variants' => [
                'default' => 'Nagłówek',
                'footer' => 'Stopka',
            ],
        ],
        'theme' => [
            'label' => 'Motyw',
            'variants' => [
                'default' => 'Menu',
                'segmented' => 'Przyciski',
            ],
        ],
        'socials' => [
            'label' => 'Media społecznościowe',
            'variants' => [
                'default' => 'Stopka',
                'sidebar' => 'Pasek boczny',
            ],
        ],
        'links' => [
            'label' => 'Linki stopki',
            'variants' => [
                'default' => 'Kolumny',
            ],
        ],
        'copyright' => [
            'label' => 'Prawa autorskie',
            'variants' => [
                'default' => 'Linia',
            ],
        ],
        'crumbs' => [
            'label' => 'Ścieżka nawigacji',
            'variants' => [
                'default' => 'Domyślny',
            ],
        ],
        'balance' => [
            'label' => 'Saldo',
            'variants' => [
                'default' => 'Saldo',
                'guest' => 'Doładowanie dla gościa',
            ],
        ],
    ],
];
