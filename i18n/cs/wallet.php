<?php

return [
    'errors' => [
        'purchases_blocked' => 'Nákupy na tomto účtu jsou zablokované, protože platba byla vrácena. Doplňte zůstatek na nezápornou hodnotu nebo kontaktujte administraci.',
        'transfer_disabled' => 'Převody zůstatku jsou vypnuté.',
        'transfer_self' => 'Nemůžete převést zůstatek sám sobě.',
        'transfer_min' => 'Minimální převod je :min.',
        'transfer_max' => 'Maximální převod je :max.',
        'transfer_daily' => 'Denní limit převodů za 24 hodin byl dosažen. Zbývá: :left.',
        'insufficient' => 'Nedostatečný zůstatek.',
        'code_2fa' => 'Nesprávný dvoufaktorový kód.',
        'amount_invalid' => 'Zadejte částku k převodu.',
        'recipient_not_found' => 'Příjemce nenalezen.',
        'too_many' => 'Příliš mnoho pokusů. Počkejte minutu.',
    ],
    'history' => [
        'chargeback' => 'Chargeback faktury :tx',
        'refund' => 'Vrácení faktury :tx',
        'dispute_won' => 'Spor o fakturu :tx vyhrán, částka vrácena',
        'transfer_out' => 'Převod pro :name',
        'transfer_in' => 'Převod od :name',
    ],
    'chargeback' => [
        'admin_opened' => 'Banka otevřela spor o platbu :tx. Zatím nic nestrženo (nebo :amount, pokud je zapnuto stržení při otevření).',
        'admin_won' => 'Spor o platbu :tx vyhrán. :amount vráceno, blokace nákupů zrušena.',
        'admin_title' => 'Chargeback: :name',
        'admin_blocked' => 'Platba :tx byla vrácena, :amount strženo. Zůstatek se dostal do záporných hodnot, takže nákupy jsou zablokovány, dokud nebude vyrovnán.',
        'admin_recorded' => 'Platba :tx byla vrácena, :amount strženo. Zůstatek zůstal nezáporný, takže nákupy nebyly zablokovány.',
        'ban_reason' => 'Chargeback platby :tx',
    ],
    'transfer' => [
        'title' => 'Převést zůstatek',
        'button' => 'Převod',
        'menu_item' => 'Převést zůstatek',
        'recipient' => 'Příjemce',
        'recipient_placeholder' => 'Login, ID nebo odkaz na profil',
        'amount' => 'Částka',
        'code' => 'Kód z 2FA aplikace',
        'fee_hint' => 'K částce se účtuje poplatek :percent %.',
        'submit' => 'Převést',
        'success' => 'Odesláno :amount pro :name.',
    ],
];
