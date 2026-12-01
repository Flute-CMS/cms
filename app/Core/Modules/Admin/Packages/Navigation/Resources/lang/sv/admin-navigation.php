<?php

return [
    'title' => 'Navigering',
    'description' => 'Denna sida listar alla navigationsobjekt skapade i Flute',
    'reorder_hint' => 'Dra objekten i handtaget för att ändra ordning, eller släpp ett objekt på ett annat för att nästla det (upp till tre nivåer). Du kan också använda upp-/nerpilarna. Ändringarna sparas automatiskt.',
    'preview' => [
        'title' => 'Förhandsvisning av navigeringsfält',
    ],
    'table' => [
        'title' => 'Titel',
        'actions' => 'Åtgärder',
    ],
    'buttons' => [
        'create' => 'Skapa objekt',
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
        'move_up' => 'Flytta upp',
        'move_down' => 'Flytta ner',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Överordnat objekt',
            'help' => 'Nästla det här objektet under ett annat. Lämna tomt för ett objekt på översta nivån.',
            'none' => 'Inget överordnat objekt (översta nivån)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Skapa navigationsobjekt',
            'edit_title' => 'Redigera navigationsobjekt',
            'fields' => [
                'title' => [
                    'label' => 'Titel',
                    'placeholder' => 'Ange objekttitel',
                    'help' => 'Navigationsobjektets titel',
                ],
                'description' => [
                    'label' => 'Beskrivning',
                    'placeholder' => 'Ange objektbeskrivning (valfritt)',
                    'help' => 'Valfri beskrivning för navigationsobjektet',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Ange URL (t.ex. /home)',
                    'help' => 'Länkadress. Lämna tom om objektet har underordnade.',
                ],
                'new_tab' => [
                    'label' => 'Öppna i ny flik',
                    'help' => 'Fungerar endast om URL är angiven',
                ],
                'icon' => [
                    'label' => 'Ikon',
                    'placeholder' => 'Ange ikon (t.ex. sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Synlighet',
                    'help' => 'Vem kan se detta navigationsobjekt',
                    'options' => [
                        'all' => 'Alla',
                        'guests' => 'Endast gäster',
                        'logged_in' => 'Endast inloggade',
                    ],
                ],
                'visibility' => [
                    'label' => 'Visningstyp',
                    'help' => 'Var detta objekt kommer att visas',
                    'options' => [
                        'all' => 'Alla',
                        'desktop' => 'Endast desktop',
                        'mobile' => 'Endast mobil',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Roller',
                'help' => 'Vilka roller kan se detta objekt. Om ingen är vald, synlig för alla användare',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Är du säker på att du vill ta bort detta navigationsobjekt?',
    ],
    'messages' => [
        'url_invalid' => 'En länk börjar med /, # eller https://',
        'invalid_sort_data' => 'Ogiltig sorteringsdata.',
        'item_created' => 'Navigationsobjekt skapat framgångsrikt.',
        'item_updated' => 'Navigationsobjekt uppdaterat framgångsrikt.',
        'item_deleted' => 'Navigationsobjekt borttaget framgångsrikt.',
        'item_not_found' => 'Navigationsobjekt hittades inte.',
        'item_has_children' => 'Det går inte att ta bort ett objekt som har underordnade objekt.',
        'reordered' => 'Navigeringsordningen har uppdaterats.',
        'parent_locked' => 'Det här objektet ligger i ett menyobjekt för en högre roll. Endast någon med den rollen kan flytta ut det.',
        'delete_locked' => 'Sparat. Objekt för en högre roll behölls: :items. Endast någon med den rollen kan ta bort dem.',
        'too_deep' => 'Inte sparat. «:item» innehåller objekt för en högre roll, och på den här platsen skulle de bli mer än :levels nivåer djupa. Placera «:item» högre upp.',
    ],
    'empty' => [
        'title' => 'Inga navigeringsobjekt',
        'sub' => 'Skapa objekt för att bygga webbplatsens navigering',
    ],
];
