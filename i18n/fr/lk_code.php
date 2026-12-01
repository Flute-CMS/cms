<?php

return [
    'title' => 'Recharger avec un code : :gateway',
    'desc' => 'Saisissez le code acheté auprès du prestataire de paiement. Le montant crédité dépend du code.',
    'desc_shop' => 'Achetez un code dans la fenêtre ci-dessous, puis saisissez-le dans le champ en dessous. Le montant crédité dépend du code.',
    'field' => 'Code',
    'submit' => 'Utiliser le code',
    'credited' => 'Code accepté, votre solde a été rechargé.',
    'closed' => 'La recharge par codes n\'est pas disponible pour le moment.',
    'too_many' => 'Trop de tentatives de code. Réessayez dans une heure.',
    'bad_format' => 'Le code est mal saisi : lettres latines, chiffres, « - » et « _ » uniquement.',
    'busy' => 'Ce code est déjà en cours de vérification. Patientez quelques secondes.',
    'used' => 'Ce code a déjà été crédité.',
    'delayed' => 'Le code a été accepté mais le crédit n\'a pas abouti. Contactez le support, le paiement peut être retrouvé grâce au code.',
    'config_fee' => 'Un moyen de paiement par code ne doit pas comporter de frais : le code fixe la somme totale. Supprimez les frais, puis activez-le.',
    'config_currency' => 'Associez la devise :currency à ce moyen de paiement : les montants des codes sont comptés dans cette devise. Il ne peut pas être activé sans elle.',
];
