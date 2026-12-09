<?php

return [
    'buttons' => [
        'edit' => 'Upravit',
        'delete' => 'Smazat',
    ],
    'messages' => [
        'nothing_selected' => 'Nic není vybráno',
    ],
    'oauth' => [
        'title' => [
            'list' => 'OAuth aplikace',
            'description' => 'Jiné weby a aplikace, kde se hráči mohou přihlásit svým účtem z tohoto webu.',
            'create' => 'Registrovat aplikaci',
            'edit' => 'Upravit aplikaci',
        ],
        'empty' => 'Zatím žádné OAuth aplikace',
        'empty_hint' => 'Zaregistrujte aplikaci, aby jiný web nebo bot mohl přihlašovat vaše hráče jejich účtem zde.',
        'buttons' => [
            'add' => 'Registrovat aplikaci',
            'regenerate' => 'Nahradit tajný klíč',
        ],
        'confirms' => [
            'regenerate' => 'Nahradit tajný klíč této aplikace? Starý okamžitě přestane fungovat.',
            'delete' => 'Smazat tuto aplikaci? Hráči se přes ni už nebudou moci přihlásit.',
        ],
        'reveal' => [
            'title' => 'Zkopírujte si teď tajný klíč aplikace',
            'text' => 'Tajný klíč pro „:name“ (ID :client_id) se zobrazí jen jednou. Pokud ho ztratíte, budete muset vydat nový.',
        ],
        'stats' => [
            'total' => 'Aplikace',
            'confidential' => 'Serverové aplikace',
            'public' => 'Prohlížečové a mobilní aplikace',
        ],
        'type' => [
            'confidential' => 'Serverová aplikace',
            'public' => 'Prohlížečová nebo mobilní aplikace',
        ],
        'grants' => [
            'authorization_code' => 'Přihlašovat hráče',
            'refresh_token' => 'Udržovat je přihlášené',
            'client_credentials' => 'Pracovat samostatně, bez hráče',
        ],
        'scopes' => [
            'openid' => 'Vědět, kdo se přihlásil',
            'profile' => 'Vidět jméno a avatar',
            'email' => 'Vidět e-mailovou adresu',
        ],
        'fields' => [
            'name' => [
                'label' => 'Název aplikace',
                'placeholder' => 'Web klanu',
                'help' => 'Hráči uvidí tento název, když je aplikace požádá o přihlášení.',
            ],
            'client_id' => [
                'label' => 'ID aplikace',
            ],
            'type' => [
                'label' => 'Druh',
            ],
            'scopes' => [
                'label' => 'K čemu má aplikace přístup',
                'help' => 'Hráč tento seznam uvidí a při přihlášení s ním souhlasí.',
            ],
            'grants' => [
                'label' => 'Co může aplikace dělat při přihlášení',
                'help' => 'Měňte jen na žádost vývojáře aplikace. Práce bez hráče je jen pro serverové aplikace.',
            ],
            'redirect_uris' => [
                'label' => 'Návratové adresy',
                'help' => 'Kam se hráč dostane po přihlášení. Adresy vám poskytne vývojář aplikace. Zadejte adresu a stiskněte Enter; přihlášení na jinou adresu bude odmítnuto.',
            ],
            'confidential' => [
                'label' => 'Druh aplikace',
                'server' => 'Web nebo bot na serveru',
                'public' => 'Prohlížečová nebo mobilní aplikace',
                'help' => 'Web nebo bot na serveru dostane tajný klíč, který se zobrazí jen jednou po uložení. Prohlížečová nebo mobilní aplikace nemůže klíč utajit, takže žádný nedostane.',
            ],
            'created_at' => [
                'label' => 'Vytvořeno',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Přidejte alespoň jednu návratovou adresu začínající https://.',
            'created' => 'Aplikace zaregistrována. Zkopírujte si nyní tajný klíč, zobrazí se jen jednou.',
            'created_public' => 'Aplikace zaregistrována.',
            'updated' => 'Aplikace aktualizována.',
            'deleted' => 'Aplikace smazána.',
            'not_found' => 'Aplikace nenalezena.',
            'secret_rotated' => 'Tajný klíč nahrazen. Zkopírujte si ho nyní, zobrazí se jen jednou.',
            'public_no_secret' => 'Prohlížečové a mobilní aplikace nemají tajný klíč k nahrazení.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooky',
            'description' => 'Web oznámí jiné službě, když se zde něco stane (platba, nový hráč), aby mohla zareagovat: poslat zprávu na Discord, vydat odměnu.',
            'create' => 'Přidat webhook',
            'edit' => 'Upravit webhook',
        ],
        'empty' => 'Zatím žádné webhooky',
        'empty_hint' => 'Přidejte adresu a vyberte, které události se na ni mají hlásit.',
        'buttons' => [
            'add' => 'Přidat webhook',
            'test' => 'Odeslat test',
            'pause' => 'Pozastavit',
            'resume' => 'Obnovit',
            'rotate' => 'Vyměnit podpisový klíč',
        ],
        'alerts' => [
            'stopped' => 'Webhook se zastavil kvůli chybám',
            'stopped_text' => 'Adresa selhala při :count pokusech za sebou, proto na ni web přestal odesílat. Zkontrolujte adresu a obnovte webhook.',
            'queue_off' => 'Webhooky se neodesílají',
            'queue_off_text' => 'Fronta úloh neběží, takže se události hromadí. Zkontrolujte plánovač v diagnostice.',
            'queue_check' => 'Otevřít plánovač',
        ],
        'confirms' => [
            'delete' => 'Smazat tento webhook? Okamžitě přestane přijímat události.',
            'rotate' => 'Vyměnit podpisový klíč? Starý přestane okamžitě fungovat, takže aktualizujte svou službu.',
        ],
        'reveal' => [
            'title' => 'Zkopírujte si teď podpisový klíč',
            'text' => 'Klíč pro :url se zobrazí jen jednou. Vaše služba ho používá k ověření, že požadavek přišel z tohoto webu.',
        ],
        'stats' => [
            'total' => 'Adresy',
            'active' => 'Aktivní',
            'paused' => 'Pozastaveno',
        ],
        'status' => [
            'active' => 'Aktivní',
            'paused' => 'Pozastaveno',
            'failing' => 'Selhává',
            'failing_hint' => 'Neúspěšných doručení v řadě: :count. Úspěšné doručení počítadlo vynuluje.',
        ],
        'groups' => [
            'everything' => 'Celý feed',
            'players' => 'Hráči',
            'payments' => 'Platby a nákupy',
            'moderation' => 'Moderace a komentáře',
        ],
        'failures_count' => ':count selhání|:count selhání|:count selhání',
        'http' => [
            'no_response' => 'bez odpovědi',
            '2xx' => 'přijato',
            '3xx' => 'přesměrování, webhooky ho nesledují',
            '4xx' => 'adresa požadavek odmítla',
            '5xx' => 'chyba na přijímající straně',
            401 => 'vyžadováno ověření',
            403 => 'přístup odepřen',
            404 => 'adresa nenalezena, zkontrolujte URL',
            405 => 'adresa tyto požadavky odmítá, zkontrolujte URL',
            410 => 'adresa odebrána',
            413 => 'zpráva je příliš velká',
            429 => 'příliš mnoho požadavků',
        ],
        'http_short' => [
            'ok' => 'Přijato',
            'redirect' => 'Přesměrování',
            'rejected' => 'Odmítnuto',
            'server_error' => 'Chyba serveru',
            'no_response' => 'Bez odpovědi',
        ],
        'events' => [
            'all' => 'Každá událost, včetně budoucích',
            'webhook_test' => 'Test webhooku',
            'user_registered' => 'Zaregistroval se nový hráč',
            'user_updated' => 'Hráč změnil svůj profil',
            'payment_completed' => 'Platba proběhla',
            'payment_refunded' => 'Platba byla vrácena, celá nebo částečně',
            'payment_dispute_opened' => 'Plátce reklamoval platbu u své banky',
            'payment_dispute_resolved' => 'Reklamace platby byla vyřešena',
            'moderation_item_arrived' => 'Do moderační fronty dorazil nový záznam',
            'comment_published' => 'Komentář se stal viditelným pro všechny',
            'player_linked' => 'Herní účet byl propojen s účtem na webu',
            'player_unlinked' => 'Herní účet byl odpojen od účtu na webu',
            'purchase_completed' => 'Něco bylo zakoupeno za zůstatek na webu',
            'purchase_refunded' => 'Peníze za nákup ze zůstatku byly vráceny',
        ],
        'formats' => [
            'json' => 'Moje vlastní služba',
            'discord' => 'Kanál Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Adresa',
                'help_json' => 'Adresa https:// vaší služby. Web tam posílá podrobnosti události jako JSON. Po uložení dostanete jednou tajný klíč: vaše služba ho používá k ověření, že zpráva skutečně přišla z tohoto webu.',
                'help_json_edit' => 'Události sem přicházejí jako JSON. Podpisový klíč byl zobrazen při vytvoření webhooku; nový vydáte z nabídky řádku pomocí „Vyměnit podpisový klíč“.',
                'help_discord' => 'Zkopírujte ji v Discordu: nastavení kanálu → Integrace → Webhooky. Web bude do tohoto kanálu posílat hotovou zprávu.',
            ],
            'format' => [
                'label' => 'Kam hlásit',
            ],
            'events' => [
                'label' => 'Události',
                'help' => 'Co hlásit na tuto adresu.',
            ],
            'active' => [
                'label' => 'Aktivní',
                'help' => 'Vypněte, chcete-li na chvíli přestat hlásit, aniž byste webhook smazali.',
            ],
            'state' => [
                'label' => 'Stav',
            ],
            'failures' => [
                'label' => 'Selhání',
            ],
            'last_status' => [
                'label' => 'Poslední stav',
            ],
            'created_at' => [
                'label' => 'Vytvořeno',
            ],
        ],
        'messages' => [
            'url_private' => 'Adresa musí být dostupná z internetu. Místní a neexistující adresy nebudou fungovat.',
            'url_https' => 'Zadejte celou adresu, která začíná na https://',
            'discord_url' => 'Adresa webhooku Discord vypadá takto: https://discord.com/api/webhooks/… Zkopírujte ji v nastavení kanálu: Integrace → Webhooky.',
            'created_unsigned' => 'Webhook přidán.',
            'events_required' => 'Vyberte alespoň jednu událost.',
            'created' => 'Webhook přidán. Zkopírujte si nyní tajný klíč, zobrazí se jen jednou.',
            'updated' => 'Webhook aktualizován.',
            'secret_rotated' => 'Podpisový klíč byl vyměněn. Zkopírujte si ho teď, zobrazí se jen jednou.',
            'deleted' => 'Webhook smazán.',
            'not_found' => 'Webhook nenalezen.',
            'resumed' => 'Webhook obnoven.',
            'paused' => 'Webhook pozastaven.',
            'test_ok' => 'Testovací událost dorazila, adresa odpověděla :status.',
            'test_failed' => 'Testovací událost nedorazila: :reason',
        ],
    ],
];
