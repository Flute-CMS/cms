<?php

return [
    'errors' => [
        'purchases_blocked' => 'Les achats sur ce compte sont bloqués car un paiement a été remboursé. Rechargez pour atteindre un solde positif ou contactez l\'administration.',
        'transfer_disabled' => 'Les transferts de solde sont désactivés.',
        'transfer_self' => 'Vous ne pouvez pas vous transférer du solde à vous-même.',
        'transfer_min' => 'Le transfert minimum est de :min.',
        'transfer_max' => 'Le transfert maximum est de :max.',
        'transfer_daily' => 'La limite de transfert sur 24 heures est atteinte. Encore disponible : :left.',
        'insufficient' => 'Solde insuffisant.',
        'code_2fa' => 'Code de double authentification incorrect.',
        'amount_invalid' => 'Saisissez le montant à transférer.',
        'recipient_not_found' => 'Destinataire introuvable.',
        'too_many' => 'Trop de tentatives. Patientez une minute.',
    ],
    'history' => [
        'chargeback' => 'Rétrofacturation de la facture :tx',
        'refund' => 'Remboursement de la facture :tx',
        'dispute_won' => 'Litige sur la facture :tx gagné, montant restitué',
        'transfer_out' => 'Transfert vers :name',
        'transfer_in' => 'Transfert de :name',
    ],
    'chargeback' => [
        'admin_opened' => 'La banque a ouvert un litige sur le paiement :tx. Rien n\'a encore été débité (ou :amount, si le débit à l\'ouverture est activé).',
        'admin_won' => 'Litige sur le paiement :tx gagné. :amount restitué, blocage des achats levé.',
        'admin_title' => 'Rétrofacturation : :name',
        'admin_blocked' => 'Le paiement :tx a été remboursé, :amount débité. Le solde est devenu négatif, les achats sont donc bloqués jusqu\'à régularisation.',
        'admin_recorded' => 'Le paiement :tx a été remboursé, :amount débité. Le solde est resté positif, les achats n\'ont donc pas été bloqués.',
        'ban_reason' => 'Rétrofacturation du paiement :tx',
    ],
    'transfer' => [
        'title' => 'Transférer du solde',
        'button' => 'Transférer',
        'menu_item' => 'Transférer du solde',
        'recipient' => 'Destinataire',
        'recipient_placeholder' => 'Identifiant, ID ou lien du profil',
        'amount' => 'Montant',
        'code' => 'Code de l\'app 2FA',
        'fee_hint' => 'Des frais de :percent% sont appliqués en plus du montant.',
        'submit' => 'Transférer',
        'success' => ':amount envoyés à :name.',
    ],
];
