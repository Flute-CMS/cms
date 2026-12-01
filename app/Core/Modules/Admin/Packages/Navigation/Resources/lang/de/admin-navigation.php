<?php

return [
    'title' => 'Navigation',
    'description' => 'Diese Seite listet alle in Flute erstellten Navigationseinträge auf',
    'reorder_hint' => 'Ziehe Einträge am Griff, um sie neu anzuordnen, oder lege einen auf einen anderen, um ihn unterzuordnen (bis zu drei Ebenen). Du kannst auch die Pfeile nach oben/unten verwenden. Änderungen werden automatisch gespeichert.',
    'preview' => [
        'title' => 'Vorschau der Navigationsleiste',
    ],
    'table' => [
        'title' => 'Titel',
        'actions' => 'Aktionen',
    ],
    'buttons' => [
        'create' => 'Eintrag erstellen',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
        'move_up' => 'Nach oben verschieben',
        'move_down' => 'Nach unten verschieben',
    ],
    'fields' => [
        'parent' => [
            'label' => 'Übergeordneter Eintrag',
            'help' => 'Ordne diesen Eintrag einem anderen unter. Leer lassen für einen Eintrag der obersten Ebene.',
            'none' => 'Kein übergeordneter Eintrag (oberste Ebene)',
        ],
    ],
    'modal' => [
        'item' => [
            'create_title' => 'Navigationseintrag erstellen',
            'edit_title' => 'Navigationseintrag bearbeiten',
            'fields' => [
                'title' => [
                    'label' => 'Titel',
                    'placeholder' => 'Titel des Eintrags eingeben',
                    'help' => 'Titel des Navigationseintrags',
                ],
                'description' => [
                    'label' => 'Beschreibung',
                    'placeholder' => 'Beschreibung des Eintrags eingeben (optional)',
                    'help' => 'Optionale Beschreibung für den Navigationseintrag',
                ],
                'url' => [
                    'label' => 'URL',
                    'placeholder' => 'URL eingeben (z. B. /home)',
                    'help' => 'Linkadresse. Leer lassen, wenn der Eintrag Untereinträge hat.',
                ],
                'new_tab' => [
                    'label' => 'In neuem Tab öffnen',
                    'help' => 'Funktioniert nur, wenn eine URL gesetzt ist',
                ],
                'icon' => [
                    'label' => 'Symbol',
                    'placeholder' => 'Symbol eingeben (z. B. sl.linear.home-2)',
                ],
                'visibility_auth' => [
                    'label' => 'Sichtbarkeit',
                    'help' => 'Wer diesen Navigationseintrag sehen kann',
                    'options' => [
                        'all' => 'Alle',
                        'guests' => 'Nur Gäste',
                        'logged_in' => 'Nur angemeldete Nutzer',
                    ],
                ],
                'visibility' => [
                    'label' => 'Anzeigetyp',
                    'help' => 'Wo dieser Eintrag angezeigt wird',
                    'options' => [
                        'all' => 'Alle',
                        'desktop' => 'Nur Desktop',
                        'mobile' => 'Nur Mobil',
                    ],
                ],
            ],
            'roles' => [
                'title' => 'Rollen',
                'help' => 'Welche Rollen diesen Eintrag sehen können. Wenn keine ausgewählt ist, ist er für alle Nutzer sichtbar',
            ],
        ],
    ],
    'confirms' => [
        'delete_item' => 'Möchtest du diesen Navigationseintrag wirklich löschen?',
    ],
    'messages' => [
        'url_invalid' => 'Ein Link beginnt mit /, # oder https://',
        'invalid_sort_data' => 'Ungültige Sortierdaten.',
        'item_created' => 'Navigationseintrag erstellt.',
        'item_updated' => 'Navigationseintrag aktualisiert.',
        'item_deleted' => 'Navigationseintrag gelöscht.',
        'item_not_found' => 'Navigationseintrag nicht gefunden.',
        'item_has_children' => 'Eintrag mit Untereinträgen kann nicht gelöscht werden.',
        'reordered' => 'Navigationsreihenfolge aktualisiert.',
        'parent_locked' => 'Dieser Eintrag befindet sich in einem Menüeintrag für eine höhere Rolle. Nur jemand mit diesem Rang kann ihn herausverschieben.',
        'delete_locked' => 'Gespeichert. Einträge für eine höhere Rolle wurden beibehalten: :items. Nur jemand mit diesem Rang kann sie löschen.',
        'too_deep' => 'Nicht gespeichert. «:item» enthält Einträge für eine höhere Rolle, und an dieser Stelle wären sie mehr als :levels Ebenen tief. Verschiebe «:item» weiter nach oben.',
    ],
    'empty' => [
        'title' => 'Keine Navigationseinträge',
        'sub' => 'Erstelle Einträge, um die Seitennavigation aufzubauen',
    ],
];
