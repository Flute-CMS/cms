<?php

return [
    'title' => 'Meldungen & Anfragen',
    'description' => 'Alles, was auf einen Moderator wartet: Meldungen, Anfragen, Bewerbungen und Inhalte zur Prüfung',
    'open_desk' => 'Moderationsbereich',
    'columns' => [
        'item' => 'Eintrag',
        'author' => 'Von',
        'state' => 'Status',
        'age' => 'Wann',
        'claim' => 'Bearbeitet von',
    ],
    'claim' => [
        'free' => 'Nicht zugewiesen',
        'taken' => 'In Bearbeitung',
        'mine' => 'Meine',
    ],
    'urgent' => 'Dringend',
    'waiting' => 'Wartend',
    'empty' => [
        'items' => 'Hier ist nichts offen, alles erledigt.',
        'no_sources_title' => 'Noch keine Warteschlangen',
        'no_sources_text' => 'Diese Liste füllt sich, sobald du ein Modul mit Meldungen, Anfragen oder Bewerbungen installierst.',
        'no_sources_action' => 'Katalog öffnen',
        'no_access_title' => 'Kein Zugriff auf eine Warteschlange',
        'no_access_text' => 'Deine Rolle hat keine Berechtigung für eine Warteschlange. Bitte den Projektinhaber, dir eine zu erteilen.',
        'foreign_title' => 'Kein Zugriff auf diese Warteschlange',
        'foreign_text' => 'Deine Rolle hat keine Berechtigung dafür. Deine eigenen Warteschlangen bleiben dir weiterhin offen.',
        'foreign_back' => 'Zurück zu meinen Warteschlangen',
    ],
    'done' => 'Fertig',
    'gone' => 'Dieser Eintrag ist bereits bearbeitet oder für dich nicht verfügbar.',
    'bulk_done' => 'Bearbeitet: :done. Übersprungen: :skipped.',
    'none_selected' => 'Wähle mindestens einen Eintrag aus.',
];
