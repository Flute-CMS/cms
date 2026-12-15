<?php

return [
    'buttons' => [
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
    ],
    'messages' => [
        'nothing_selected' => 'Inget valt',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuth-applikationer',
            'description' => 'Andra webbplatser och appar där spelare kan logga in med sitt konto från den här sidan.',
            'create' => 'Registrera applikation',
            'edit' => 'Redigera applikation',
        ],
        'empty' => 'Inga OAuth-applikationer ännu',
        'empty_hint' => 'Registrera en app så att en annan webbplats eller bot kan logga in dina spelare med deras konto här.',
        'buttons' => [
            'add' => 'Registrera applikation',
            'regenerate' => 'Byt ut hemlighet',
        ],
        'confirms' => [
            'regenerate' => 'Byt ut hemligheten för den här applikationen? Den gamla slutar fungera direkt.',
            'delete' => 'Ta bort den här applikationen? Spelare kan inte längre logga in via den.',
        ],
        'reveal' => [
            'title' => 'Kopiera app-secret nu',
            'text' => 'Secret för ":name" (ID :client_id) visas bara en gång. Om du tappar bort den kan du bara skapa en ny.',
        ],
        'stats' => [
            'total' => 'Applikationer',
            'confidential' => 'Serverappar',
            'public' => 'Webb- och mobilappar',
        ],
        'type' => [
            'confidential' => 'Serverapp',
            'public' => 'Webb- eller mobilapp',
        ],
        'grants' => [
            'authorization_code' => 'Logga in spelare',
            'refresh_token' => 'Håll dem inloggade',
            'client_credentials' => 'Arbeta självständigt, utan en spelare',
        ],
        'scopes' => [
            'openid' => 'Veta vem som loggade in',
            'profile' => 'Se namn och avatar',
            'email' => 'Se e-postadressen',
        ],
        'fields' => [
            'name' => [
                'label' => 'Applikationens namn',
                'placeholder' => 'Klansida',
                'help' => 'Spelare ser det här namnet när appen ber att få logga in dem.',
            ],
            'client_id' => [
                'label' => 'Applikations-ID',
            ],
            'type' => [
                'label' => 'Typ',
            ],
            'scopes' => [
                'label' => 'Vad appen får åtkomst till',
                'help' => 'Spelaren ser den här listan och godkänner den vid inloggning.',
            ],
            'grants' => [
                'label' => 'Vad appen får göra vid inloggning',
                'help' => 'Ändra endast om appens utvecklare ber om det. Att arbeta utan en spelare gäller endast serverappar.',
            ],
            'redirect_uris' => [
                'label' => 'Returadresser',
                'help' => 'Var spelaren hamnar efter inloggning. Appens utvecklare ger dig dem. Skriv en adress och tryck Enter; inloggning till någon annan adress nekas.',
            ],
            'confidential' => [
                'label' => 'Typ av applikation',
                'server' => 'Webbplats eller bot på en server',
                'public' => 'Webb- eller mobilapp',
                'help' => 'En webbplats eller bot på en server får ett hemligt lösenord som visas en gång efter sparning. En webb- eller mobilapp kan inte hålla en hemlighet, så den får ingen.',
            ],
            'created_at' => [
                'label' => 'Skapad',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Lägg till minst en returadress som börjar med https://.',
            'created' => 'Applikationen är registrerad. Kopiera hemligheten nu, den visas bara en gång.',
            'created_public' => 'Applikationen är registrerad.',
            'updated' => 'Applikationen är uppdaterad.',
            'deleted' => 'Applikationen är borttagen.',
            'not_found' => 'Applikationen hittades inte.',
            'secret_rotated' => 'Hemligheten är utbytt. Kopiera den nu, den visas bara en gång.',
            'public_no_secret' => 'Webb- och mobilappar har ingen hemlighet att byta ut.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'Sidan meddelar en annan tjänst när något händer här (en betalning, en ny spelare) så att den kan reagera: posta till Discord, dela ut en belöning.',
            'create' => 'Lägg till webhook',
            'edit' => 'Redigera webhook',
        ],
        'empty' => 'Inga webhooks ännu',
        'empty_hint' => 'Lägg till en adress och välj vilka händelser som ska rapporteras till den.',
        'buttons' => [
            'add' => 'Lägg till webhook',
            'test' => 'Skicka ett test',
            'pause' => 'Pausa',
            'resume' => 'Återuppta',
            'rotate' => 'Byt signeringsnyckel',
        ],
        'alerts' => [
            'stopped' => 'En webhook stoppades efter fel',
            'stopped_text' => 'Adressen misslyckades :count gånger i rad, så sidan slutade skicka till den. Kontrollera adressen och återuppta webhooken.',
            'queue_off' => 'Webhooks skickas inte',
            'queue_off_text' => 'Uppgiftskön körs inte, så händelser samlas på hög. Kontrollera schemaläggaren i diagnostiken.',
            'queue_check' => 'Öppna schemaläggaren',
        ],
        'confirms' => [
            'delete' => 'Ta bort den här webhooken? Den slutar ta emot händelser direkt.',
            'rotate' => 'Byta ut signeringsnyckeln? Den gamla slutar fungera direkt, så uppdatera din tjänst.',
        ],
        'reveal' => [
            'title' => 'Kopiera signeringsnyckeln nu',
            'text' => 'Nyckeln för :url visas bara en gång. Din tjänst använder den för att kontrollera att en förfrågan kom från den här webbplatsen.',
        ],
        'stats' => [
            'total' => 'Adresser',
            'active' => 'Aktiv',
            'paused' => 'Pausad',
        ],
        'status' => [
            'active' => 'Aktiv',
            'paused' => 'Pausad',
            'failing' => 'Faller',
            'failing_hint' => 'Misslyckade leveranser i rad: :count. En lyckad leverans nollställer räknaren.',
        ],
        'groups' => [
            'everything' => 'Hela flödet',
            'players' => 'Spelare',
            'payments' => 'Betalningar och köp',
            'moderation' => 'Moderering och kommentarer',
        ],
        'failures_count' => ':count misslyckande|:count misslyckanden',
        'http' => [
            'no_response' => 'inget svar',
            '2xx' => 'godkänd',
            '3xx' => 'omdirigering, webhooks följer den inte',
            '4xx' => 'adressen avvisade förfrågan',
            '5xx' => 'fel på mottagande sida',
            401 => 'auktorisering krävs',
            403 => 'åtkomst nekad',
            404 => 'adressen hittades inte, kontrollera URL:en',
            405 => 'adressen avvisar den här typen av förfrågningar, kontrollera URL:en',
            410 => 'adress borttagen',
            413 => 'meddelandet är för stort',
            429 => 'för många förfrågningar',
        ],
        'http_short' => [
            'ok' => 'Godkänt',
            'redirect' => 'Omdirigering',
            'rejected' => 'Avvisat',
            'server_error' => 'Serverfel',
            'no_response' => 'Inget svar',
        ],
        'events' => [
            'all' => 'Varje händelse, även framtida',
            'webhook_test' => 'Webhook-test',
            'user_registered' => 'En ny spelare registrerade sig',
            'user_updated' => 'En spelare ändrade sin profil',
            'payment_completed' => 'En betalning genomfördes',
            'payment_refunded' => 'En betalning återbetalades, helt eller delvis',
            'payment_dispute_opened' => 'Betalaren bestred en betalning hos sin bank',
            'payment_dispute_resolved' => 'En betalningstvist löstes',
            'moderation_item_arrived' => 'En ny post kom till en modereringskö',
            'comment_published' => 'En kommentar blev synlig för alla',
            'player_linked' => 'Ett spelkonto kopplades till ett webbplatskonto',
            'player_unlinked' => 'Ett spelkonto kopplades bort från ett webbplatskonto',
            'purchase_completed' => 'Något köptes för webbplatsens saldo',
            'purchase_refunded' => 'Pengarna för ett saldoköp återbetalades',
        ],
        'formats' => [
            'json' => 'Min egen tjänst',
            'discord' => 'Discord-kanal',
        ],
        'fields' => [
            'url' => [
                'label' => 'Adress',
                'help_json' => 'En https://-adress till din tjänst. Webbplatsen skickar händelsedetaljerna dit som JSON. När du har sparat får du en hemlig nyckel en gång: din tjänst använder den för att kontrollera att ett meddelande verkligen kom från den här webbplatsen.',
                'help_json_edit' => 'Event kommer hit som JSON. Signeringsnyckeln visades när webhooken skapades; skapa en ny från radmenyn med ”Byt signeringsnyckel”.',
                'help_discord' => 'Kopiera den i Discord: kanalinställningar → Integreringar → Webhooks. Webbplatsen skickar ett färdigt meddelande till den kanalen.',
            ],
            'format' => [
                'label' => 'Vart rapporteringen ska gå',
            ],
            'events' => [
                'label' => 'Händelser',
                'help' => 'Vad som ska rapporteras till den här adressen.',
            ],
            'active' => [
                'label' => 'Aktiv',
                'help' => 'Stäng av för att pausa rapporteringen ett tag utan att ta bort webhooken.',
            ],
            'state' => [
                'label' => 'Status',
            ],
            'failures' => [
                'label' => 'Fel',
            ],
            'last_status' => [
                'label' => 'Senaste status',
            ],
            'created_at' => [
                'label' => 'Skapad',
            ],
        ],
        'messages' => [
            'url_private' => 'Adressen måste vara nåbar från internet. Lokala och icke-existerande adresser fungerar inte.',
            'url_https' => 'Ange en fullständig adress som börjar med https://',
            'discord_url' => 'En Discord-webhookadress ser ut som https://discord.com/api/webhooks/… Kopiera den från kanalinställningarna: Integreringar → Webhooks.',
            'created_unsigned' => 'Webhook tillagd.',
            'events_required' => 'Välj minst en händelse.',
            'created' => 'Webhook tillagd. Kopiera den hemliga nyckeln nu, den visas bara en gång.',
            'updated' => 'Webhook uppdaterad.',
            'secret_rotated' => 'Signeringsnyckeln har bytts ut. Kopiera den nu, den visas bara en gång.',
            'deleted' => 'Webhook borttagen.',
            'not_found' => 'Webhooken hittades inte.',
            'resumed' => 'Webhooken återupptogs.',
            'paused' => 'Webhooken pausades.',
            'test_ok' => 'Testeventet kom fram, adressen svarade :status.',
            'test_failed' => 'Testeventet kom inte fram: :reason',
        ],
    ],
];
