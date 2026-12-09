<?php

return [
    'buttons' => [
        'edit' => 'Edytuj',
        'delete' => 'Usuń',
    ],
    'messages' => [
        'nothing_selected' => 'Nie wybrano nic',
    ],
    'oauth' => [
        'title' => [
            'list' => 'Aplikacje OAuth',
            'description' => 'Inne strony i aplikacje, w których gracze mogą logować się swoim kontem z tej strony.',
            'create' => 'Zarejestruj aplikację',
            'edit' => 'Edytuj aplikację',
        ],
        'empty' => 'Brak aplikacji OAuth',
        'empty_hint' => 'Zarejestruj aplikację, aby inna strona lub bot mogły logować Twoich graczy ich kontami z tej strony.',
        'buttons' => [
            'add' => 'Zarejestruj aplikację',
            'regenerate' => 'Zastąp sekret',
        ],
        'confirms' => [
            'regenerate' => 'Zastąpić sekret tej aplikacji? Stary natychmiast przestanie działać.',
            'delete' => 'Usunąć tę aplikację? Gracze nie będą już mogli się przez nią logować.',
        ],
        'reveal' => [
            'title' => 'Skopiuj teraz sekret aplikacji',
            'text' => 'Sekret „:name” (ID :client_id) jest wyświetlany tylko raz. Jeśli go stracisz, jedyną opcją będzie wygenerowanie nowego.',
        ],
        'stats' => [
            'total' => 'Aplikacje',
            'confidential' => 'Aplikacje serwerowe',
            'public' => 'Aplikacje przeglądarkowe i mobilne',
        ],
        'type' => [
            'confidential' => 'Aplikacja serwerowa',
            'public' => 'Aplikacja przeglądarkowa lub mobilna',
        ],
        'grants' => [
            'authorization_code' => 'Loguj graczy',
            'refresh_token' => 'Utrzymuj zalogowanie',
            'client_credentials' => 'Działaj samodzielnie, bez gracza',
        ],
        'scopes' => [
            'openid' => 'Wiedz, kto się zalogował',
            'profile' => 'Zobacz imię i awatar',
            'email' => 'Zobacz adres e-mail',
        ],
        'fields' => [
            'name' => [
                'label' => 'Nazwa aplikacji',
                'placeholder' => 'Strona klanu',
                'help' => 'Gracze widzą tę nazwę, gdy aplikacja prosi o zalogowanie.',
            ],
            'client_id' => [
                'label' => 'ID aplikacji',
            ],
            'type' => [
                'label' => 'Rodzaj',
            ],
            'scopes' => [
                'label' => 'Do czego aplikacja ma dostęp',
                'help' => 'Gracz widzi tę listę i akceptuje ją podczas logowania.',
            ],
            'grants' => [
                'label' => 'Co aplikacja może robić podczas logowania',
                'help' => 'Zmieniaj tylko na prośbę dewelopera aplikacji. Działanie bez gracza dotyczy tylko aplikacji serwerowych.',
            ],
            'redirect_uris' => [
                'label' => 'Adresy powrotu',
                'help' => 'Gdzie gracz trafia po zalogowaniu. Podaje je deweloper aplikacji. Wpisz adres i naciśnij Enter; logowanie na inny adres zostanie odrzucone.',
            ],
            'confidential' => [
                'label' => 'Rodzaj aplikacji',
                'server' => 'Strona lub bot na serwerze',
                'public' => 'Aplikacja przeglądarkowa lub mobilna',
                'help' => 'Strona lub bot na serwerze otrzymuje sekretne hasło, pokazywane raz po zapisaniu. Aplikacja przeglądarkowa lub mobilna nie może przechować sekretu, więc go nie otrzymuje.',
            ],
            'created_at' => [
                'label' => 'Utworzono',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Dodaj co najmniej jeden adres powrotu, zaczynający się od https://.',
            'created' => 'Aplikacja zarejestrowana. Skopiuj teraz sekret, jest pokazywany tylko raz.',
            'created_public' => 'Aplikacja zarejestrowana.',
            'updated' => 'Aplikacja zaktualizowana.',
            'deleted' => 'Aplikacja usunięta.',
            'not_found' => 'Nie znaleziono aplikacji.',
            'secret_rotated' => 'Sekret zastąpiony. Skopiuj go teraz, jest pokazywany tylko raz.',
            'public_no_secret' => 'Aplikacje przeglądarkowe i mobilne nie mają sekretu do zastąpienia.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooki',
            'description' => 'Strona informuje inną usługę, gdy coś się tu wydarzy (płatność, nowy gracz), aby mogła zareagować: wysłać wiadomość na Discord, przyznać nagrodę.',
            'create' => 'Dodaj webhook',
            'edit' => 'Edytuj webhook',
        ],
        'empty' => 'Brak webhooków',
        'empty_hint' => 'Dodaj adres i wybierz, o których zdarzeniach ma być informowany.',
        'buttons' => [
            'add' => 'Dodaj webhook',
            'test' => 'Wyślij test',
            'pause' => 'Wstrzymaj',
            'resume' => 'Wznów',
            'rotate' => 'Zastąp klucz podpisu',
        ],
        'alerts' => [
            'stopped' => 'Webhook zatrzymany po niepowodzeniach',
            'stopped_text' => 'Adres zawiódł :count razy z rzędu, więc strona przestała do niego wysyłać. Sprawdź adres i wznów webhook.',
            'queue_off' => 'Webhooki nie są wysyłane',
            'queue_off_text' => 'Kolejka zadań nie działa, więc zdarzenia się gromadzą. Sprawdź harmonogram w diagnostyce.',
            'queue_check' => 'Otwórz harmonogram',
        ],
        'confirms' => [
            'delete' => 'Usunąć ten webhook? Natychmiast przestanie odbierać zdarzenia.',
            'rotate' => 'Zastąpić klucz podpisu? Stary przestanie działać natychmiast, więc zaktualizuj swoją usługę.',
        ],
        'reveal' => [
            'title' => 'Skopiuj teraz klucz podpisu',
            'text' => 'Klucz dla :url jest wyświetlany tylko raz. Twoja usługa używa go do sprawdzania, czy żądanie pochodzi z tej strony.',
        ],
        'stats' => [
            'total' => 'Adresy',
            'active' => 'Aktywny',
            'paused' => 'Wstrzymany',
        ],
        'status' => [
            'active' => 'Aktywny',
            'paused' => 'Wstrzymany',
            'failing' => 'Niepowodzenie',
            'failing_hint' => 'Nieudanych dostaw z rzędu: :count. Udana dostawa zeruje licznik.',
        ],
        'groups' => [
            'everything' => 'Cały feed',
            'players' => 'Gracze',
            'payments' => 'Płatności i zakupy',
            'moderation' => 'Moderacja i komentarze',
        ],
        'failures_count' => ':count niepowodzenie|:count niepowodzenia|:count niepowodzeń',
        'http' => [
            'no_response' => 'brak odpowiedzi',
            '2xx' => 'zaakceptowane',
            '3xx' => 'przekierowanie, webhooki go nie śledzą',
            '4xx' => 'adres odrzucił żądanie',
            '5xx' => 'błąd po stronie odbiorcy',
            401 => 'wymagana autoryzacja',
            403 => 'brak dostępu',
            404 => 'adres nie istnieje, sprawdź URL',
            405 => 'adres odrzuca te żądania, sprawdź URL',
            410 => 'adres usunięty',
            413 => 'wiadomość zbyt duża',
            429 => 'zbyt wiele żądań',
        ],
        'http_short' => [
            'ok' => 'Zaakceptowane',
            'redirect' => 'Przekierowanie',
            'rejected' => 'Odrzucone',
            'server_error' => 'Błąd serwera',
            'no_response' => 'Brak odpowiedzi',
        ],
        'events' => [
            'all' => 'Każde zdarzenie, także przyszłe',
            'webhook_test' => 'Test webhooka',
            'user_registered' => 'Zarejestrował się nowy gracz',
            'user_updated' => 'Gracz zmienił swój profil',
            'payment_completed' => 'Płatność została zrealizowana',
            'payment_refunded' => 'Płatność została zwrócona, w całości lub częściowo',
            'payment_dispute_opened' => 'Płatnik zakwestionował płatność w swoim banku',
            'payment_dispute_resolved' => 'Spór dotyczący płatności został rozwiązany',
            'moderation_item_arrived' => 'W kolejce moderacji pojawił się nowy wpis',
            'comment_published' => 'Komentarz stał się widoczny dla wszystkich',
            'player_linked' => 'Konto w grze zostało powiązane z kontem w serwisie',
            'player_unlinked' => 'Konto w grze zostało odłączone od konta w serwisie',
            'purchase_completed' => 'Coś zostało kupione za saldo serwisu',
            'purchase_refunded' => 'Pieniądze za zakup z salda zostały zwrócone',
        ],
        'formats' => [
            'json' => 'Moja własna usługa',
            'discord' => 'Kanał Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Adres',
                'help_json' => 'Adres https:// Twojej usługi. Serwis wysyła tam szczegóły zdarzenia jako JSON. Po zapisaniu otrzymasz jednorazowo klucz tajny: Twoja usługa używa go, aby sprawdzić, że wiadomość naprawdę pochodzi z tego serwisu.',
                'help_json_edit' => 'Zdarzenia przychodzą tutaj jako JSON. Klucz podpisu był wyświetlony podczas tworzenia webhooka; nowy wygenerujesz z menu wiersza, opcją „Zastąp klucz podpisu”.',
                'help_discord' => 'Skopiuj go w Discordzie: ustawienia kanału → Integracje → Webhooki. Serwis opublikuje gotową wiadomość na tym kanale.',
            ],
            'format' => [
                'label' => 'Gdzie raportować',
            ],
            'events' => [
                'label' => 'Zdarzenia',
                'help' => 'Co raportować na ten adres.',
            ],
            'active' => [
                'label' => 'Aktywny',
                'help' => 'Wyłącz, aby na jakiś czas wstrzymać raportowanie bez usuwania webhooka.',
            ],
            'state' => [
                'label' => 'Stan',
            ],
            'failures' => [
                'label' => 'Błędy',
            ],
            'last_status' => [
                'label' => 'Ostatni status',
            ],
            'created_at' => [
                'label' => 'Utworzono',
            ],
        ],
        'messages' => [
            'url_private' => 'Adres musi być osiągalny z internetu. Adresy lokalne i nieistniejące nie będą działać.',
            'url_https' => 'Podaj pełny adres zaczynający się od https://',
            'discord_url' => 'Adres webhooka Discord wygląda tak: https://discord.com/api/webhooks/… Skopiuj go z ustawień kanału: Integracje → Webhooki.',
            'created_unsigned' => 'Dodano webhook.',
            'events_required' => 'Wybierz co najmniej jedno zdarzenie.',
            'created' => 'Dodano webhook. Skopiuj teraz klucz tajny, jest pokazywany tylko raz.',
            'updated' => 'Zaktualizowano webhook.',
            'secret_rotated' => 'Klucz podpisu został zastąpiony. Skopiuj go teraz — jest wyświetlany tylko raz.',
            'deleted' => 'Usunięto webhook.',
            'not_found' => 'Nie znaleziono webhooka.',
            'resumed' => 'Wznowiono webhook.',
            'paused' => 'Wstrzymano webhook.',
            'test_ok' => 'Zdarzenie testowe dotarło, adres odpowiedział :status.',
            'test_failed' => 'Zdarzenie testowe nie dotarło: :reason',
        ],
    ],
];
