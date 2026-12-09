<?php

return [
    'buttons' => [
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
    ],
    'messages' => [
        'nothing_selected' => 'Nichts ausgewählt',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuth-Anwendungen',
            'description' => 'Andere Websites und Apps, bei denen sich Spieler mit ihrem Konto von dieser Website anmelden können.',
            'create' => 'Anwendung registrieren',
            'edit' => 'Anwendung bearbeiten',
        ],
        'empty' => 'Noch keine OAuth-Anwendungen',
        'empty_hint' => 'Registriere eine App, damit sich Spieler auf einer anderen Website oder über einen Bot mit ihrem Konto hier anmelden können.',
        'buttons' => [
            'add' => 'Anwendung registrieren',
            'regenerate' => 'Secret ersetzen',
        ],
        'confirms' => [
            'regenerate' => 'Das Secret dieser Anwendung ersetzen? Das alte funktioniert sofort nicht mehr.',
            'delete' => 'Diese Anwendung löschen? Spieler können sich dann nicht mehr über sie anmelden.',
        ],
        'reveal' => [
            'title' => 'Kopiere den App-Secret jetzt',
            'text' => 'Das Secret für „:name“ (ID :client_id) wird nur einmal angezeigt. Wenn du es verlierst, kannst du nur ein neues ausstellen.',
        ],
        'stats' => [
            'total' => 'Anwendungen',
            'confidential' => 'Server-Apps',
            'public' => 'Browser- und Mobile-Apps',
        ],
        'type' => [
            'confidential' => 'Server-App',
            'public' => 'Browser- oder Mobile-App',
        ],
        'grants' => [
            'authorization_code' => 'Spieler anmelden',
            'refresh_token' => 'Angemeldet bleiben',
            'client_credentials' => 'Eigenständig arbeiten, ohne Spieler',
        ],
        'scopes' => [
            'openid' => 'Wissen, wer sich angemeldet hat',
            'profile' => 'Name und Avatar sehen',
            'email' => 'E-Mail-Adresse sehen',
        ],
        'fields' => [
            'name' => [
                'label' => 'Name der Anwendung',
                'placeholder' => 'Clan-Website',
                'help' => 'Spieler sehen diesen Namen, wenn die App sie zur Anmeldung auffordert.',
            ],
            'client_id' => [
                'label' => 'Anwendungs-ID',
            ],
            'type' => [
                'label' => 'Art',
            ],
            'scopes' => [
                'label' => 'Worauf die App zugreifen darf',
                'help' => 'Der Spieler sieht diese Liste und stimmt ihr bei der Anmeldung zu.',
            ],
            'grants' => [
                'label' => 'Was die App bei der Anmeldung tun darf',
                'help' => 'Nur ändern, wenn der Entwickler der App darum bittet. Ohne Spieler zu arbeiten ist nur für Server-Apps möglich.',
            ],
            'redirect_uris' => [
                'label' => 'Rücksprungadressen',
                'help' => 'Wohin der Spieler nach der Anmeldung gelangt. Der Entwickler der App gibt sie dir. Gib eine Adresse ein und drücke Enter; die Anmeldung zu jeder anderen Adresse wird abgelehnt.',
            ],
            'confidential' => [
                'label' => 'Art der Anwendung',
                'server' => 'Website oder Bot auf einem Server',
                'public' => 'Browser- oder Mobile-App',
                'help' => 'Eine Website oder ein Bot auf einem Server erhält ein geheimes Passwort, das nach dem Speichern einmal angezeigt wird. Eine Browser- oder Mobile-App kann kein Secret geheim halten und erhält daher keines.',
            ],
            'created_at' => [
                'label' => 'Erstellt',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Füge mindestens eine Rücksprungadresse hinzu, die mit https:// beginnt.',
            'created' => 'Anwendung registriert. Kopiere das Secret jetzt, es wird nur einmal angezeigt.',
            'created_public' => 'Anwendung registriert.',
            'updated' => 'Anwendung aktualisiert.',
            'deleted' => 'Anwendung gelöscht.',
            'not_found' => 'Anwendung nicht gefunden.',
            'secret_rotated' => 'Secret ersetzt. Kopiere es jetzt, es wird nur einmal angezeigt.',
            'public_no_secret' => 'Browser- und Mobile-Apps haben kein Secret, das ersetzt werden könnte.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'Die Website benachrichtigt einen anderen Dienst, wenn hier etwas passiert (eine Zahlung, ein neuer Spieler), damit er reagieren kann: in Discord posten, eine Belohnung ausgeben.',
            'create' => 'Webhook hinzufügen',
            'edit' => 'Webhook bearbeiten',
        ],
        'empty' => 'Noch keine Webhooks',
        'empty_hint' => 'Füge eine Adresse hinzu und wähle aus, welche Ereignisse an sie gemeldet werden.',
        'buttons' => [
            'add' => 'Webhook hinzufügen',
            'test' => 'Test senden',
            'pause' => 'Pausieren',
            'resume' => 'Fortsetzen',
            'rotate' => 'Signaturschlüssel ersetzen',
        ],
        'alerts' => [
            'stopped' => 'Ein Webhook wurde nach Fehlern gestoppt',
            'stopped_text' => 'Die Adresse ist :count Mal in Folge fehlgeschlagen, daher hat die Website das Senden an sie eingestellt. Prüfe die Adresse und setze den Webhook fort.',
            'queue_off' => 'Webhooks werden nicht gesendet',
            'queue_off_text' => 'Die Aufgabenwarteschlange läuft nicht, daher sammeln sich Ereignisse an. Prüfe den Scheduler in der Diagnose.',
            'queue_check' => 'Scheduler öffnen',
        ],
        'confirms' => [
            'delete' => 'Diesen Webhook löschen? Er empfängt sofort keine Ereignisse mehr.',
            'rotate' => 'Signaturschlüssel ersetzen? Der alte funktioniert sofort nicht mehr, aktualisiere also deinen Service.',
        ],
        'reveal' => [
            'title' => 'Kopiere den Signaturschlüssel jetzt',
            'text' => 'Der Schlüssel für :url wird nur einmal angezeigt. Dein Service nutzt ihn, um zu prüfen, ob eine Anfrage von dieser Seite stammt.',
        ],
        'stats' => [
            'total' => 'Adressen',
            'active' => 'Aktiv',
            'paused' => 'Pausiert',
        ],
        'status' => [
            'active' => 'Aktiv',
            'paused' => 'Pausiert',
            'failing' => 'Fehlgeschlagen',
            'failing_hint' => 'Fehlgeschlagene Zustellungen in Folge: :count. Eine erfolgreiche Zustellung setzt den Zähler zurück.',
        ],
        'groups' => [
            'everything' => 'Ganzer Feed',
            'players' => 'Spieler',
            'payments' => 'Zahlungen und Käufe',
            'moderation' => 'Moderation und Kommentare',
        ],
        'failures_count' => ':count Fehlschlag|:count Fehlschläge',
        'http' => [
            'no_response' => 'keine Antwort',
            '2xx' => 'akzeptiert',
            '3xx' => 'Redirect, Webhooks folgen ihm nicht',
            '4xx' => 'die Adresse hat die Anfrage abgelehnt',
            '5xx' => 'Fehler auf der Empfängerseite',
            401 => 'Autorisierung erforderlich',
            403 => 'Zugriff verweigert',
            404 => 'Adresse nicht gefunden, prüfe die URL',
            405 => 'die Adresse lehnt diese Anfragen ab, prüfe die URL',
            410 => 'Adresse entfernt',
            413 => 'Nachricht zu groß',
            429 => 'zu viele Anfragen',
        ],
        'http_short' => [
            'ok' => 'Akzeptiert',
            'redirect' => 'Weiterleitung',
            'rejected' => 'Abgelehnt',
            'server_error' => 'Serverfehler',
            'no_response' => 'Keine Antwort',
        ],
        'events' => [
            'all' => 'Jedes Ereignis, auch zukünftige',
            'webhook_test' => 'Webhook-Test',
            'user_registered' => 'Ein neuer Spieler hat sich registriert',
            'user_updated' => 'Ein Spieler hat sein Profil geändert',
            'payment_completed' => 'Eine Zahlung ist eingegangen',
            'payment_refunded' => 'Eine Zahlung wurde erstattet, ganz oder teilweise',
            'payment_dispute_opened' => 'Der Zahler hat eine Zahlung bei seiner Bank beanstandet',
            'payment_dispute_resolved' => 'Ein Zahlungsstreit wurde beigelegt',
            'moderation_item_arrived' => 'Ein neuer Eintrag ist in einer Moderationswarteschlange eingegangen',
            'comment_published' => 'Ein Kommentar ist für alle sichtbar geworden',
            'player_linked' => 'Ein Spielkonto wurde mit einem Seitenkonto verknüpft',
            'player_unlinked' => 'Ein Spielkonto wurde von einem Seitenkonto getrennt',
            'purchase_completed' => 'Etwas wurde über das Seiten-Guthaben gekauft',
            'purchase_refunded' => 'Das Geld eines Guthabenkaufs wurde zurückerstattet',
        ],
        'formats' => [
            'json' => 'Mein eigener Dienst',
            'discord' => 'Discord-Kanal',
        ],
        'fields' => [
            'url' => [
                'label' => 'Adresse',
                'help_json' => 'Eine https://-Adresse deines Dienstes. Die Seite sendet die Ereignisdetails als JSON dorthin. Nach dem Speichern erhältst du einmalig einen geheimen Schlüssel: Dein Dienst nutzt ihn, um zu prüfen, dass eine Nachricht wirklich von dieser Seite stammt.',
                'help_json_edit' => 'Events kommen hier als JSON an. Der Signaturschlüssel wurde beim Erstellen des Webhooks angezeigt; stelle einen neuen über das Zeilenmenü mit „Signaturschlüssel ersetzen“ aus.',
                'help_discord' => 'Kopiere sie in Discord: Kanaleinstellungen → Integrationen → Webhooks. Die Seite postet dann eine fertige Nachricht in diesen Kanal.',
            ],
            'format' => [
                'label' => 'Wohin melden',
            ],
            'events' => [
                'label' => 'Ereignisse',
                'help' => 'Was an diese Adresse gemeldet werden soll.',
            ],
            'active' => [
                'label' => 'Aktiv',
                'help' => 'Ausschalten, um die Meldungen eine Weile zu stoppen, ohne den Webhook zu löschen.',
            ],
            'state' => [
                'label' => 'Status',
            ],
            'failures' => [
                'label' => 'Fehler',
            ],
            'last_status' => [
                'label' => 'Letzter Status',
            ],
            'created_at' => [
                'label' => 'Erstellt',
            ],
        ],
        'messages' => [
            'url_private' => 'Die Adresse muss aus dem Internet erreichbar sein. Lokale und nicht existierende Adressen funktionieren nicht.',
            'url_https' => 'Gib eine vollständige Adresse ein, die mit https:// beginnt',
            'discord_url' => 'Eine Discord-Webhook-Adresse sieht so aus: https://discord.com/api/webhooks/… Kopiere sie aus den Kanaleinstellungen: Integrationen → Webhooks.',
            'created_unsigned' => 'Webhook hinzugefügt.',
            'events_required' => 'Wähle mindestens ein Ereignis aus.',
            'created' => 'Webhook hinzugefügt. Kopiere jetzt den geheimen Schlüssel, er wird nur einmal angezeigt.',
            'updated' => 'Webhook aktualisiert.',
            'secret_rotated' => 'Signaturschlüssel ersetzt. Kopiere ihn jetzt, er wird nur einmal angezeigt.',
            'deleted' => 'Webhook gelöscht.',
            'not_found' => 'Webhook nicht gefunden.',
            'resumed' => 'Webhook fortgesetzt.',
            'paused' => 'Webhook pausiert.',
            'test_ok' => 'Das Test-Event ist angekommen, die Adresse hat :status geantwortet.',
            'test_failed' => 'Das Test-Event ist nicht angekommen: :reason',
        ],
    ],
];
