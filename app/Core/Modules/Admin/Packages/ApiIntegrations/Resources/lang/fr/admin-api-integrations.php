<?php

return [
    'buttons' => [
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
    ],
    'messages' => [
        'nothing_selected' => 'Aucune sélection',
    ],
    'oauth' => [
        'title' => [
            'list' => 'Applications OAuth',
            'description' => 'Autres sites et applications où les joueurs peuvent se connecter avec leur compte de ce site.',
            'create' => 'Enregistrer une application',
            'edit' => 'Modifier l\'application',
        ],
        'empty' => 'Aucune application OAuth pour l\'instant',
        'empty_hint' => 'Enregistrez une application pour permettre à un autre site ou bot de connecter vos joueurs avec leur compte ici.',
        'buttons' => [
            'add' => 'Enregistrer une application',
            'regenerate' => 'Remplacer le secret',
        ],
        'confirms' => [
            'regenerate' => 'Remplacer le secret de cette application ? L\'ancien cessera immédiatement de fonctionner.',
            'delete' => 'Supprimer cette application ? Les joueurs ne pourront plus se connecter via celle-ci.',
        ],
        'reveal' => [
            'title' => 'Copiez la clé secrète de l\'application maintenant',
            'text' => 'La clé secrète de « :name » (ID :client_id) n\'est affichée qu\'une seule fois. Si vous la perdez, vous devrez en générer une nouvelle.',
        ],
        'stats' => [
            'total' => 'Applications',
            'confidential' => 'Applications serveur',
            'public' => 'Applications web et mobiles',
        ],
        'type' => [
            'confidential' => 'Application serveur',
            'public' => 'Application web ou mobile',
        ],
        'grants' => [
            'authorization_code' => 'Connecter les joueurs',
            'refresh_token' => 'Maintenir leur connexion',
            'client_credentials' => 'Fonctionner seul, sans joueur',
        ],
        'scopes' => [
            'openid' => 'Savoir qui s\'est connecté',
            'profile' => 'Voir le nom et l\'avatar',
            'email' => 'Voir l\'adresse e-mail',
        ],
        'fields' => [
            'name' => [
                'label' => 'Nom de l\'application',
                'placeholder' => 'Site de clan',
                'help' => 'Les joueurs voient ce nom lorsque l\'application demande à les connecter.',
            ],
            'client_id' => [
                'label' => 'ID de l\'application',
            ],
            'type' => [
                'label' => 'Type',
            ],
            'scopes' => [
                'label' => 'Ce à quoi l\'application peut accéder',
                'help' => 'Le joueur voit cette liste et l\'accepte lors de la connexion.',
            ],
            'grants' => [
                'label' => 'Ce que l\'application peut faire lors de la connexion',
                'help' => 'À modifier uniquement si le développeur de l\'application le demande. Le fonctionnement sans joueur est réservé aux applications serveur.',
            ],
            'redirect_uris' => [
                'label' => 'Adresses de retour',
                'help' => 'Où le joueur arrive après s\'être connecté. Le développeur de l\'application vous les fournit. Saisissez une adresse et appuyez sur Entrée ; la connexion vers toute autre adresse est refusée.',
            ],
            'confidential' => [
                'label' => 'Type d\'application',
                'server' => 'Site ou bot sur un serveur',
                'public' => 'Application web ou mobile',
                'help' => 'Un site ou bot sur un serveur reçoit un mot de passe secret, affiché une seule fois après l\'enregistrement. Une application web ou mobile ne peut pas garder de secret, elle n\'en reçoit donc aucun.',
            ],
            'created_at' => [
                'label' => 'Créée',
            ],
        ],
        'messages' => [
            'redirect_required' => 'Ajoutez au moins une adresse de retour, commençant par https://.',
            'created' => 'Application enregistrée. Copiez le secret maintenant, il n\'est affiché qu\'une seule fois.',
            'created_public' => 'Application enregistrée.',
            'updated' => 'Application mise à jour.',
            'deleted' => 'Application supprimée.',
            'not_found' => 'Application introuvable.',
            'secret_rotated' => 'Secret remplacé. Copiez-le maintenant, il n\'est affiché qu\'une seule fois.',
            'public_no_secret' => 'Les applications web et mobiles n\'ont pas de secret à remplacer.',
        ],
    ],
    'webhooks' => [
        'title' => [
            'list' => 'Webhooks',
            'description' => 'Le site prévient un autre service lorsqu\'un événement se produit ici (un paiement, un nouveau joueur), afin qu\'il puisse réagir : publier sur Discord, attribuer une récompense.',
            'create' => 'Ajouter un webhook',
            'edit' => 'Modifier le webhook',
        ],
        'empty' => 'Aucun webhook pour l\'instant',
        'empty_hint' => 'Ajoutez une adresse et choisissez les événements à lui signaler.',
        'buttons' => [
            'add' => 'Ajouter un webhook',
            'test' => 'Envoyer un test',
            'pause' => 'Mettre en pause',
            'resume' => 'Reprendre',
            'rotate' => 'Remplacer la clé de signature',
        ],
        'alerts' => [
            'stopped' => 'Un webhook s\'est arrêté après des échecs',
            'stopped_text' => 'L\'adresse a échoué :count fois d\'affilée, le site a donc cessé de lui envoyer des requêtes. Vérifiez l\'adresse et reprenez le webhook.',
            'queue_off' => 'Les webhooks ne partent pas',
            'queue_off_text' => 'La file de tâches ne tourne pas, les événements s\'accumulent. Vérifiez le planificateur dans les diagnostics.',
            'queue_check' => 'Ouvrir le planificateur',
        ],
        'confirms' => [
            'delete' => 'Supprimer ce webhook ? Il cessera immédiatement de recevoir des événements.',
            'rotate' => 'Remplacer la clé de signature ? L\'ancienne cessera immédiatement de fonctionner, pensez à mettre à jour votre service.',
        ],
        'reveal' => [
            'title' => 'Copiez la clé de signature maintenant',
            'text' => 'La clé de :url n\'est affichée qu\'une seule fois. Votre service l\'utilise pour vérifier qu\'une requête provient bien de ce site.',
        ],
        'stats' => [
            'total' => 'Adresses',
            'active' => 'Actif',
            'paused' => 'En pause',
        ],
        'status' => [
            'active' => 'Actif',
            'paused' => 'En pause',
            'failing' => 'Échecs',
            'failing_hint' => 'Livraisons échouées consécutives : :count. Une livraison réussie remet le compteur à zéro.',
        ],
        'groups' => [
            'everything' => 'Flux complet',
            'players' => 'Joueurs',
            'payments' => 'Paiements et achats',
            'moderation' => 'Modération et commentaires',
        ],
        'failures_count' => ':count échec|:count échecs',
        'http' => [
            'no_response' => 'aucune réponse',
            '2xx' => 'accepté',
            '3xx' => 'redirection, les webhooks ne la suivent pas',
            '4xx' => 'l\'adresse a rejeté la requête',
            '5xx' => 'erreur côté destinataire',
            401 => 'autorisation requise',
            403 => 'accès refusé',
            404 => 'adresse introuvable, vérifiez l\'URL',
            405 => 'l\'adresse refuse ces requêtes, vérifiez l\'URL',
            410 => 'adresse supprimée',
            413 => 'message trop volumineux',
            429 => 'trop de requêtes',
        ],
        'http_short' => [
            'ok' => 'Accepté',
            'redirect' => 'Redirection',
            'rejected' => 'Rejeté',
            'server_error' => 'Erreur serveur',
            'no_response' => 'Aucune réponse',
        ],
        'events' => [
            'all' => 'Tous les événements, y compris les futurs',
            'webhook_test' => 'Test de webhook',
            'user_registered' => 'Un nouveau joueur s\'est inscrit',
            'user_updated' => 'Un joueur a modifié son profil',
            'payment_completed' => 'Un paiement a été effectué',
            'payment_refunded' => 'Un paiement a été remboursé, en totalité ou en partie',
            'payment_dispute_opened' => 'Le payeur a contesté un paiement auprès de sa banque',
            'payment_dispute_resolved' => 'Un litige de paiement a été résolu',
            'moderation_item_arrived' => 'Un nouvel élément est arrivé dans une file de modération',
            'comment_published' => 'Un commentaire est devenu visible par tous',
            'player_linked' => 'Un compte de jeu a été lié à un compte du site',
            'player_unlinked' => 'Un compte de jeu a été dissocié d\'un compte du site',
            'purchase_completed' => 'Un achat a été effectué avec le solde du site',
            'purchase_refunded' => 'L\'argent d\'un achat par solde a été remboursé',
        ],
        'formats' => [
            'json' => 'Mon propre service',
            'discord' => 'Canal Discord',
        ],
        'fields' => [
            'url' => [
                'label' => 'Adresse',
                'help_json' => 'Une adresse https:// de votre service. Le site y envoie les détails de l\'événement au format JSON. Après l\'enregistrement, vous recevez une clé secrète une seule fois : votre service l\'utilise pour vérifier qu\'un message provient bien de ce site.',
                'help_json_edit' => 'Les événements arrivent ici au format JSON. La clé de signature a été affichée lors de la création du webhook ; générez-en une nouvelle depuis le menu de la ligne avec « Remplacer la clé de signature ».',
                'help_discord' => 'Copiez-la dans Discord : paramètres du canal → Intégrations → Webhooks. Le site publiera un message prêt à l\'emploi dans ce canal.',
            ],
            'format' => [
                'label' => 'Où envoyer',
            ],
            'events' => [
                'label' => 'Événements',
                'help' => 'Ce qu\'il faut envoyer à cette adresse.',
            ],
            'active' => [
                'label' => 'Actif',
                'help' => 'Désactivez pour suspendre les envois un moment sans supprimer le webhook.',
            ],
            'state' => [
                'label' => 'État',
            ],
            'failures' => [
                'label' => 'Échecs',
            ],
            'last_status' => [
                'label' => 'Dernier statut',
            ],
            'created_at' => [
                'label' => 'Créé',
            ],
        ],
        'messages' => [
            'url_private' => 'L\'adresse doit être accessible depuis Internet. Les adresses locales ou inexistantes ne fonctionneront pas.',
            'url_https' => 'Saisissez une adresse complète commençant par https://',
            'discord_url' => 'Une adresse de webhook Discord ressemble à https://discord.com/api/webhooks/… Copiez-la depuis les paramètres du canal : Intégrations → Webhooks.',
            'created_unsigned' => 'Webhook ajouté.',
            'events_required' => 'Sélectionnez au moins un événement.',
            'created' => 'Webhook ajouté. Copiez la clé secrète maintenant, elle ne s\'affiche qu\'une seule fois.',
            'updated' => 'Webhook mis à jour.',
            'secret_rotated' => 'Clé de signature remplacée. Copiez-la maintenant, elle n\'est affichée qu\'une seule fois.',
            'deleted' => 'Webhook supprimé.',
            'not_found' => 'Webhook introuvable.',
            'resumed' => 'Webhook réactivé.',
            'paused' => 'Webhook mis en pause.',
            'test_ok' => 'L\'événement de test est arrivé, l\'adresse a répondu :status.',
            'test_failed' => 'L\'événement de test n\'est pas arrivé : :reason',
        ],
    ],
];
