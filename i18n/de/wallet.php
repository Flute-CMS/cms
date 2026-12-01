<?php

return [
    'errors' => [
        'purchases_blocked' => 'Käufe auf diesem Konto sind blockiert, weil eine Zahlung erstattet wurde. Lade dein Guthaben auf einen nicht-negativen Stand auf oder wende dich an die Administration.',
        'transfer_disabled' => 'Guthabenübertragungen sind deaktiviert.',
        'transfer_self' => 'Du kannst kein Guthaben an dich selbst übertragen.',
        'transfer_min' => 'Die Mindestübertragung beträgt :min.',
        'transfer_max' => 'Die maximale Übertragung beträgt :max.',
        'transfer_daily' => 'Das 24-Stunden-Limit für Übertragungen ist erreicht. Noch verfügbar: :left.',
        'insufficient' => 'Nicht genügend Guthaben.',
        'code_2fa' => 'Falscher Zwei-Faktor-Code.',
        'amount_invalid' => 'Gib den zu übertragenden Betrag ein.',
        'recipient_not_found' => 'Empfänger nicht gefunden.',
        'too_many' => 'Zu viele Versuche. Warte eine Minute.',
    ],
    'history' => [
        'chargeback' => 'Rückbuchung der Rechnung :tx',
        'refund' => 'Erstattung der Rechnung :tx',
        'dispute_won' => 'Einspruch zur Rechnung :tx gewonnen, Betrag zurückerstattet',
        'transfer_out' => 'Übertragung an :name',
        'transfer_in' => 'Übertragung von :name',
    ],
    'chargeback' => [
        'admin_opened' => 'Die Bank hat einen Einspruch zu Zahlung :tx eröffnet. Noch nichts abgebucht (oder :amount, falls Abbuchung bei Eröffnung aktiv ist).',
        'admin_won' => 'Einspruch zu Zahlung :tx gewonnen. :amount zurückerstattet, Kaufsperre aufgehoben.',
        'admin_title' => 'Rückbuchung: :name',
        'admin_blocked' => 'Zahlung :tx wurde erstattet, :amount abgebucht. Das Guthaben ist negativ geworden, daher sind Käufe blockiert, bis es ausgeglichen ist.',
        'admin_recorded' => 'Zahlung :tx wurde erstattet, :amount abgebucht. Das Guthaben blieb nicht-negativ, daher wurden Käufe nicht blockiert.',
        'ban_reason' => 'Zahlungsrückbuchung :tx',
    ],
    'transfer' => [
        'title' => 'Guthaben übertragen',
        'button' => 'Übertragen',
        'menu_item' => 'Guthaben übertragen',
        'recipient' => 'Empfänger',
        'recipient_placeholder' => 'Login, ID oder Profillink',
        'amount' => 'Betrag',
        'code' => '2FA-App-Code',
        'fee_hint' => 'Auf den Betrag wird eine Gebühr von :percent% erhoben.',
        'submit' => 'Übertragen',
        'success' => ':amount an :name gesendet.',
    ],
];
