<?php

return [
    'title' => [
        'list' => 'Avatar-Rahmen',
        'description' => 'Dekorative Overlays, die Nutzer um ihren Avatar legen können.',
        'create' => 'Rahmen hinzufügen',
        'edit' => 'Rahmen bearbeiten',
    ],
    'kinds' => [
        'packs_tab' => 'Pakete',
        'frame' => [
            'tab' => 'Avatar-Rahmen',
            'title' => 'Avatar-Rahmen',
            'description' => 'Dekorative Overlays, die Nutzer um ihren Avatar legen können.',
            'create' => 'Rahmen hinzufügen',
            'edit' => 'Rahmen bearbeiten',
            'image_help' => 'Ein PNG mit transparentem Zentrum, das den Rand des Avatars verziert.',
        ],
        'profile_frame' => [
            'tab' => 'Profilrahmen',
            'title' => 'Profilrahmen',
            'description' => 'Verzierung um die gesamte Profilkarte; sie ragt über die Kartenränder hinaus.',
            'create' => 'Profilrahmen hinzufügen',
            'edit' => 'Profilrahmen bearbeiten',
            'image_help' => 'Ein quadratisches PNG/WebP/SVG mit transparentem Zentrum, in 3×3 aufgeteilt: Ecken werden nie skaliert und Kantenmitten wiederholt, sodass es zu einer Karte beliebiger Höhe passt. Halte die Grafik im äußeren Drittel jeder Seite.',
        ],
        'effect' => [
            'tab' => 'Effekte',
            'title' => 'Profil-Effekte',
            'description' => 'Eine Animation, die über der Profilkarte abgespielt wird.',
            'create' => 'Effekt hinzufügen',
            'edit' => 'Effekt bearbeiten',
            'image_help' => 'Ein animiertes APNG/GIF/WebP in der Größe einer Profilkarte.',
        ],
        'nick_style' => [
            'tab' => 'Namensstile',
            'title' => 'Namensstile',
            'description' => 'Wie ein Anzeigename aussieht: Verlauf, Leuchten, Animation, Schrift.',
            'create' => 'Stil hinzufügen',
            'edit' => 'Stil bearbeiten',
        ],
    ],
    'empty' => 'Hier ist noch nichts.',
    'empty_hint' => 'Füge dein eigenes Element hinzu oder installiere ein fertiges Paket.',
    'empty_packs' => 'Paket installieren',
    'empty_hint_nick' => 'Füge den ersten Nickname-Stil hinzu.',
    'unpaid' => [
        'title' => 'Kostenpflichtige Elemente können nicht gekauft werden',
        'text' => 'Elemente werden vom Guthaben gekauft, und es gibt noch keine Möglichkeit, es aufzuladen: Es ist keine Zahlungsmethode verbunden.',
        'action' => 'Zahlungen verbinden',
    ],
    'hub' => [
        'title' => 'Kosmetik',
    ],
    'buttons' => [
        'add' => 'Hinzufügen',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
        'toggle' => 'Aktivieren / deaktivieren',
    ],
    'confirms' => [
        'delete' => 'Löschen? Nutzer, die es ausgerüstet haben, verlieren es.',
    ],
    'stats' => [
        'total' => 'Gesamt',
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'sales' => 'Verkäufe',
        'revenue' => 'Umsatz',
    ],
    'status' => [
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'no_file' => 'Datei nicht hochgeladen',
    ],
    'price' => [
        'free' => 'Kostenlos',
    ],
    'fields' => [
        'name' => [
            'label' => 'Name',
            'placeholder' => 'Zum Beispiel: Goldener Rahmen',
        ],
        'image' => [
            'label' => 'Bild',
            'help' => 'Ein PNG mit transparentem Zentrum, das den Rand des Avatars verziert.',
        ],
        'preview' => [
            'label' => 'Vorschau',
            'hint' => 'Wie der Name im dunklen und im hellen Website-Theme aussieht. Blau steht für eine Rollenfarbe: Sie bleibt, wenn der Stil keine eigene Farbe festlegt.',
        ],
        'slug' => [
            'label' => 'Code',
            'help' => 'Wird automatisch aus dem Namen befüllt. Lateinische Buchstaben, Ziffern und Bindestriche; auf der Website wird daraus die Klasse .nick-style--code.',
        ],
        'css' => [
            'label' => 'Eigenes CSS',
            'help' => 'Für alle, die sich mit CSS auskennen. Entweder einfache Deklarationen (color: …; text-shadow: …) oder Regeln mit „&“ für den Namen selbst: & { … }, &::before { … }, @keyframes, @media. Alles andere wird verworfen. Die Namensfarbe des Nutzers ist currentColor; ändere die Füllung mit -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Schrift',
            'inherit' => 'Website-Standard',
        ],
        'sort' => [
            'label' => 'Reihenfolge',
            'help' => 'Kleinere Zahlen erscheinen weiter oben in der Liste.',
        ],
        'price' => [
            'label' => 'Preis',
            'help' => '0 = für alle kostenlos. Andernfalls wird der Artikel mit Guthaben gekauft oder von einem Admin vergeben.',
        ],
        'owners' => [
            'label' => 'Besitzer',
        ],
        'revenue' => [
            'label' => 'Umsatz',
        ],
        'active' => [
            'label' => 'Aktiv',
            'help' => 'Inaktive Artikel bleiben im Katalog, können aber nicht ausgerüstet werden.',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'look' => [
            'label' => 'Aussehen',
            'color' => 'Eine Farbe',
            'gradient' => 'Verlauf',
            'animation' => 'Animation',
            'custom' => 'Eigenes CSS',
        ],
        'solid_color' => [
            'label' => 'Namensfarbe',
        ],
        'grad_from' => [
            'label' => 'Startfarbe',
        ],
        'grad_to' => [
            'label' => 'Endfarbe',
        ],
        'grad_dir' => [
            'label' => 'Richtung',
            'right' => '→ Rechts',
            'down' => '↓ Unten',
            'diagonal' => '↘ Diagonal',
        ],
        'anim' => [
            'label' => 'Welche Animation',
            'shimmer' => 'Schimmern',
            'pulse' => 'Leuchten',
            'rainbow' => 'Regenbogen',
        ],
        'anim_color' => [
            'label' => 'Hauptfarbe',
        ],
        'anim_color2' => [
            'label' => 'Akzentfarbe',
        ],
        'more' => [
            'hint' => 'Eigenes CSS, Code und Position in der Liste',
        ],
        'created_at' => [
            'label' => 'Erstellt',
        ],
    ],
    'grant' => [
        'user' => 'Spieler',
        'grant' => [
            'title' => 'An einen Spieler vergeben',
            'description' => 'Der Spieler kann „:name“ tragen, ohne ihn zu kaufen.',
            'submit' => 'Vergeben',
        ],
        'revoke' => [
            'title' => 'Einem Spieler entziehen',
            'description' => 'Der Spieler verliert „:name“; ein gekaufter Artikel, den er trug, wird abgelegt.',
            'submit' => 'Entziehen',
        ],
        'no_user' => 'Wähle einen Spieler.',
        'granted' => 'Vergeben: :name.',
        'revoked' => 'Artikel zurückgenommen.',
        'not_owned' => 'Der Spieler besitzt diesen Artikel nicht.',
    ],
    'missing' => [
        'text' => 'Für :count dieser Artikel fehlen Dateien, daher sehen Spieler nichts. Lade die Dateien im Tab „Packs“ herunter.',
        'action' => 'Packs öffnen',
    ],
    'ai' => [
        'title' => 'Mit KI generieren',
        'hint' => 'Beschreibe einen Stil und Flute AI schlägt Varianten vor',
        'prompt' => 'Gewünschter Stil',
        'placeholder' => 'Zum Beispiel: Neonviolett mit Schimmern',
        'colors' => 'Farben (optional)',
        'add_color' => 'Farbe',
        'remove_color' => 'Farbe entfernen',
        'generate' => 'Generieren',
        'again' => 'Weitere Varianten',
        'refine' => 'Verfeinern',
        'refine_placeholder' => 'Zum Beispiel: mach es heller',
        'busy' => 'Flute AI arbeitet an Varianten…',
        'pick' => 'Wähle eine Variante, um die Felder unten auszufüllen, und lege dann wie gewohnt den Preis und den Rest fest.',
        'picked' => 'Variante ins Formular übernommen. Prüfe das CSS und speichere.',
        'halo' => 'Eine Kontur wurde hinzugefügt, damit der Name in beiden Themes lesbar ist.',
        'prompt_required' => 'Beschreibe den gewünschten Stil.',
        'failed' => 'Konnte gerade nicht generiert werden. Versuch es gleich noch einmal.',
        'nothing_safe' => 'Keine Variante hat die Sicherheits- und Lesbarkeitsprüfung bestanden. Versuch es erneut oder formuliere die Anfrage anders.',
    ],
    'messages' => [
        'nothing_selected' => 'Nichts ausgewählt',
        'created' => 'Hinzugefügt.',
        'updated' => 'Gespeichert.',
        'deleted' => 'Gelöscht.',
        'not_found' => 'Nicht gefunden.',
        'name_required' => 'Ein Name ist erforderlich.',
        'image_required' => 'Ein Bild ist erforderlich.',
        'image_invalid' => 'Lade ein Bild hoch oder füge einen Link dazu ein.',
        'slug_invalid' => 'Nur lateinische Buchstaben, Ziffern und Bindestriche.',
        'slug_taken' => 'Dieser Code wird bereits verwendet.',
        'css_too_long' => 'Das CSS ist zu lang.',
        'css_empty' => 'Nach der Prüfung ist vom CSS nichts übrig geblieben. Überprüfe Selektoren und Eigenschaften.',
        'look_not_built' => 'Der Stil wurde nicht erstellt. Wähle das Aussehen erneut oder lade die Seite neu.',
        'font_invalid' => 'Unbekannte Schriftart.',
    ],
];
