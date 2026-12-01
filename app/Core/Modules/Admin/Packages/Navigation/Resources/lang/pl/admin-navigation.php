<?php

return [
    'title' => 'Nawigacja',
    'description' => 'Ta strona zawiera wszystkie elementy nawigacji utworzone w Flute',
    'reorder_hint' => 'Przeciągnij elementy za uchwyt, aby zmienić ich kolejność, lub upuść jeden na drugi, aby go zagnieździć (do trzech poziomów). Możesz też użyć strzałek w górę/w dół. Zmiany zapisują się automatycznie.',
    'preview' => [
        'title' => 'Podgląd paska nawigacji',
    ],
    'table' => [
        'title' => 'Tytuł',
        'actions' => 'Akcje',
    ],
    'buttons' => [
        'create' => 'Utwórz element',
        'edit' => 'Edytuj',
        'delete' => 'Usuń',
        'move_up' => 'Przenieś w górę',
        'move_down' => 'Przenieś w dół',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Element nadrzędny',
            'help' => 'Zagnieźdź ten element pod innym. Pozostaw puste dla elementu najwyższego poziomu.',
            'none' => 'Brak elementu nadrzędnego (najwyższy poziom)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Utwórz element nawigacji',
            'edit_title' => 'Edytuj element nawigacji',
            'fields' => [
                'title' => [
                    'label' => 'Tytuł',
                    'placeholder' => 'Wpisz tytuł elementu',
                    'help' => 'Tytuł elementu nawigacji',
                ],
                'description' => [
                    'label' => 'Opis',
                    'placeholder' => 'Wpisz opis elementu (opcjonalnie)',
                    'help' => 'Opcjonalny opis elementu nawigacji',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'Wpisz URL (np. /home)',
                    'help' => 'Adres linku. Pozostaw puste, jeśli element ma elementy podrzędne.',
                ],
                'new_tab' => [
                    'label' => 'Otwórz w nowej karcie',
                    'help' => 'Działa tylko po ustawieniu URL',
                ],
                'icon' => [
                    'label' => 'Ikona',
                    'placeholder' => 'Wpisz ikonę (np. sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Widoczność',
                    'help' => 'Kto może widzieć ten element nawigacji',
                    'options' => [
                        'all' => 'Wszyscy',
                        'guests' => 'Tylko goście',
                        'logged_in' => 'Tylko zalogowani',
                    ],
                ],
                'visibility' => [
                    'label' => 'Typ wyświetlania',
                    'help' => 'Gdzie ten element będzie wyświetlany',
                    'options' => [
                        'all' => 'Wszędzie',
                        'desktop' => 'Tylko komputer',
                        'mobile' => 'Tylko telefon',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Role',
                'help' => 'Które role mogą widzieć ten element. Jeśli żadna nie jest wybrana, element jest widoczny dla wszystkich użytkowników',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Czy na pewno chcesz usunąć ten element nawigacji?',
    ],
    'messages' => [
        'url_invalid' => 'Link zaczyna się od /, # lub https://',
        'invalid_sort_data' => 'Nieprawidłowe dane sortowania.',
        'item_created' => 'Element nawigacji został utworzony.',
        'item_updated' => 'Element nawigacji został zaktualizowany.',
        'item_deleted' => 'Element nawigacji został usunięty.',
        'item_not_found' => 'Nie znaleziono elementu nawigacji.',
        'item_has_children' => 'Nie można usunąć elementu z elementami podrzędnymi.',
        'reordered' => 'Kolejność nawigacji została zaktualizowana.',
        'parent_locked' => 'Ten element znajduje się w elemencie menu dla wyższej roli. Tylko osoba o tej randze może go stamtąd przenieść.',
        'delete_locked' => 'Zapisano. Zachowano elementy dla wyższej roli: :items. Tylko osoba o tej randze może je usunąć.',
        'too_deep' => 'Nie zapisano. «:item» zawiera elementy dla wyższej roli, a w tym miejscu byłyby one zagnieżdżone głębiej niż :levels poziomów. Przenieś «:item» wyżej.',
    ],
    'empty' => [
        'title' => 'Brak elementów nawigacji',
        'sub' => 'Utwórz elementy, aby zbudować nawigację strony',
    ],
];
