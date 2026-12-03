<?php

return [
    'title' => 'Stopka',
    'description' => 'Zarządzaj elementami stopki i linkami do mediów społecznościowych',
    'tabs' => [
        'main_elements' => 'Główne elementy',
        'social' => 'Media społecznościowe',
    ],
    'table' => [
        'title' => 'Tytuł',
        'icon' => 'Ikona',
        'url' => 'URL',
        'actions' => 'Akcje',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Główne linki',
            'description' => 'Ta strona zawiera listę wszystkich utworzonych elementów stopki w Flute',
        ],
        'social_links' => [
            'title' => 'Linki do mediów społecznościowych w stopce',
            'description' => 'Ta strona zawiera listę wszystkich mediów społecznościowych wyświetlanych w stopce strony',
        ],
    ],
    'buttons' => [
        'create' => 'Utwórz',
        'edit' => 'Edytuj',
        'delete' => 'Usuń',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Utwórz element stopki',
            'edit_title' => 'Edytuj element stopki',
            'fields' => [
                'title' => [
                    'label' => 'Tytuł',
                    'placeholder' => 'Wprowadź tytuł elementu',
                    'help' => 'Tytuł elementu stopki',
                ],
                'icon' => [
                    'label' => 'Ikona',
                    'placeholder' => 'Wprowadź ikonę (np. sl.linear.home)',
                    'help' => 'Identyfikator ikony (opcjonalnie)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Wprowadź URL (np. /contact)',
                    'help' => 'Adres linku. Pozostaw puste, jeśli element ma elementy podrzędne.',
                ],
                'new_tab' => [
                    'label' => 'Otwórz w nowej karcie',
                    'help' => 'Działa tylko po ustawieniu URL',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Utwórz medium społecznościowe',
            'edit_title' => 'Edytuj medium społecznościowe',
            'fields' => [
                'name' => [
                    'label' => 'Nazwa',
                    'placeholder' => 'Wprowadź nazwę medium społecznościowego',
                    'help' => 'Nazwa medium społecznościowego (np. Discord)',
                ],
                'icon' => [
                    'label' => 'Ikona',
                    'placeholder' => 'Wprowadź ikonę (np. si.brands.discord)',
                    'help' => 'Identyfikator ikony, np. "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Wprowadź URL (np. https://discord.gg/yourpage)',
                    'help' => 'Link do Twojej strony w mediach społecznościowych',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Czy na pewno chcesz usunąć ten element stopki?',
        'delete_social' => 'Czy na pewno chcesz usunąć to medium społecznościowe?',
    ],
    'messages' => [
        'url_invalid' => 'Link zaczyna się od /, # lub https://',
        'url_required' => 'Link jest wymagany',
        'invalid_sort_data' => 'Nieprawidłowe dane sortowania.',
        'item_created' => 'Element stopki został utworzony.',
        'item_updated' => 'Element stopki został zaktualizowany.',
        'item_deleted' => 'Element stopki został usunięty.',
        'item_not_found' => 'Nie znaleziono elementu stopki.',
        'social_created' => 'Medium społecznościowe zostało utworzone.',
        'social_updated' => 'Medium społecznościowe zostało zaktualizowane.',
        'social_deleted' => 'Medium społecznościowe zostało usunięte.',
        'social_not_found' => 'Nie znaleziono medium społecznościowego.',
        'item_has_children' => 'Nie można usunąć elementu stopki, ponieważ ma elementy podrzędne.',
    ],
    'empty' => [
        'title' => 'Brak elementów stopki',
        'sub' => 'Utwórz elementy do wyświetlenia w stopce strony',
        'socials' => [
            'title' => 'Brak linków do mediów społecznościowych',
            'sub' => 'Dodaj linki do swoich mediów społecznościowych',
        ],
    ],
    'position' => 'Kolejność',
    'nothing_selected' => 'Nic nie wybrano.',
    'items_tab' => 'Główne elementy',
    'socials_tab' => 'Sieci społecznościowe',
    'add_item' => 'Dodaj element',
    'add_social' => 'Dodaj sieć społecznościową',
    'reorder_note_title' => 'Przeciągnij, aby zmienić kolejność',
    'reorder_note_text' => 'Przeciągnij elementy za uchwyt, aby zmienić ich kolejność, lub upuść jeden na drugi, aby go zagnieździć (do dwóch poziomów). Zmiany zapisują się automatycznie.',
    'tree_empty' => 'Nie ma jeszcze elementów stopki. Użyj „Dodaj element”, aby go utworzyć.',
    'preview' => [
        'title' => 'Podgląd stopki',
    ],
];
