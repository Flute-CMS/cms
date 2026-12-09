<?php

return [
    'title' => 'Hlášení a žádosti',
    'description' => 'Vše, co čeká na moderátora: hlášení, žádosti, přihlášky a obsah ke schválení',
    'open_desk' => 'Moderátorská centrála',
    'columns' => [
        'item' => 'Položka',
        'author' => 'Od',
        'state' => 'Stav',
        'age' => 'Kdy',
        'claim' => 'Zpracovává',
    ],
    'claim' => [
        'free' => 'Nepřevzato',
        'taken' => 'V řešení',
        'mine' => 'Moje',
    ],
    'urgent' => 'Urgentní',
    'waiting' => 'Čekající',
    'empty' => [
        'items' => 'Tady nic není, vše je vyřízené.',
        'no_sources_title' => 'Zatím žádné fronty',
        'no_sources_text' => 'Tento seznam se naplní, jakmile nainstalujete modul s hlášeními, žádostmi nebo přihláškami.',
        'no_sources_action' => 'Otevřít katalog',
        'no_access_title' => 'Žádný přístup k frontě',
        'no_access_text' => 'Vaše role nemá oprávnění k žádné frontě. Požádejte vlastníka projektu o jeho udělení.',
        'foreign_title' => 'Žádný přístup k této frontě',
        'foreign_text' => 'Vaše role k ní nemá oprávnění. Vaše vlastní fronty vám zůstávají otevřené.',
        'foreign_back' => 'Zpět na moje fronty',
    ],
    'done' => 'Hotovo',
    'gone' => 'Tato položka je již vyřízená nebo pro vás není dostupná.',
    'bulk_done' => 'Zpracováno: :done. Přeskočeno: :skipped.',
    'none_selected' => 'Vyberte alespoň jednu položku.',
];
