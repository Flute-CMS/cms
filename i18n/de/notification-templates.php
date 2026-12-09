<?php

return [
    'vars' => [
        'account' => 'Konto',
        'name' => 'Benutzername',
        'ip' => 'IP-Adresse',
        'device' => 'Gerät / Browser',
        'time' => 'Datum und Uhrzeit',
        'amount' => 'Betrag',
        'balance' => 'Aktuelles Guthaben',
        'sender' => 'Absender',
        'gateway' => 'Zahlungsmethode',
        'transaction_id' => 'Transaktions-ID',
        'item' => 'Rolle oder Artikel',
        'date' => 'Ablaufdatum',
        'url' => 'Link',
    ],
    'welcome' => [
        'label' => 'Willkommen nach der Registrierung',
        'title' => 'Willkommen, {name}!',
        'content' => 'Danke für deine Registrierung. Willkommen!',
    ],
    'new_device_login' => [
        'title' => 'Anmeldung von neuem Gerät',
        'content' => 'Eine Anmeldung von einem neuen Gerät wurde erkannt: {device} (IP: {ip}) um {time}. Wenn du das nicht warst, ändere sofort dein Passwort.',
    ],
    'password_changed' => [
        'title' => 'Passwort geändert',
        'content' => 'Dein Passwort wurde um {time} geändert. Wenn du diese Änderung nicht vorgenommen hast, wende dich sofort an den Support.',
    ],
    'owner_recovered' => [
        'title' => 'Inhaberzugang wiederhergestellt',
        'content' => 'Das Passwort von {account} wurde über die Dateiprüfung auf dem Server geändert. Zeit: {time}, Adresse: {ip}. Wenn du das nicht warst, ändere das Passwort und prüfe, wer die Dateien der Website bearbeiten kann.',
    ],
    'payment_success' => [
        'title' => 'Zahlung erfolgreich',
        'content' => 'Deine Zahlung von {amount} über {gateway} wurde verarbeitet. Transaktion: {transaction_id}.',
        'view_history' => 'Zahlungsverlauf',
    ],
    'balance_topup' => [
        'title' => 'Guthaben aufgeladen',
        'content' => 'Dein Guthaben wurde um {amount} aufgeladen. Aktuelles Guthaben: {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Rechnungsrückerstattung',
        'title' => 'Rückerstattung der Rechnung {transaction_id}',
        'content' => 'Die Zahlung {transaction_id} wurde zurückerstattet ({amount}). Der gutgeschriebene Betrag wurde von deinem Guthaben abgezogen.',
    ],
    'purchases_unblocked' => [
        'title' => 'Käufe sind wieder möglich',
        'content' => 'Die zurückerstattete Zahlung ist beglichen, daher wurde die Kaufsperre aufgehoben.',
    ],
    'balance_transfer_received' => [
        'title' => 'Überweisung erhalten',
        'content' => '{sender} hat dir {amount} gesendet.',
    ],
    'invoice_created' => [
        'title' => 'Rechnung erstellt',
        'content' => 'Eine Rechnung über {amount} wurde über {gateway} erstellt. Schließe die Zahlung ab, um dein Guthaben aufzuladen.',
        'pay_now' => 'Jetzt bezahlen',
    ],
    'email_verified' => [
        'title' => 'E-Mail bestätigt',
        'content' => 'Deine E-Mail-Adresse wurde bestätigt. Alle Funktionen sind jetzt verfügbar.',
    ],
    'grant_expiring' => [
        'label' => 'Ein Kauf läuft bald ab',
        'title' => 'Läuft bald ab: {item}',
        'content' => '«{item}» ist bis {date} aktiv. Verlängere es, um den Zugang zu behalten.',
    ],
    'grant_expired' => [
        'label' => 'Ein Kauf ist abgelaufen',
        'title' => 'Abgelaufen: {item}',
        'content' => '«{item}» ist am {date} abgelaufen und wurde von deinem Konto entfernt.',
    ],
    'data_export_ready' => [
        'title' => 'Deine Daten sind bereit',
        'content' => 'Das Archiv mit deinen Daten ist bereit. Der Link funktioniert, solange du in diesem Konto angemeldet bist.',
        'download' => 'Archiv herunterladen',
    ],
    'email' => [
        'footer' => 'Du erhältst diese E-Mail, weil du ein Konto auf {site_name} hast. Benachrichtigungen verwalten: {unsubscribe_url}',
    ],
];
