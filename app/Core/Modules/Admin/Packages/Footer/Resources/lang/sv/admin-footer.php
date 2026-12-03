<?php

return [
    'title' => 'Sidfot',
    'description' => 'Hantera sidfotsobjekt och sociala länkar',
    'tabs' => [
        'main_elements' => 'Huvudobjekt',
        'social' => 'Sociala nätverk',
    ],
    'table' => [
        'title' => 'Titel',
        'icon' => 'Ikon',
        'url' => 'URL',
        'actions' => 'Åtgärder',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Huvudlänkar',
            'description' => 'Denna sida listar alla skapade sidfotsobjekt i Flute',
        ],
        'social_links' => [
            'title' => 'Sociala länkar i sidfot',
            'description' => 'Denna sida listar alla sociala nätverk som visas i webbplatsens sidfot',
        ],
    ],
    'buttons' => [
        'create' => 'Skapa',
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Skapa sidfotsobjekt',
            'edit_title' => 'Redigera sidfotsobjekt',
            'fields' => [
                'title' => [
                    'label' => 'Titel',
                    'placeholder' => 'Ange objekttitel',
                    'help' => 'Sidfotsobjektets titel',
                ],
                'icon' => [
                    'label' => 'Ikon',
                    'placeholder' => 'Ange ikon (t.ex. sl.linear.home)',
                    'help' => 'Ikonidentifierare (valfritt)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Ange URL (t.ex. /contact)',
                    'help' => 'Länkadress. Lämna tom om objektet har underordnade.',
                ],
                'new_tab' => [
                    'label' => 'Öppna i ny flik',
                    'help' => 'Fungerar endast om URL är angiven',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Skapa socialt nätverk',
            'edit_title' => 'Redigera socialt nätverk',
            'fields' => [
                'name' => [
                    'label' => 'Namn',
                    'placeholder' => 'Ange namn på socialt nätverk',
                    'help' => 'Socialt nätverksnamn (t.ex. Discord)',
                ],
                'icon' => [
                    'label' => 'Ikon',
                    'placeholder' => 'Ange ikon (t.ex. si.brands.discord)',
                    'help' => 'Ikonidentifierare, t.ex. "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Ange URL (t.ex. https://discord.gg/yourpage)',
                    'help' => 'Länk till din sida på det sociala nätverket',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Är du säker på att du vill ta bort detta sidfotsobjekt?',
        'delete_social' => 'Är du säker på att du vill ta bort detta sociala nätverk?',
    ],
    'messages' => [
        'url_invalid' => 'En länk börjar med /, # eller https://',
        'url_required' => 'En länk krävs',
        'invalid_sort_data' => 'Ogiltig sorteringsdata.',
        'item_created' => 'Sidfotsobjekt skapat framgångsrikt.',
        'item_updated' => 'Sidfotsobjekt uppdaterat framgångsrikt.',
        'item_deleted' => 'Sidfotsobjekt borttaget framgångsrikt.',
        'item_not_found' => 'Sidfotsobjekt hittades inte.',
        'social_created' => 'Socialt nätverk skapat framgångsrikt.',
        'social_updated' => 'Socialt nätverk uppdaterat framgångsrikt.',
        'social_deleted' => 'Socialt nätverk borttaget framgångsrikt.',
        'social_not_found' => 'Socialt nätverk hittades inte.',
        'item_has_children' => 'Det går inte att ta bort sidfotsobjektet eftersom det har underordnade element.',
    ],
    'empty' => [
        'title' => 'Inga sidfotsobjekt',
        'sub' => 'Skapa objekt som visas i webbplatsens sidfot',
        'socials' => [
            'title' => 'Inga sociala länkar',
            'sub' => 'Lägg till länkar till dina sociala nätverk',
        ],
    ],
    'position' => 'Ordning',
    'nothing_selected' => 'Inget valt.',
    'items_tab' => 'Huvudobjekt',
    'socials_tab' => 'Sociala nätverk',
    'add_item' => 'Lägg till objekt',
    'add_social' => 'Lägg till social',
    'reorder_note_title' => 'Dra för att ändra ordning',
    'reorder_note_text' => 'Dra objekt i handtaget för att ändra ordningen, eller släpp ett på ett annat för att nästla det (upp till två nivåer). Ändringarna sparas automatiskt.',
    'tree_empty' => 'Inga sidfotsobjekt ännu. Använd "Lägg till objekt" för att skapa ett.',
    'preview' => [
        'title' => 'Förhandsgranskning av sidfot',
    ],
];
