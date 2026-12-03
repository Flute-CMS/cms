<?php

return [
    'errors' => [
        'purchases_blocked' => 'Zakupy na tym koncie są zablokowane, ponieważ płatność została zwrócona. Doładuj saldo do wartości nieujemnej lub skontaktuj się z administracją.',
        'transfer_disabled' => 'Przelewy salda są wyłączone.',
        'transfer_self' => 'Nie możesz przelać salda samemu sobie.',
        'transfer_min' => 'Minimalny przelew to :min.',
        'transfer_max' => 'Maksymalny przelew to :max.',
        'transfer_daily' => 'Osiągnięto 24-godzinny limit przelewów. Pozostało: :left.',
        'insufficient' => 'Za mało środków na saldzie.',
        'code_2fa' => 'Nieprawidłowy kod dwuskładnikowy.',
        'amount_invalid' => 'Wpisz kwotę przelewu.',
        'recipient_not_found' => 'Nie znaleziono odbiorcy.',
        'too_many' => 'Zbyt wiele prób. Odczekaj minutę.',
    ],
    'history' => [
        'chargeback' => 'Obciążenie zwrotne faktury :tx',
        'refund' => 'Zwrot faktury :tx',
        'dispute_won' => 'Spór o fakturę :tx wygrany, kwota zwrócona',
        'transfer_out' => 'Przelew do :name',
        'transfer_in' => 'Przelew od :name',
    ],
    'chargeback' => [
        'admin_opened' => 'Bank otworzył spór o płatność :tx. Nic jeszcze nie obciążono (lub :amount, jeśli obciążenie przy otwarciu jest włączone).',
        'admin_won' => 'Spór o płatność :tx wygrany. Zwrócono :amount, blokada zakupów zniesiona.',
        'admin_title' => 'Obciążenie zwrotne: :name',
        'admin_blocked' => 'Płatność :tx została zwrócona, obciążono :amount. Saldo stało się ujemne, więc zakupy są zablokowane do czasu jego wyrównania.',
        'admin_recorded' => 'Płatność :tx została zwrócona, obciążono :amount. Saldo pozostało nieujemne, więc zakupy nie zostały zablokowane.',
        'ban_reason' => 'Obciążenie zwrotne płatności :tx',
    ],
    'transfer' => [
        'title' => 'Przelej saldo',
        'button' => 'Przelew',
        'menu_item' => 'Przelej saldo',
        'recipient' => 'Odbiorca',
        'recipient_placeholder' => 'Login, ID lub link do profilu',
        'amount' => 'Kwota',
        'code' => 'Kod z aplikacji 2FA',
        'fee_hint' => 'Od kwoty pobierana jest prowizja :percent%.',
        'submit' => 'Przelej',
        'success' => 'Wysłano :amount do :name.',
    ],
];
