<?php

return [
    'vars' => [
        'account' => 'Konto',
        'name' => 'Användarnamn',
        'ip' => 'IP-adress',
        'device' => 'Enhet / webbläsare',
        'time' => 'Datum och tid',
        'amount' => 'Belopp',
        'balance' => 'Nuvarande saldo',
        'sender' => 'Avsändare',
        'gateway' => 'Betalningsmetod',
        'transaction_id' => 'Transaktions-ID',
        'item' => 'Roll eller föremål',
        'date' => 'Utgångsdatum',
        'url' => 'Länk',
    ],
    'welcome' => [
        'label' => 'Välkommen efter registrering',
        'title' => 'Välkommen, {name}!',
        'content' => 'Tack för din registrering. Välkommen!',
    ],
    'new_device_login' => [
        'title' => 'Inloggning från ny enhet',
        'content' => 'En inloggning från en ny enhet upptäcktes: {device} (IP: {ip}) kl. {time}. Om det inte var du, byt lösenord omedelbart.',
    ],
    'password_changed' => [
        'title' => 'Lösenordet ändrat',
        'content' => 'Ditt lösenord ändrades kl. {time}. Om du inte gjorde ändringen, kontakta supporten omedelbart.',
    ],
    'owner_recovered' => [
        'title' => 'Ägaråtkomst återställd',
        'content' => 'Lösenordet för {account} ändrades via filkontrollen på servern kl. {time} från {ip}. Om det inte var du, byt lösenord och kontrollera vem som kan redigera webbplatsens filer.',
    ],
    'payment_success' => [
        'title' => 'Betalningen lyckades',
        'content' => 'Din betalning på {amount} via {gateway} har behandlats. Transaktion: {transaction_id}.',
        'view_history' => 'Betalningshistorik',
    ],
    'balance_topup' => [
        'title' => 'Saldot har fyllts på',
        'content' => 'Ditt saldo har fyllts på med {amount}. Nuvarande saldo: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Fakturaåterbetalning',
        'title' => 'Återbetalning av faktura {transaction_id}',
        'content' => 'Betalning {transaction_id} har återbetalats ({amount}). Det som krediterades har dragits från ditt saldo.',
    ],
    'purchases_unblocked' => [
        'title' => 'Köp är tillgängliga igen',
        'content' => 'Den återbetalda betalningen är reglerad, så köpspärren har hävts.',
    ],
    'balance_transfer_received' => [
        'title' => 'Överföring mottagen',
        'content' => '{sender} skickade {amount} till dig.',
    ],
    'invoice_created' => [
        'title' => 'Faktura skapad',
        'content' => 'En faktura på {amount} har skapats via {gateway}. Slutför betalningen för att fylla på ditt saldo.',
        'pay_now' => 'Betala nu',
    ],
    'email_verified' => [
        'title' => 'E-postadressen bekräftad',
        'content' => 'Din e-postadress har verifierats. Alla funktioner är nu tillgängliga.',
    ],
    'grant_expiring' => [
        'label' => 'Ett köp är på väg att upphöra',
        'title' => 'Går snart ut: {item}',
        'content' => '«{item}» är aktivt till {date}. Förnya det för att behålla åtkomsten.',
    ],
    'grant_expired' => [
        'label' => 'Ett köp har upphört',
        'title' => 'Utgått: {item}',
        'content' => '«{item}» gick ut {date} och har tagits bort från ditt konto.',
    ],
    'data_export_ready' => [
        'title' => 'Dina data är klara',
        'content' => 'Arkivet med dina data är klart. Länken fungerar så länge du är inloggad på det här kontot.',
        'download' => 'Ladda ner arkiv',
    ],
    'email' => [
        'footer' => 'Du får det här mejlet eftersom du har ett konto på {site_name}. Hantera aviseringar: {unsubscribe_url}',
    ],
];
