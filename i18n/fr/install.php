<?php

return [
    'locked' => 'Ce site est déjà installé, mais ses réglages ont été écrasés. Restaurez le dossier config depuis une sauvegarde. Pour tout réinstaller, supprimez le fichier storage/.installed.',
    'title' => 'Installation de Flute',
    'error_back' => 'Retour à l\'installation',
    'requirements' => [
        'installed' => 'installé',
        'not_installed' => 'non installé',
        'writable' => 'accessible en écriture',
        'not_writable' => 'non accessible en écriture',
    ],
    'common' => [
        'next' => 'Continuer',
        'back' => 'Retour',
        'change' => 'Modifier',
        'copy' => 'Copier',
        'language' => 'Langue de l\'installation',
        'checking' => 'Vérification',
        'lost' => 'Le serveur n\'a pas répondu. Vérifiez votre connexion et réessayez.',
        'skip' => 'Passer',
    ],
    'lang' => [
        'title' => 'Choisissez une langue',
    ],
    'host' => [
        'title' => 'Où le site est-il hébergé',
        'lead' => 'Nous vous montrerons où cliquer dans votre propre panneau.',
        'detected' => 'Il semble que ce soit :panel. Sinon, choisissez le vôtre.',
        'own_hint' => 'sans panneau, accès SSH',
        'unsure' => 'Un doute ? Le lien vers votre panneau se trouve dans l\'e-mail de votre hébergeur.',
        'label' => 'Hébergement',
    ],
    'check' => [
        'extensions' => 'Extensions : :passed sur :total',
        'folders' => 'Dossiers pour les fichiers',
        'title' => 'Le serveur a besoin d\'un réglage',
        'lead' => ':passed vérifications réussies sur :total. Le site ne démarrera pas sans les autres.',
        'again' => 'Vérifier à nouveau',
        'still' => 'Pas encore corrigé. Si vous venez de modifier les réglages, patientez une minute : l\'hébergeur les applique avec un léger délai.',
        'guide' => 'Comment activer une extension PHP',
        'advice_title' => 'Le serveur est prêt, et il peut être plus rapide',
        'advice_lead' => 'Rien de tout cela ne bloque l\'installation. Corrigez ce que vous pouvez tant que le panneau d\'hébergement est ouvert, ou continuez.',
        'advice_more' => 'À corriger aussi — cela ne bloque pas l\'installation :',
        'advice_later' => 'Après l\'installation, l\'administration vérifie aussi la compression et la mise en cache sur le site en ligne et conserve cette liste dans « À propos du système ».',
        'speed_guide' => 'Où accélérer le site',
        'ext' => [
            'title' => 'L\'extension PHP « :name » n\'est pas activée',
            'text' => 'Elle s\'active dans les réglages PHP de votre hébergement.',
        ],
        'php' => [
            'title' => 'PHP :name ou une version plus récente est requis',
            'text' => 'Le site fonctionne avec PHP :current. La version se change dans les réglages du site, chez votre hébergeur.',
        ],
        'dir' => [
            'title' => 'Le dossier « :name » n\'est pas accessible en écriture',
            'text' => 'Le site y enregistre des fichiers. Désignez comme propriétaire de ce dossier l\'utilisateur sous lequel le site fonctionne.',
        ],
    ],
    'db' => [
        'title' => 'Connectez une base de données',
        'lead' => 'Le site y conserve les joueurs, les achats et les réglages. Une base se crée en une minute dans le panneau de votre hébergeur.',
        'kind' => 'Type de base',
        'name' => 'Nom de la base',
        'user' => 'Utilisateur de la base',
        'password' => 'Mot de passe de la base',
        'password_ph' => 'Collez le mot de passe — nous le vérifions nous-mêmes',
        'owner_password' => 'Mot de passe du compte propriétaire',
        'host' => 'Serveur de la base',
        'port' => 'Port',
        'busy' => 'Vérification de la connexion',
        'saved' => 'La base de données est déjà connectée. Inutile de saisir à nouveau le mot de passe.',
        'guide' => 'Où trouver ces informations',
        'guide_note' => 'Pas d\'accès au panneau ? Votre hébergeur envoie ces mêmes informations par e-mail après la création de la base.',
        'prefix_note' => 'Le panneau ajoute « :prefix » devant le nom de la base et celui de l\'utilisateur — saisissez-les en entier.',
        'ok' => [
            'empty' => 'Connecté : :server, la base est vide.',
            'used' => 'Connecté : :server. La base contient déjà des tables (:count) — le site ajoutera les siennes à côté.',
            'missing' => 'Connecté : :server. La base « :database » n\'existe pas encore — l\'installation la créera.',
        ],
        'err' => [
            'name' => 'Le nom d\'une base ne peut contenir que des lettres latines, des chiffres et des tirets bas.',
            'name_empty' => 'Saisissez le nom de la base.',
            'user_empty' => 'Saisissez l\'utilisateur de la base.',
            'host' => 'L\'adresse du serveur de la base contient des caractères en trop. C\'est généralement localhost.',
            'port' => 'Le port est un nombre : en général 3306 pour MySQL et 5432 pour PostgreSQL.',
            'driver' => 'L\'extension PHP « :driver » n\'est pas activée sur le serveur ; sans elle, le site ne peut pas accéder à ce type de base.',
            'denied' => 'L\'utilisateur ou le mot de passe n\'a pas été accepté. Vérifiez-les dans le panneau de votre hébergeur, à la rubrique des bases de données.',
            'unreachable' => 'Le serveur de la base ne répond pas. Vérifiez l\'adresse et le port : le plus souvent localhost et 3306.',
            'no_access' => 'Le mot de passe est correct, mais l\'utilisateur n\'a pas accès à la base « :database ». Accordez-lui cet accès dans le panneau de votre hébergeur.',
            'cannot_create' => 'La base « :database » n\'existe pas, et cet utilisateur ne peut pas la créer. Créez-la dans le panneau de votre hébergeur, puis réessayez.',
            'old' => ':server :current est trop ancien. La version :required ou une version plus récente est requise.',
            'taken' => 'Un site Flute est déjà installé dans cette base. Choisissez une base vide ou supprimez-en les anciennes tables.',
            'unknown' => 'Connexion à la base impossible. Vérifiez l\'adresse du serveur, le nom de la base, l\'utilisateur et le mot de passe.',
        ],
    ],
    'you' => [
        'title' => 'Vous et votre site',
        'lead' => 'Vous vous connecterez en tant que propriétaire avec ce compte.',
        'email' => 'E-mail',
        'password' => 'Mot de passe',
        'password_ph' => 'Au moins 8 caractères',
        'generate' => 'Générer',
        'site' => 'Nom du site',
        'site_ph' => 'Par exemple, Arena Community',
        'login' => 'Identifiant de connexion',
        'url' => 'Adresse du site',
        'timezone' => 'Fuseau horaire',
        'language' => 'Langue du site',
        'key_ok' => 'La clé est enregistrée. Le site se connectera à la fin de l\'installation.',
        'key_bad' => 'La clé n\'a pas été acceptée. Copiez-la une nouvelle fois depuis votre compte flute-cms.com.',
        'preview' => 'Une esquisse de votre site. Elle se complète au fil de vos réponses.',
        'owner' => 'propriétaire',
        'err' => [
            'email' => 'Vérifiez l\'e-mail : l\'adresse contient une erreur.',
            'login' => 'Un identifiant compte 6 à 20 lettres latines, chiffres, points, traits d\'union ou tirets bas.',
            'password' => 'Le mot de passe doit compter au moins 8 caractères.',
            'name' => 'Saisissez le nom du site, 100 caractères au maximum.',
            'url' => 'L\'adresse du site doit commencer par http:// ou https://.',
            'timezone' => 'Impossible de détecter le fuseau horaire.',
            'owner' => 'Le compte propriétaire existe déjà. Saisissez son mot de passe pour poursuivre l’installation.',
        ],
    ],
    'game' => [
        'title' => 'À quoi joue votre communauté',
        'lead' => 'Nous mettrons en place une apparence et des pages prêtes pour ce jeu. Vous pourrez les modifier plus tard.',
        'database' => 'Base de données',
        'owner' => 'Propriétaire',
        'install' => 'Installer',
        'welcome' => 'Communauté :game',
        'none' => 'Il n\'y a pas d\'ensemble prêt à l\'emploi. Le site sera installé vierge ; réglez son apparence dans Studio.',
    ],
    'key' => [
        'title' => 'Clé Flute',
        'lead' => 'La clé de votre compte flute-cms.com donne accès aux mises à jour du moteur et au catalogue de modules. Vous pouvez passer cette étape et ajouter la clé plus tard dans l\'administration.',
        'label' => 'Clé',
        'mods_title' => 'À installer avec le site',
        'mods_wait' => 'Saisissez la clé — nous afficherons les modules que vous pouvez installer tout de suite.',
        'mods_lead' => 'Les modules cochés s\'installent juste après le site.',
        'mods_none' => 'Le catalogue de modules n\'est pas disponible pour le moment. Vous pourrez installer des modules plus tard dans l\'administration.',
        'mods_later' => 'La clé est connectée. Installez les modules dans l\'administration, rubrique « Extensions ».',
        'mods_recommended' => 'Recommandés pour votre jeu',
    ],
    'server' => [
        'title' => 'Ajoutez un serveur de jeu',
        'lead' => 'Le site affichera son état, sa carte et ses joueurs. Vous pouvez passer cette étape et ajouter un serveur plus tard.',
        'address' => 'Adresse du serveur',
        'map' => 'Carte',
        'players' => 'Joueurs',
        'card_wait' => 'Votre serveur apparaîtra ici',
        'online' => 'Le serveur répond : :name.',
        'offline' => 'Le serveur n\'a pas répondu. Nous l\'ajouterons quand même — vous pourrez corriger l\'adresse et le port dans l\'administration.',
        'bad' => 'Une adresse ressemble à 1.2.3.4:27015 ou à play.example.com.',
    ],
    'steam' => [
        'title' => 'Connexion avec Steam',
        'lead' => 'Les joueurs pourront se connecter avec Steam, et vous associerez votre propre compte juste après l\'installation. Il faut pour cela une clé Steam Web API, qui est gratuite. Vous pouvez passer cette étape.',
        'label' => 'Clé Steam Web API',
        'get' => 'Obtenir une clé sur le site de Steam',
        'domain' => 'Saisissez :host dans le champ « Domain Name ».',
        'ok' => 'La clé a le bon format. Steam la vérifiera à la première connexion.',
        'bad' => 'Une clé Steam compte 32 caractères : des chiffres et des lettres de A à F.',
    ],
    'cron' => [
        'title' => 'Activez les tâches de fond',
        'lead' => 'Sans elles, les e-mails et les notifications ne partent pas, les mises à jour ne s\'installent pas et rien de ce qui est différé ne se produit : les achats n\'expirent pas, les exports de données ne se lancent pas. Ajoutez au planificateur de votre hébergeur une tâche qui s\'exécute chaque minute.',
        'guide' => 'Où ajouter la tâche',
        'waiting' => 'En attente de la première exécution. Cela prend généralement jusqu\'à une minute.',
        'ok' => 'Les tâches de fond fonctionnent.',
        'later' => 'Vous pouvez continuer et les activer plus tard — l\'administration vous le rappellera.',
        'skip' => 'Je le ferai plus tard',
        'added' => 'L\'installateur a déjà ajouté la tâche au planificateur du panneau, vous n\'avez rien à faire. Elle s\'exécute une fois par minute.',
    ],
    'connect' => [
        'via' => 'Via :panel',
        'manual' => 'Je le ferai moi-même',
        'lead' => 'L\'installateur crée lui-même la base de données et ajoute les tâches de fond. Il lui faut pour cela vos identifiants du panneau.',
        'address' => 'Adresse du panneau',
        'site' => 'Site',
        'pick' => 'Le panneau contient plusieurs sites. Choisissez celui que vous installez et cliquez à nouveau.',
        'no_sites' => 'Le panneau n\'a affiché aucun site pour ces identifiants.',
        'login' => 'Identifiant du panneau',
        'secret' => 'Mot de passe du panneau',
        'hint_hestia' => 'Il faut l\'administrateur du panneau. Une clé d\'accès peut remplacer le mot de passe.',
        'hint_plesk' => 'N\'importe quel utilisateur Plesk peut créer la base ; seul l\'administrateur du serveur ajoute la tâche et les extensions. Une clé API peut remplacer le mot de passe.',
        'guide' => 'Ce que fera l\'installateur',
        'steps' => 'Il crée une base de données et son utilisateur avec un mot de passe robuste.
Il ajoute au planificateur une tâche qui s\'exécute chaque minute.
Il renseigne lui-même ici les informations de la base — rien à recopier.',
        'note' => 'Les identifiants servent une seule fois et ne sont enregistrés nulle part.',
        'go' => 'Créer la base de données',
        'busy' => 'Création de la base de données dans le panneau…',
        'made' => 'La base « :name » a été créée via :panel.',
        'made_cron' => 'Les tâches de fond ont été ajoutées aussi.',
        'ext_via' => 'Activer via :panel',
        'ext_go' => 'Activer les extensions',
        'ext_busy' => 'Le panneau installe les extensions. Cela prend généralement moins d\'une minute ; la page s\'actualise toute seule.',
        'ext_left' => 'Le panneau ne propose pas ces extensions : :names. Activez-les en suivant le guide à droite.',
        'err' => [
            'auth' => 'Le panneau n\'a pas accepté l\'identifiant ou le mot de passe.',
            'address' => 'L\'installateur ne communique qu\'avec un panneau situé sur ce même serveur. Saisissez 127.0.0.1 avec le port du panneau, par exemple 127.0.0.1:8888.',
            'unreachable' => 'Le panneau ne répond pas sur ce serveur. Faites cette étape vous-même — le guide est à droite.',
            'rights' => 'Le panneau n\'autorise pas cet utilisateur à le faire. Connectez-vous en tant qu\'administrateur du serveur ou faites l\'étape vous-même.',
            'limit' => 'Votre offre dans le panneau n\'a plus de bases de données ou de tâches planifiées disponibles.',
            'exists' => 'Une base portant ce nom existe déjà. Créez-en une vous-même sous un autre nom.',
            'twofa' => 'Le panneau demande un code de connexion, et l\'installateur ne peut pas se connecter ainsi. Faites l\'étape vous-même.',
            'hestia_blocked' => 'HestiaCP n\'accepte pas les requêtes venant du serveur lui-même. Exécutez-y en tant que root : v-add-sys-api-ip 127.0.0.1 — puis cliquez à nouveau.',
            'hestia_off' => 'L\'API est désactivée dans HestiaCP. Activez-la : « Server settings », « System », « API ».',
            'unknown' => 'Le panneau a répondu par une erreur. Faites l\'étape vous-même — le guide est à droite.',
        ],
    ],
    'run' => [
        'title' => 'Installation en cours',
        'lead' => 'En général, moins d\'une minute. En cas d\'interruption, rouvrez cette page — nous reprendrons au même endroit.',
        'database' => 'Connexion de la base de données',
        'schema' => 'Préparation de la base de données',
        'tables' => 'Création des tables et des rôles',
        'account' => 'Création de votre compte et de votre site',
        'starter' => 'Préparation des pages et de l\'apparence',
        'extras' => 'Ajout du serveur et de la connexion Steam',
        'finish' => 'Vérification que tout fonctionne',
        'failed' => 'L\'installation s\'est arrêtée',
        'retry' => 'Réessayer',
        'fix' => 'Corriger les réponses',
        'building' => 'Construction du site.',
        'slow' => 'Toujours en cours, depuis :time.',
        'err' => [
            'unknown' => 'Cette étape d\'installation n\'existe pas.',
            'order' => 'L\'étape précédente doit d\'abord être terminée. Rechargez la page.',
            'database' => 'Impossible d\'enregistrer la connexion à la base. Vérifiez que le dossier config est accessible en écriture.',
            'schema' => 'Impossible de préparer la base de données. Les détails se trouvent dans storage/logs. Réessayez.',
            'tables' => 'Impossible de créer les tables. Les détails se trouvent dans storage/logs. Réessayez.',
            'account' => 'Impossible de créer le compte. Les détails se trouvent dans storage/logs. Réessayez.',
            'starter' => 'Impossible de préparer les pages.',
            'extras' => 'Impossible d\'ajouter le serveur et Steam. Vous pourrez les configurer plus tard dans l\'administration.',
            'finish' => 'Impossible de terminer l\'installation. Les détails se trouvent dans storage/logs.',
            'no_owner' => 'Le compte du propriétaire n\'a aucun droit. Revenez à « Vous et votre site » et créez-le à nouveau.',
            'db_locked' => 'Le compte propriétaire se trouve déjà dans cette base de données : impossible de changer de base maintenant.',
            'db_lost' => 'La base de données ne répond pas. Saisissez le mot de passe du compte propriétaire pour en connecter une autre.',
            'db_lost_old' => 'La base de données ne répond pas et cette installation ne garde aucune trace du propriétaire pour vérifier un mot de passe. Corrigez la connexion dans config/database.php.',
        ],
    ],
    'done' => [
        'title' => 'Le site « :name » est installé',
        'ready' => 'Votre site est prêt',
        'lead_in' => 'Vous êtes déjà connecté en tant que propriétaire.',
        'lead_out' => 'Connectez-vous sur le site avec l\'e-mail et le mot de passe que vous venez de saisir — l\'administration s\'ouvre une fois connecté.',
        'admin' => 'Ouvrir l\'administration',
        'draft' => 'Les pages et l\'apparence pour :game sont enregistrées comme brouillon. Ouvrez l\'éditeur, parcourez-les et publiez.',
        'studio' => 'Ouvrir l\'éditeur',
        'steam' => 'Associer Steam',
        'mods_run' => 'Installation des modules, :at sur :count : :name',
        'mods_ok' => 'Modules installés : :count.',
        'mods_unbound' => 'Les modules n\'ont pas été installés : le site n\'est pas encore connecté à Flute. Connectez-le dans l\'administration, section « Extensions ».',
        'mods_bad' => 'Non installés : :names. Installez-les depuis l\'administration, elle en indiquera la raison.',
        'site' => 'Ouvrir le site',
        'next' => '« Premiers pas » vous attend dans le menu latéral de l\'administration : logo, paiements, rôles.',
        'link_title' => 'Reliez le serveur au site',
        'link_text' => 'Installez le plugin sur le serveur de jeu et exécutez la commande dans sa console. La commande ne s\'affiche qu\'une fois — copiez-la maintenant.',
        'link_download' => 'Télécharger le plugin',
    ],
    'panels' => [
        'last' => 'Copiez le nom, l\'utilisateur et le mot de passe dans les champs à gauche.',
        'back' => 'Revenez ici et cliquez sur « Vérifier à nouveau ».',
        'fast' => [
            'db' => 'Ouvrez « Management » dans le menu, puis « Databases ».
Cliquez sur « New database ». Indiquez un nom et un mot de passe — le panneau renseigne lui-même l\'identifiant de l\'utilisateur.',
            'ext' => 'Ouvrez « Management » dans le menu, puis « PHP ».
Dans l\'onglet « PHP modules », choisissez la version PHP de votre site, trouvez l\'extension et cliquez sur l\'icône d\'installation de sa ligne.',
            'cron' => 'Ouvrez « Management » dans le menu, puis « Scheduler », et cliquez sur « New task ».
Passez en « Classic mode » et collez la ligne entière dans le champ « Task ».',
            'speed' => 'Ouvrez la fiche du site, puis « Settings », l’onglet « Backend (PHP, Reverse proxy, etc.) », et choisissez le gestionnaire PHP-FPM.
Dans l’onglet « Static content », cochez « Enable Gzip », réglez le niveau de compression sur 5 et une « Caching period (days) », par exemple 30.
Dans l’onglet « HTTPS », choisissez un certificat dans « SSL certificate (https) » : l’option « Enable HTTP2 » devient alors disponible.
Installez Redis dans « Applications », puis, en SSH, ouvrez-le au site par un socket, pas en TCP sans mot de passe : l’installateur y gardera alors le cache du site.
OPcache est déjà activé dans le PHP du panneau. Pour qu’il ne revérifie plus les fichiers, ouvrez « PHP settings » dans la fiche du site, cherchez opcache.validate_timestamps et mettez 0.',
        ],
        'isp' => [
            'db' => 'Ouvrez « Databases » et cliquez sur « Create a database ».
Indiquez un nom, un utilisateur et un mot de passe. Le panneau peut générer le mot de passe.',
            'ext' => 'Ouvrez « PHP » et choisissez la version PHP de votre site.
Sous « Extensions », cliquez sur « Install » ou « Enable » à côté de celle qu\'il vous faut.',
            'cron' => 'Ouvrez « CRON jobs » et créez une tâche.',
            'speed' => 'Dans les réglages du site, choisissez le mode PHP « FastCGI (Nginx + PHP-FPM) ».
Dans ces mêmes réglages, activez la compression au niveau 5 et la mise en cache des fichiers statiques.
Dans « PHP », choisissez la version du site et activez opcache dans « Extensions ».
L\'administrateur active HTTP/2 dans les réglages du serveur web — chaque site avec un certificat SSL en profite.',
        ],
        'hestia' => [
            'db' => 'Ouvrez l\'onglet « DB » et cliquez sur « Add Database ».
Indiquez un nom, un utilisateur et un mot de passe.',
            'ext' => 'Connectez-vous au serveur en SSH.
Exécutez la commande ci-dessous.',
            'cron' => 'Ouvrez l\'onglet « CRON » et cliquez sur « Add Cron Job ».',
            'speed' => 'Ouvrez « Web », modifiez le site et activez SSL avec Let\'s Encrypt.
Les réglages PHP se font dans le pool PHP-FPM du site ou dans .user.ini : ajoutez les lignes ci-dessous et redémarrez PHP.
Installez Redis en SSH (apt install redis-server) et ouvrez-le au site uniquement par un socket, pas en TCP sans mot de passe : l\'installateur y garde alors le cache du site.',
        ],
        'cpanel' => [
            'db' => 'Sous « Databases », ouvrez « Database Wizard ».
Créez une base et un utilisateur. À l\'étape des privilèges, cochez « All privileges ».',
            'ext' => 'Sous « Software », ouvrez « Select PHP Version » et cochez l\'extension.
Si cet élément n\'existe pas, c\'est l\'assistance de votre hébergeur qui active les extensions — écrivez-lui.',
            'cron' => 'Sous « Advanced », ouvrez « Cron Jobs » et cliquez sur « Add New Cron Job ».',
            'speed' => 'Dans « Software », ouvrez « Optimize Website » et choisissez « Compress All Content ».
OPcache et HTTP/2 sont configurés par l\'administrateur du serveur dans WHM, « EasyApache 4 » : l\'extension opcache et le module mod_http2. Sur un hébergement mutualisé, contactez le support.
Sur cPanel, Redis est aussi installé par l\'administrateur.',
        ],
        'plesk' => [
            'db' => 'Dans « Websites & Domains », ouvrez « Databases » et cliquez sur « Add Database ».
Créez un utilisateur et un mot de passe dans la même fenêtre.',
            'ext' => 'Ouvrez « Tools & Settings », puis « PHP Settings ».
Choisissez la version PHP de votre site et cochez l\'extension dans l\'onglet « Extensions ». Seul l\'administrateur du serveur voit cette rubrique.',
            'cron' => 'Dans « Websites & Domains », ouvrez « Scheduled Tasks » et cliquez sur « Add Task ».
Dans « Run », choisissez « Cron style » et saisissez * * * * *.',
            'speed' => 'Dans « Websites & Domains », ouvrez les réglages « PHP » du site et activez opcache.enable.
Émettez un certificat SSL pour le site : avec lui, Plesk sert les pages en HTTP/2 et les compresse lui-même avec brotli.
L\'administrateur peut optimiser PHP et nginx d\'un coup : « Tools & Settings », « Performance Booster ».
Redis est installé par l\'administrateur du serveur (en SSH ou avec l\'extension Docker) ; l\'installateur ne l\'utilise que par un socket fermé aux autres comptes ou avec un mot de passe.',
        ],
        'own' => [
            'name' => 'Serveur personnel',
            'db' => 'Connectez-vous au serveur en SSH et ouvrez la console MySQL.
Exécutez les commandes ci-dessous avec votre propre mot de passe.',
            'ext' => 'Connectez-vous au serveur en SSH.
Exécutez la commande ci-dessous.',
            'cron' => 'Exécutez crontab -e en tant qu\'utilisateur du site et ajoutez la ligne.',
            'speed' => 'Placez les lignes PHP ci-dessous dans un fichier du dossier conf.d de votre PHP (par exemple 99-flute.ini) et redémarrez PHP-FPM.
Installez Redis (apt install redis-server) et ouvrez-le au site uniquement par un socket, pas en TCP sans mot de passe : l\'installateur y garde alors le cache du site.
Activez HTTPS et HTTP/2 dans nginx ou Apache. Après l\'installation, l\'administration affiche des lignes prêtes pour votre serveur.',
        ],
    ],
];
