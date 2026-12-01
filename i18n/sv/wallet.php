<?php

return [
    'errors' => [
        'purchases_blocked' => 'Köp på det här kontot är blockerade eftersom en betalning har återbetalats. Fyll på till ett icke-negativt saldo eller kontakta administrationen.',
        'transfer_disabled' => 'Överföringar av saldo är avstängda.',
        'transfer_self' => 'Du kan inte överföra saldo till dig själv.',
        'transfer_min' => 'Minsta överföring är :min.',
        'transfer_max' => 'Största överföring är :max.',
        'transfer_daily' => 'Gränsen för överföringar under 24 timmar är nådd. Kvar att använda: :left.',
        'insufficient' => 'Otillräckligt saldo.',
        'code_2fa' => 'Fel tvåfaktorskod.',
        'amount_invalid' => 'Ange beloppet som ska överföras.',
        'recipient_not_found' => 'Mottagaren hittades inte.',
        'too_many' => 'För många försök. Vänta en minut.',
    ],
    'history' => [
        'chargeback' => 'Återkrav av faktura :tx',
        'refund' => 'Återbetalning av faktura :tx',
        'dispute_won' => 'Tvist om faktura :tx vanns, beloppet återbetalat',
        'transfer_out' => 'Överföring till :name',
        'transfer_in' => 'Överföring från :name',
    ],
    'chargeback' => [
        'admin_opened' => 'Banken har öppnat en tvist om betalning :tx. Inget har debiterats ännu (eller :amount, om debitering vid öppning är på).',
        'admin_won' => 'Tvist om betalning :tx vanns. :amount återbetalat, köpblocket hävt.',
        'admin_title' => 'Återkrav: :name',
        'admin_blocked' => 'Betalning :tx återbetalades, :amount debiterat. Saldot blev negativt, så köp är blockerade tills det är reglerat.',
        'admin_recorded' => 'Betalning :tx återbetalades, :amount debiterat. Saldot förblev icke-negativt, så köp blockerades inte.',
        'ban_reason' => 'Återkrav av betalning :tx',
    ],
    'transfer' => [
        'title' => 'Överför saldo',
        'button' => 'Överför',
        'menu_item' => 'Överför saldo',
        'recipient' => 'Mottagare',
        'recipient_placeholder' => 'Inloggning, ID eller profillänk',
        'amount' => 'Belopp',
        'code' => 'Kod från 2FA-appen',
        'fee_hint' => 'En avgift på :percent% tas ut utöver beloppet.',
        'submit' => 'Överför',
        'success' => 'Skickade :amount till :name.',
    ],
];
