<?php

return [
    'title' => 'Footer',
    'description' => 'Footer-Elemente und Social-Links verwalten',
    'tabs' => [
        'main_elements' => 'Hauptelemente',
        'social' => 'Soziale Netzwerke',
    ],
    'table' => [
        'title' => 'Titel',
        'icon' => 'Icon',
        'url' => 'URL',
        'actions' => 'Aktionen',
    ],
    'sections' => [
        'main_links' => [
            'title' => 'Hauptlinks',
            'description' => 'Diese Seite listet alle erstellten Footer-Elemente in Flute auf',
        ],
        'social_links' => [
            'title' => 'Footer-Social-Links',
            'description' => 'Diese Seite listet alle sozialen Netzwerke auf, die im Footer der Website angezeigt werden',
        ],
    ],
    'buttons' => [
        'create' => 'Erstellen',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
    ],
    'modal' => [
        'footer_item' => [
            'create_title' => 'Footer-Element erstellen',
            'edit_title' => 'Footer-Element bearbeiten',
            'fields' => [
                'title' => [
                    'label' => 'Titel',
                    'placeholder' => 'Titel des Elements eingeben',
                    'help' => 'Titel des Footer-Elements',
                ],
                'icon' => [
                    'label' => 'Icon',
                    'placeholder' => 'Icon eingeben (z. B. sl.linear.home)',
                    'help' => 'Icon-Bezeichner (optional)',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'URL eingeben (z. B. /contact)',
                    'help' => 'Linkadresse. Leer lassen, wenn das Element Unterelemente hat.',
                ],
                'new_tab' => [
                    'label' => 'In neuem Tab öffnen',
                    'help' => 'Funktioniert nur, wenn eine URL gesetzt ist',
                ],
            ],
        ],
        'social' => [
            'create_title' => 'Soziales Netzwerk erstellen',
            'edit_title' => 'Soziales Netzwerk bearbeiten',
            'fields' => [
                'name' => [
                    'label' => 'Name',
                    'placeholder' => 'Namen des sozialen Netzwerks eingeben',
                    'help' => 'Name des sozialen Netzwerks (z. B. Discord)',
                ],
                'icon' => [
                    'label' => 'Icon',
                    'placeholder' => 'Icon eingeben (z. B. si.brands.discord)',
                    'help' => 'Icon-Bezeichner, z. B. "si.brands.discord"',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'URL eingeben (z. B. https://discord.gg/yourpage)',
                    'help' => 'Link zu deiner Seite im sozialen Netzwerk',
                ],
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Möchtest du dieses Footer-Element wirklich löschen?',
        'delete_social' => 'Möchtest du dieses soziale Netzwerk wirklich löschen?',
    ],
    'messages' => [
        'url_invalid' => 'Ein Link beginnt mit /, # oder https://',
        'url_required' => 'Ein Link ist erforderlich',
        'invalid_sort_data' => 'Ungültige Sortierdaten.',
        'item_created' => 'Footer-Element erstellt.',
        'item_updated' => 'Footer-Element aktualisiert.',
        'item_deleted' => 'Footer-Element gelöscht.',
        'item_not_found' => 'Footer-Element nicht gefunden.',
        'social_created' => 'Soziales Netzwerk erstellt.',
        'social_updated' => 'Soziales Netzwerk aktualisiert.',
        'social_deleted' => 'Soziales Netzwerk gelöscht.',
        'social_not_found' => 'Soziales Netzwerk nicht gefunden.',
        'item_has_children' => 'Das Footer-Element kann nicht gelöscht werden, da es Unterelemente enthält.',
    ],
    'empty' => [
        'title' => 'Keine Footer-Elemente',
        'sub' => 'Erstelle Elemente, die im Footer der Website angezeigt werden',
        'socials' => [
            'title' => 'Keine Social-Links',
            'sub' => 'Füge Links zu deinen sozialen Netzwerken hinzu',
        ],
    ],
    'position' => 'Reihenfolge',
    'nothing_selected' => 'Nichts ausgewählt.',
    'items_tab' => 'Hauptelemente',
    'socials_tab' => 'Soziale Netzwerke',
    'add_item' => 'Eintrag hinzufügen',
    'add_social' => 'Soziales Netzwerk hinzufügen',
    'reorder_note_title' => 'Zum Umsortieren ziehen',
    'reorder_note_text' => 'Ziehe Einträge am Griff, um ihre Reihenfolge zu ändern, oder lege einen auf einen anderen, um ihn zu verschachteln (bis zu zwei Ebenen). Änderungen werden automatisch gespeichert.',
    'tree_empty' => 'Noch keine Footer-Einträge. Nutze „Eintrag hinzufügen“, um einen zu erstellen.',
    'preview' => [
        'title' => 'Footer-Vorschau',
    ],
];
