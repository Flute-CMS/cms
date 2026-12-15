<?php

return [
    'vars' => [
        'account' => 'Účet',
        'name' => 'Uživatelské jméno',
        'ip' => 'IP adresa',
        'device' => 'Zařízení / prohlížeč',
        'time' => 'Datum a čas',
        'amount' => 'Částka',
        'balance' => 'Aktuální zůstatek',
        'sender' => 'Odesílatel',
        'gateway' => 'Platební metoda',
        'transaction_id' => 'ID transakce',
        'item' => 'Role nebo položka',
        'date' => 'Datum vypršení',
        'url' => 'Odkaz',
    ],
    'welcome' => [
        'label' => 'Vítejte po registraci',
        'title' => 'Vítej, {name}!',
        'content' => 'Děkujeme za registraci. Vítej!',
    ],
    'new_device_login' => [
        'title' => 'Přihlášení z nového zařízení',
        'content' => 'Bylo zaznamenáno přihlášení z nového zařízení: {device} (IP: {ip}) v {time}. Pokud jsi to nebyl ty, okamžitě si změň heslo.',
    ],
    'password_changed' => [
        'title' => 'Heslo změněno',
        'content' => 'Tvoje heslo bylo změněno v {time}. Pokud jsi tuto změnu neprovedl ty, okamžitě kontaktuj podporu.',
    ],
    'owner_recovered' => [
        'title' => 'Přístup vlastníka obnoven',
        'content' => 'Heslo účtu {account} bylo změněno přes kontrolu souboru na serveru v {time} z adresy {ip}. Pokud jsi to nebyl ty, změň heslo a zkontroluj, kdo může upravovat soubory webu.',
    ],
    'payment_success' => [
        'title' => 'Platba proběhla úspěšně',
        'content' => 'Tvoje platba ve výši {amount} přes {gateway} byla zpracována. Transakce: {transaction_id}.',
        'view_history' => 'Historie plateb',
    ],
    'balance_topup' => [
        'title' => 'Zůstatek navýšen',
        'content' => 'Tvůj zůstatek byl navýšen o {amount}. Aktuální zůstatek: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Refundace faktury',
        'title' => 'Vrácení platby faktury {transaction_id}',
        'content' => 'Platba {transaction_id} byla vrácena ({amount}). Co ti připsala, bylo odečteno ze zůstatku.',
    ],
    'purchases_unblocked' => [
        'title' => 'Nákupy jsou opět dostupné',
        'content' => 'Vrácená platba je vyrovnána, takže blokace nákupů byla zrušena.',
    ],
    'balance_transfer_received' => [
        'title' => 'Přijatý převod',
        'content' => '{sender} ti poslal {amount}.',
    ],
    'invoice_created' => [
        'title' => 'Faktura vytvořena',
        'content' => 'Byla vytvořena faktura na {amount} přes {gateway}. Dokonči platbu pro navýšení zůstatku.',
        'pay_now' => 'Zaplatit',
    ],
    'email_verified' => [
        'title' => 'E-mail potvrzen',
        'content' => 'Tvoje e-mailová adresa byla ověřena. Všechny funkce jsou nyní dostupné.',
    ],
    'grant_expiring' => [
        'label' => 'Nákup brzy vyprší',
        'title' => 'Brzy vyprší: {item}',
        'content' => '«{item}» je aktivní do {date}. Obnov ji, abys neztratil přístup.',
    ],
    'grant_expired' => [
        'label' => 'Nákup vypršel',
        'title' => 'Vypršelo: {item}',
        'content' => '«{item}» vypršela {date} a byla odebrána z tvého účtu.',
    ],
    'data_export_ready' => [
        'title' => 'Tvoje data jsou připravena',
        'content' => 'Archiv s tvými daty je připraven. Odkaz funguje, dokud jsi přihlášen k tomuto účtu.',
        'download' => 'Stáhnout archiv',
    ],
    'email' => [
        'footer' => 'Tento e-mail jsi obdržel, protože máš účet na {site_name}. Správa oznámení: {unsubscribe_url}',
    ],
];
