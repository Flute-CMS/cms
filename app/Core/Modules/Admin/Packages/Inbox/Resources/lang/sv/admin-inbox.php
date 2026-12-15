<?php

return [
    'title' => 'Rapporter och förfrågningar',
    'description' => 'Allt som väntar på en moderator: rapporter, förfrågningar, ansökningar och innehåll för granskning',
    'open_desk' => 'Modereringspanel',
    'columns' => [
        'item' => 'Objekt',
        'author' => 'Från',
        'state' => 'Status',
        'age' => 'När',
        'claim' => 'Hanteras av',
    ],
    'claim' => [
        'free' => 'Ej tilldelad',
        'taken' => 'Pågår',
        'mine' => 'Mina',
    ],
    'urgent' => 'Brådskande',
    'waiting' => 'Väntar',
    'empty' => [
        'items' => 'Inget här, allt är hanterat.',
        'no_sources_title' => 'Inga köer ännu',
        'no_sources_text' => 'Listan fylls på när du installerar en modul med rapporter, förfrågningar eller ansökningar.',
        'no_sources_action' => 'Öppna katalogen',
        'no_access_title' => 'Ingen åtkomst till någon kö',
        'no_access_text' => 'Din roll har ingen behörighet för någon kö. Be projektägaren att bevilja en.',
        'foreign_title' => 'Ingen åtkomst till den här kön',
        'foreign_text' => 'Din roll har ingen behörighet för den. Dina egna köer är fortfarande öppna för dig.',
        'foreign_back' => 'Tillbaka till mina köer',
    ],
    'done' => 'Klart',
    'gone' => 'Det här objektet är redan hanterat eller inte tillgängligt för dig.',
    'bulk_done' => 'Behandlade: :done. Överhoppade: :skipped.',
    'none_selected' => 'Välj minst ett objekt.',
];
