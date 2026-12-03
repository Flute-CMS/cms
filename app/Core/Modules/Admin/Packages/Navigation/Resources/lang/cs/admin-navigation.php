<?php

return [
    'title' => 'Navigace',
    'description' => 'Tato stránka zobrazuje všechny vytvořené položky navigace ve Flute',
    'reorder_hint' => 'Přetáhněte položky za úchyt pro změnu pořadí, nebo jednu přetáhněte na druhou a vnořte ji (až do tří úrovní). Můžete použít i šipky nahoru/dolů. Změny se ukládají automaticky.',
    'preview' => [
        'title' => 'Náhled navigační lišty',
    ],
    'table' => [
        'title' => 'Název',
        'actions' => 'Akce',
    ],
    'buttons' => [
        'create' => 'Vytvořit položku',
        'edit' => 'Upravit',
        'delete' => 'Smazat',
        'move_up' => 'Přesunout nahoru',
        'move_down' => 'Přesunout dolů',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Nadřazená položka',
            'help' => 'Vnořte tuto položku pod jinou. Ponechte prázdné pro položku nejvyšší úrovně.',
            'none' => 'Bez nadřazené (nejvyšší úroveň)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Vytvořit položku navigace',
            'edit_title' => 'Upravit položku navigace',
            'fields' => [
                'title' => [
                    'label' => 'Název',
                    'placeholder' => 'Zadejte název položky',
                    'help' => 'Název položky navigace',
                ],
                'description' => [
                    'label' => 'Popis',
                    'placeholder' => 'Zadejte popis položky (nepovinné)',
                    'help' => 'Volitelný popis pro položku navigace',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Zadejte URL (např. /home)',
                    'help' => 'Adresa odkazu. Nechte prázdné, pokud položka obsahuje podřízené položky.',
                ],
                'new_tab' => [
                    'label' => 'Otevřít v nové záložce',
                    'help' => 'Funguje pouze pokud je zadána URL',
                ],
                'icon' => [
                    'label' => 'Ikona',
                    'placeholder' => 'Zadejte ikonu (např. sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Viditelnost',
                    'help' => 'Kdo může vidět tuto položku navigace',
                    'options' => [
                        'all' => 'Všichni',
                        'guests' => 'Pouze hosté',
                        'logged_in' => 'Pouze přihlášení',
                    ],
                ],
                'visibility' => [
                    'label' => 'Typ zobrazení',
                    'help' => 'Kde bude položka zobrazena',
                    'options' => [
                        'all' => 'Všude',
                        'desktop' => 'Pouze desktop',
                        'mobile' => 'Pouze mobil',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Role',
                'help' => 'Které role mohou vidět tuto položku. Pokud není vybráno nic, je viditelná všem uživatelům',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Opravdu chcete smazat tuto položku navigace?',
    ],
    'messages' => [
        'url_invalid' => 'Odkaz začíná na /, # nebo https://',
        'invalid_sort_data' => 'Neplatná data řazení.',
        'item_created' => 'Položka navigace byla úspěšně vytvořena.',
        'item_updated' => 'Položka navigace byla úspěšně aktualizována.',
        'item_deleted' => 'Položka navigace byla úspěšně smazána.',
        'item_not_found' => 'Položka navigace nebyla nalezena.',
        'item_has_children' => 'Položku s podřízenými prvky nelze smazat.',
        'reordered' => 'Pořadí navigace bylo aktualizováno.',
        'parent_locked' => 'Tato položka je uvnitř položky menu pro vyšší roli. Přesunout ji ven může jen někdo s touto rolí.',
        'delete_locked' => 'Uloženo. Položky pro vyšší roli byly ponechány: :items. Smazat je může jen někdo s touto rolí.',
        'too_deep' => 'Neuloženo. «:item» obsahuje položky pro vyšší roli a na tomto místě by byly více než :levels úrovní hluboko. Umístěte «:item» výše.',
    ],
    'empty' => [
        'title' => 'Žádné navigační položky',
        'sub' => 'Vytvořte položky a sestavte navigaci webu',
    ],
];
