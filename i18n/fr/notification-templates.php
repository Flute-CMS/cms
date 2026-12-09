<?php

return [
    'vars' => [
        'account' => 'Compte',
        'name' => 'Nom d\'utilisateur',
        'ip' => 'Adresse IP',
        'device' => 'Appareil / navigateur',
        'time' => 'Date et heure',
        'amount' => 'Montant',
        'balance' => 'Solde actuel',
        'sender' => 'Expéditeur',
        'gateway' => 'Moyen de paiement',
        'transaction_id' => 'ID de transaction',
        'item' => 'Rôle ou article',
        'date' => 'Date d\'expiration',
        'url' => 'Lien',
    ],
    'welcome' => [
        'label' => 'Bienvenue après inscription',
        'title' => 'Bienvenue, {name} !',
        'content' => 'Merci pour votre inscription. Bienvenue !',
    ],
    'new_device_login' => [
        'title' => 'Connexion depuis un nouvel appareil',
        'content' => 'Une connexion depuis un nouvel appareil a été détectée : {device} (IP : {ip}) le {time}. Si ce n\'était pas vous, changez immédiatement votre mot de passe.',
    ],
    'password_changed' => [
        'title' => 'Mot de passe modifié',
        'content' => 'Votre mot de passe a été modifié le {time}. Si vous n\'êtes pas à l\'origine de ce changement, contactez immédiatement le support.',
    ],
    'owner_recovered' => [
        'title' => 'Accès propriétaire récupéré',
        'content' => 'Le mot de passe de {account} a été modifié via la vérification de fichier sur le serveur le {time}, depuis {ip}. Si ce n\'était pas vous, changez le mot de passe et vérifiez qui peut modifier les fichiers du site.',
    ],
    'payment_success' => [
        'title' => 'Paiement réussi',
        'content' => 'Votre paiement de {amount} via {gateway} a été traité. Transaction : {transaction_id}.',
        'view_history' => 'Historique des paiements',
    ],
    'balance_topup' => [
        'title' => 'Solde rechargé',
        'content' => 'Votre solde a été rechargé de {amount}. Solde actuel : {balance}.',
    ],
    'payment_refunded' => [
        'label' => 'Remboursement de facture',
        'title' => 'Remboursement de la facture {transaction_id}',
        'content' => 'Le paiement {transaction_id} a été remboursé ({amount}). Le montant crédité a été déduit de votre solde.',
    ],
    'purchases_unblocked' => [
        'title' => 'Les achats sont de nouveau disponibles',
        'content' => 'Le paiement remboursé est soldé, le blocage des achats a donc été levé.',
    ],
    'balance_transfer_received' => [
        'title' => 'Transfert reçu',
        'content' => '{sender} vous a envoyé {amount}.',
    ],
    'invoice_created' => [
        'title' => 'Facture créée',
        'content' => 'Une facture de {amount} a été créée via {gateway}. Finalisez le paiement pour recharger votre solde.',
        'pay_now' => 'Payer maintenant',
    ],
    'email_verified' => [
        'title' => 'E-mail confirmé',
        'content' => 'Votre adresse e-mail a été vérifiée. Toutes les fonctionnalités sont désormais disponibles.',
    ],
    'grant_expiring' => [
        'label' => 'Un achat arrive bientôt à expiration',
        'title' => 'Expire bientôt : {item}',
        'content' => '« {item} » est actif jusqu\'au {date}. Renouvelez-le pour conserver l\'accès.',
    ],
    'grant_expired' => [
        'label' => 'Un achat a expiré',
        'title' => 'Expiré : {item}',
        'content' => '« {item} » a expiré le {date} et a été retiré de votre compte.',
    ],
    'data_export_ready' => [
        'title' => 'Vos données sont prêtes',
        'content' => 'L\'archive contenant vos données est prête. Le lien fonctionne tant que vous êtes connecté à ce compte.',
        'download' => 'Télécharger l\'archive',
    ],
    'email' => [
        'footer' => 'Vous recevez cet e-mail car vous avez un compte sur {site_name}. Gérer les notifications : {unsubscribe_url}',
    ],
];
