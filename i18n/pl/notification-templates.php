<?php

return [
    'vars' => [
        'account' => 'Konto',
        'name' => 'Nazwa użytkownika',
        'ip' => 'Adres IP',
        'device' => 'Urządzenie / przeglądarka',
        'time' => 'Data i godzina',
        'amount' => 'Kwota',
        'balance' => 'Aktualne saldo',
        'sender' => 'Nadawca',
        'gateway' => 'Metoda płatności',
        'transaction_id' => 'ID transakcji',
        'item' => 'Rola lub przedmiot',
        'date' => 'Data wygaśnięcia',
        'url' => 'Link',
    ],
    'welcome' => [
        'label' => 'Powitanie po rejestracji',
        'title' => 'Witaj, {name}!',
        'content' => 'Dziękujemy za rejestrację. Witaj!',
    ],
    'new_device_login' => [
        'title' => 'Logowanie z nowego urządzenia',
        'content' => 'Wykryto logowanie z nowego urządzenia: {device} (IP: {ip}) o {time}. Jeśli to nie Ty, natychmiast zmień hasło.',
    ],
    'password_changed' => [
        'title' => 'Hasło zmienione',
        'content' => 'Twoje hasło zostało zmienione o {time}. Jeśli to nie Ty, natychmiast skontaktuj się z pomocą techniczną.',
    ],
    'owner_recovered' => [
        'title' => 'Odzyskano dostęp właściciela',
        'content' => 'Hasło konta {account} zostało zmienione przez sprawdzenie pliku na serwerze, {time}, z adresu {ip}. Jeśli to nie Ty, zmień hasło i sprawdź, kto może edytować pliki strony.',
    ],
    'payment_success' => [
        'title' => 'Płatność zakończona sukcesem',
        'content' => 'Twoja płatność {amount} przez {gateway} została przetworzona. Transakcja: {transaction_id}.',
        'view_history' => 'Historia płatności',
    ],
    'balance_topup' => [
        'title' => 'Saldo doładowane',
        'content' => 'Twoje saldo zostało doładowane o {amount}. Aktualne saldo: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Zwrot faktury',
        'title' => 'Zwrot faktury {transaction_id}',
        'content' => 'Płatność {transaction_id} została zwrócona ({amount}). Środki, które zostały zaksięgowane, zostały odjęte od Twojego salda.',
    ],
    'purchases_unblocked' => [
        'title' => 'Zakupy są znów dostępne',
        'content' => 'Zwrócona płatność została rozliczona, więc blokada zakupów została zdjęta.',
    ],
    'balance_transfer_received' => [
        'title' => 'Otrzymano przelew',
        'content' => '{sender} wysłał Ci {amount}.',
    ],
    'invoice_created' => [
        'title' => 'Utworzono fakturę',
        'content' => 'Utworzono fakturę na {amount} przez {gateway}. Dokończ płatność, aby doładować saldo.',
        'pay_now' => 'Zapłać teraz',
    ],
    'email_verified' => [
        'title' => 'E-mail potwierdzony',
        'content' => 'Twój adres e-mail został zweryfikowany. Wszystkie funkcje są już dostępne.',
    ],
    'grant_expiring' => [
        'label' => 'Zakup wkrótce wygaśnie',
        'title' => 'Wkrótce wygasa: {item}',
        'content' => '«{item}» jest aktywne do {date}. Odnów je, aby zachować dostęp.',
    ],
    'grant_expired' => [
        'label' => 'Zakup wygasł',
        'title' => 'Wygasło: {item}',
        'content' => '«{item}» wygasło {date} i zostało usunięte z Twojego konta.',
    ],
    'data_export_ready' => [
        'title' => 'Twoje dane są gotowe',
        'content' => 'Archiwum z Twoimi danymi jest gotowe. Link działa, dopóki jesteś zalogowany na tym koncie.',
        'download' => 'Pobierz archiwum',
    ],
    'email' => [
        'footer' => 'Otrzymujesz tę wiadomość, ponieważ masz konto na {site_name}. Zarządzaj powiadomieniami: {unsubscribe_url}',
    ],
];
