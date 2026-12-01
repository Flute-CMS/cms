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
            'pause' => 'Pausieren',
            'resume' => 'Fortsetzen',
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
        ],
        'stats' => [
            'total' => 'Adressen',
            'active' => 'Aktiv',
            'paused' => 'Pausiert',
        ],
        'status' => [
            'active' => 'Aktiv',
            'paused' => 'Pausiert',
        ],
        'events' => [
            'all' => 'Jedes Ereignis, auch zukünftige',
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
            'discord_url' => 'Eine Discord-Webhook-Adresse sieht so aus: https://discord.com/api/webhooks/… Kopiere sie aus den Kanaleinstellungen: Integrationen → Webhooks.',
            'created_unsigned' => 'Webhook hinzugefügt.',
            'events_required' => 'Wähle mindestens ein Ereignis aus.',
            'created' => 'Webhook hinzugefügt. Kopiere jetzt den geheimen Schlüssel, er wird nur einmal angezeigt.',
            'updated' => 'Webhook aktualisiert.',
            'deleted' => 'Webhook gelöscht.',
            'not_found' => 'Webhook nicht gefunden.',
            'resumed' => 'Webhook fortgesetzt.',
            'paused' => 'Webhook pausiert.',
        ],
    ],
];
