<?php

return [
    'meta' => [
        'title' => 'Le site s\'ouvre depuis le mauvais dossier',
        'html_lang' => 'fr',
    ],
    'lang' => [
        'label' => 'Langue',
        'names' => [
            'en' => 'English',
            'ru' => 'Русский',
            'uk' => 'Українська',
            'de' => 'Deutsch',
            'es' => 'Español',
            'fr' => 'Français',
            'pl' => 'Polski',
            'pt' => 'Português',
            'cs' => 'Čeština',
            'ja' => '日本語',
            'zh' => '中文',
            'bg' => 'Български',
            'sv' => 'Svenska',
            'uz' => 'Oʻzbekcha',
            'br' => 'Português (BR)',
        ],
    ],
    'api' => [
        'exists' => ':label existe déjà et a été laissé tel quel.',
        'no_dir' => 'Dossier manquant : :dir',
        'not_writable' => 'Pas de permission d\'écriture : :dir',
        'write_failed' => 'Échec de l\'écriture de :label',
        'created' => ':label créé',
        'runtime_partial' => 'Certains dossiers ont échoué : :list',
        'runtime_detail' => 'créés : :created, corrigés : :fixed',
        'runtime_ok_skip' => 'Tous les dossiers d\'exécution existent déjà et sont accessibles en écriture',
        'runtime_created' => 'créés : :list',
        'runtime_perms' => 'permissions : :list',
        'no_fixes' => 'Aucune action sélectionnée.',
        'unknown_fix' => 'Correction inconnue : :id',
        'not_implemented' => 'Non implémenté',
        'skip_suffix' => ' (ignoré)',
        'ok_suffix' => ':id : ok',
        'skip_id' => ':id : ignoré',
        'err_id' => ':id : erreur',
    ],
    'ui' => [
        'h1' => 'Le site s\'ouvre depuis le mauvais dossier',
        'lead' => 'Le serveur web sert la racine du projet. Il devrait servir le dossier public.',
        'root_label' => 'Racine du site',
        'now' => 'Le serveur sert désormais',
        'copy' => 'Copier',
        'check_root_w' => 'la racine du projet est accessible en écriture',
        'check_public_w' => 'public/ est accessible en écriture',
        'check_htaccess' => '.htaccess redirige vers public/',
        'universal_btn' => 'Lancer le site depuis ici',
        'universal_d' => 'Le site démarre immédiatement, sans modifier les paramètres du serveur. Les dossiers fermés restent fermés. Définir public comme racine du site reste toutefois la meilleure option. Cette page reste accessible à ?flute_setup=1.',
        'universal_unsafe' => 'Ce serveur distribue les fichiers du dossier storage à quiconque en fait la demande. Si le site tourne depuis ici, les journaux et les sauvegardes peuvent être téléchargés. Définissez le dossier public comme racine du site.',
        'bridge_done' => 'Terminé. Ouverture du site…',
        'bridge_no_app' => 'L\'application n\'est pas installée : vendor ou public/index.php est manquant. Lancez d\'abord composer install.',
        'fix_btn' => 'Corriger automatiquement',
        'fix_d' => 'Flute crée les fichiers manquants dans le dossier du projet. Les fichiers existants ne sont pas écrasés.',
        'restart_d' => 'Arrêtez le serveur avec Ctrl+C et redémarrez-le avec le dossier public.',
        'check_again' => 'Vérifier à nouveau',
        'tools_title' => 'Créer les fichiers d\'assistance',
        'tools_sub' => 'Les fichiers sont placés dans le dossier du projet. Les fichiers existants ne sont pas écrasés, les paramètres du serveur ne sont pas modifiés.',
        'tools_none' => 'Rien à créer : les fichiers existent déjà ou le dossier n\'est pas accessible en écriture.',
        'apply_selected' => 'Créer la sélection',
        'already' => 'existe déjà',
        'no_perms' => 'pas d\'accès en écriture',
        'select_one' => 'Sélectionnez au moins un fichier.',
        'applying' => 'En cours…',
        'reloading' => 'Rechargement…',
        'request_fail' => 'La requête a échoué. Réessayez.',
        'done' => 'Terminé.',
        'error' => 'Une erreur est survenue.',
        'warn_htaccess' => 'Le .htaccess à la racine du projet pointe déjà vers public, mais le serveur l\'ignore. Activez mod_rewrite et AllowOverride All, ou définissez public comme racine du site.',
        'warn_ext' => 'Extensions PHP manquantes : :list. Activez-les dans le panneau d\'hébergement ou dans php.ini.',
        'guide_over' => 'Comment changer la racine du site',
        'guide_change' => 'Un autre serveur',
        'guide_pick' => 'Choisir un serveur',
        'guide_general' => 'Tous les serveurs',
        'g_open' => 'Ouvrez les paramètres du site dans le panneau',
        'g_field' => 'Placez ce chemin dans :field',
        'g_save' => 'Enregistrez et cliquez sur « Vérifier à nouveau »',
        'g_file' => 'Ouvrez les paramètres du serveur',
        'g_code' => 'Définissez le dossier public comme racine',
        'g_restart' => 'Redémarrez le serveur',
        'g_cli_stop' => 'Arrêtez le serveur avec Ctrl+C',
        'g_cli_run' => 'Démarrez-le avec le dossier public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess à la racine du projet',
            'desc' => 'Pour Apache et LiteSpeed : redirige les requêtes vers public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Pour IIS : redirige les requêtes vers public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Règles d\'adressage dans public',
        ],
        'runtime_dirs' => [
            'label' => 'Dossiers de travail',
            'desc' => 'storage et public/uploads, accessibles en écriture',
        ],
        'nginx_snippet' => [
            'label' => 'Exemple de configuration Nginx',
            'desc' => 'Le fichier flute.nginx.conf.example. Il n\'est pas appliqué automatiquement',
        ],
        'caddy_snippet' => [
            'label' => 'Exemple de Caddyfile',
            'desc' => 'Le fichier flute.Caddyfile.example. Il n\'est pas appliqué automatiquement',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Pour php -S quand le dossier public ne peut pas être défini',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Le plus courant ; prend en charge .htaccess',
            'restart' => 'Redémarrez Apache depuis le panneau :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf ou sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, Gestionnaire IIS',
            'file' => 'Gestionnaire IIS → Sites → Paramètres de base → Chemin physique',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'Console WebAdmin / OpenLiteSpeed',
            'file' => 'WebAdmin → Hôtes virtuels → Général → Racine du document',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP intégré',
            'desc' => 'php -S pour le développement local',
            'file' => 'Commande de démarrage (terminal à la racine du projet)',
            'restart' => 'Arrêtez le serveur (Ctrl+C) et redémarrez-le avec -t public',
        ],
        'unknown' => [
            'label' => 'Autre',
            'desc' => 'Inconnu ou absent de la liste',
            'file' => 'Configuration de votre serveur web (hôte virtuel)',
            'code' => 'Définissez la racine de l\'hôte virtuel sur :
:path',
            'restart' => 'Redémarrez le serveur web après avoir enregistré la configuration',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker : dans le compose, pointez le serveur web vers /public puis reconstruisez le conteneur.',
        'openserver' => 'Open Server : domaine → dossier racine → indiquez …/public (pas la racine du CMS).',
        'laragon' => 'Laragon : Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP : httpd-vhosts.conf → DocumentRoot vers …/public + AllowOverride All',
        'wamp' => 'Wamp : Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP : Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Comme avec Laravel : le serveur web ne doit servir que le dossier public, pas la racine du projet.',
            1 => 'Dans le panel, il suffit généralement de modifier la racine du site ; éditer nginx/apache à la main est rarement nécessaire.',
            2 => 'Après avoir changé la racine, enregistrez le site. Le panel régénère lui-même la configuration du serveur.',
        ],
        'php_value' => ':php+ (8.3 de préférence si disponible)',
        'generic_name' => 'Panel d\'hébergement',
        'generic_hint' => 'Dans le panel du site, remplacez Document Root / répertoire racine par :path',
        'generic_crumbs' => [
            0 => 'Sites',
            1 => 'votre domaine',
            2 => 'Paramètres',
        ],
        'generic_root' => 'Document Root (répertoire racine)',
        'generic_php' => 'Version de PHP',
        'generic_ext' => 'Extensions PHP',
        'generic_notes' => [
            0 => 'Cherchez un champ du type Document Root, Répertoire du site, Running directory, Public path.',
            1 => 'La valeur doit se terminer par /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL : sites → site → Paramètres → Répertoire du site → Sous-répertoire → public',
            'crumbs' => [
                0 => 'Sites',
                1 => 'votre domaine',
                2 => 'Paramètres',
                3 => 'Répertoire du site',
            ],
            'root_label' => 'Sous-répertoire',
            'php_label' => 'PHP → version du site',
            'ext_label' => 'PHP → extensions',
            'notes' => [
                0 => 'Site → Paramètres → onglet « Répertoire du site » : mettez « Sous-répertoire » sur public.',
                1 => 'Site → Paramètres → onglet « Backend (PHP, Reverse proxy, etc.) » : gestionnaire PHP-FPM et version ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk : Sites web & domaines → domaine → Paramètres d\'hébergement → Racine du document → :path',
            'crumbs' => [
                0 => 'Sites web & domaines',
                1 => 'domaine',
                2 => 'Hébergement & DNS',
                3 => 'Paramètres d\'hébergement',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Version de PHP',
            'ext_label' => 'Paramètres / extensions PHP',
            'notes' => [
                0 => 'Paramètres d\'hébergement → Racine du document : choisissez le dossier public (ou saisissez …/public).',
                1 => 'PHP : « Application FPM servie par nginx » (ou Apache+FPM) et version ≥ :php.',
                2 => 'Ne réglez pas open_basedir si strictement que storage/ et vendor/ seraient exclus.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel : Domaines → domaine → Document Root → :path',
            'crumbs' => [
                0 => 'Domaines',
                1 => 'votre domaine / sous-domaine',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Sélectionner la version de PHP (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Extensions dans Select PHP Version',
            'notes' => [
                0 => 'Domaines → crayon à côté de Document Root → indiquez …/public (pas la racine du CMS dans public_html).',
                1 => 'Si le domaine principal ne peut pas changer de racine, placez le CMS au-dessus de public_html et faites pointer public_html = public, ou utilisez un sous-domaine avec Document Root = …/public.',
                2 => 'Select PHP Version → Extensions : activez les modules requis ; évitez PHP 7 obsolète.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin : Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Gestion du compte',
                1 => 'Domain Setup',
                2 => 'domaine',
            ],
            'root_label' => 'Document Root / chemin public_html',
            'php_label' => 'Sélecteur de version PHP',
            'ext_label' => 'Extensions PHP (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Privilégiez la création d\'un domaine/sous-domaine dont le Document Root pointe déjà vers …/public.',
                1 => 'PHP-FPM + version ≥ :php dans PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager : WWW → Domaines WWW → Répertoire → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'Domaines WWW',
                2 => 'domaine',
                3 => 'Modifier',
            ],
            'root_label' => 'Répertoire racine / Répertoire',
            'php_label' => 'Version / mode PHP (PHP-FPM)',
            'ext_label' => 'Paramètres PHP → modules',
            'notes' => [
                0 => 'Comme dans les guides Laravel pour ISPmanager : répertoire du site = public, mode PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Lors de la création du domaine, définissez immédiatement …/public comme répertoire racine.',
                2 => 'Composer/CLI, si nécessaire, exécutez depuis la racine du projet (un niveau au-dessus de public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP : Web → Modifier → Racine de documents personnalisée → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domaine',
                2 => 'Modifier',
            ],
            'root_label' => 'Racine de documents personnalisée / Document Root',
            'php_label' => 'Modèle backend / Version PHP',
            'ext_label' => 'Modules PHP',
            'notes' => [
                0 => 'Modifier le domaine → activez Racine de documents personnalisée → Répertoire = public (ou chemin complet …/public).',
                1 => 'Backend : PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP : Web → Modifier le domaine → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domaine',
                2 => 'Modifier',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Version PHP / modèle',
            'ext_label' => 'Modules PHP',
            'notes' => [
                0 => 'Définissez Document Root sur …/public et enregistrez. Les paramètres du serveur se mettent à jour automatiquement.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel : Site web → Paramètres → Répertoire d\'exécution / répertoire du site → public',
            'crumbs' => [
                0 => 'Site web',
                1 => 'Paramètres',
                2 => 'Répertoire du site',
            ],
            'root_label' => 'Répertoire du site + Répertoire d\'exécution',
            'php_label' => 'Version PHP',
            'ext_label' => 'App Store / Extensions PHP',
            'notes' => [
                0 => 'Répertoire du site = racine du CMS ; Répertoire d\'exécution = /public (schéma Laravel typique dans aaPanel).',
                1 => 'Ou définissez directement le répertoire du site sur …/public.',
                2 => 'Software Store → PHP → Installez les extensions : intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel : Sites web → Gérer → Modifier la racine → :path',
            'crumbs' => [
                0 => 'Sites web',
                1 => 'Liste des sites web',
                2 => 'Gérer',
                3 => 'Réécriture / Chemin',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Version PHP (Select PHP)',
            'ext_label' => 'Extensions PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Gérer → Modifiez Document Root sur …/public.',
                1 => 'Select PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel : Sites → Répertoire racine → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'site',
                2 => 'Paramètres',
            ],
            'root_label' => 'Répertoire racine',
            'php_label' => 'Version PHP',
            'ext_label' => 'Extensions PHP',
            'notes' => [
                0 => 'Répertoire racine = …/public (CloudPanel génère le vhost).',
                1 => 'Version PHP ≥ :php avec les extensions requises dans les paramètres du site.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig : Sites → Site web → Racine de documents → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Site web',
                2 => 'Options / Base',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Version PHP / PHP-FPM',
            'ext_label' => 'Paramètres PHP',
            'notes' => [
                0 => 'Racine du document → …/public, PHP-FPM activé. Aucun fichier de config à modifier.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP : Domaines → Racine du document → :path',
            'crumbs' => [
                0 => 'Domaines',
                1 => 'Lister les domaines',
                2 => 'Modifier',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Sélecteur PHP',
            'ext_label' => 'Modules PHP',
            'notes' => [
                0 => 'Racine du document → …/public, Sélecteur PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin : Configurer le site → Racine du document → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Services',
                2 => 'Configurer le site',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Version PHP / Mode d\'exécution',
            'ext_label' => 'Configuration PHP',
            'notes' => [
                0 => 'Configurer le site → Racine du document = …/public ; mode PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud : Application web → Chemin public → public',
            'crumbs' => [
                0 => 'Applications web',
                1 => 'app',
                2 => 'Paramètres',
            ],
            'root_label' => 'Chemin public',
            'php_label' => 'Version PHP',
            'ext_label' => 'Extensions PHP',
            'notes' => [
                0 => 'Comme Laravel sur RunCloud : racine de l\'app = racine du CMS, Chemin public = public.',
                1 => 'Ne laissez pas la racine du document sur la racine du dépôt sans chemin public.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot : Apps → dossier public → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Paramètres',
            ],
            'root_label' => 'Racine de l\'app / dossier public',
            'php_label' => 'Version PHP',
            'ext_label' => 'Extensions PHP',
            'notes' => [
                0 => 'Dossier public = public (standard pour les apps de type Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor : Domaines → Racine du document → :path',
            'crumbs' => [
                0 => 'Domaines',
                1 => 'domaine',
                2 => 'Paramètres',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Configuration PHP',
            'ext_label' => 'Extensions PHP',
            'notes' => [
                0 => 'Racine du document = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP : WWW → Racine du document → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domaine',
                2 => 'Paramètres',
            ],
            'root_label' => 'Racine du document',
            'php_label' => 'Version PHP',
            'ext_label' => 'Modules PHP',
            'notes' => [
                0 => 'Racine du document = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Aide',
        'nav_check' => 'Vérification du serveur',
        'nav_diag' => 'Diagnostics',
        'nav_docs' => 'Documentation',
        'nav_community' => 'Communauté',
        'nav_support' => 'Contacter le support',
        'help_title' => 'Besoin d\'aide ?',
        'help_text' => 'Si ce guide ne vous a pas aidé, contactez le support.',
        'help_btn' => 'Contacter le support',
        'crumb_docs' => 'Documentation',
        'crumb_root' => 'Racine du site',
        'tag_shared' => 'Hébergement mutualisé',
        'tag_vhost' => 'Hôte virtuel',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Développement local',
        'tag_container' => 'Conteneur',
        'qa_title' => 'Actions rapides',
        'qa_fix' => 'Correction automatique',
        'qa_fix_d' => 'Flute va tenter de créer des fichiers d\'assistance dans le projet',
        'qa_guide' => 'Guide pas à pas',
        'qa_guide_d' => 'Étapes détaillées avec captures d\'écran',
        'qa_copy' => 'Copier le message',
        'qa_copy_d' => 'Pour le support d\'hébergement / l\'équipe technique',
        'pick_title' => 'Choisissez votre type de serveur',
        'pick_sub' => 'Le guide s\'adaptera au panneau ou à la stack que vous utilisez.',
        'pick_hint' => 'Vous ne savez pas quoi choisir ?',
        'pick_auto' => 'Détecter automatiquement',
        'checklist_title' => 'Liste de vérification de la racine du site',
        'checklist_sub' => 'Suivez les étapes dans l\'ordre. Environ 2 à 3 minutes.',
        'checklist_note' => 'Après l\'enregistrement des modifications, le serveur peut mettre quelques secondes à les appliquer.',
        'status_done' => 'Terminé',
        'status_fail' => 'Nécessite votre attention',
        'status_progress' => 'En cours',
        'status_wait' => 'En attente',
        'back_hub' => 'Tous les serveurs',
        'step_n' => 'Étape :n sur :total',
        'finish' => 'Terminer et vérifier le site',
        'tip_path' => 'Le chemin doit se terminer par public :',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Connectez-vous à :panel',
        'shot_root_title' => 'Définir la racine du site sur public',
        'shot_save_title' => 'Enregistrer les modifications',
        'shot_save_d' => 'Cliquez sur Enregistrer et patientez quelques secondes.',
        'shot_check_title' => 'Ouvrez votre site web',
        'shot_check_d' => 'Cette page de configuration devrait disparaître si la racine du site est correcte.',
        'check' => [
            1 => [
                't' => 'Détecter le serveur',
                'd' => 'Type de serveur détecté',
            ],
            2 => [
                't' => 'Obtenir le chemin',
                'd' => 'le chemin public est prêt à être copié',
            ],
            3 => [
                't' => 'Ouvrir le panneau d\'hébergement',
                'd' => 'Connectez-vous et ouvrez les paramètres du site',
            ],
            4 => [
                't' => 'Modifier la racine du site',
                'd' => 'Pointez-la vers le dossier public',
            ],
            5 => [
                't' => 'Enregistrer les modifications',
                'd' => 'Cliquez sur Enregistrer dans le panneau',
            ],
            6 => [
                't' => 'Vérifier le site',
                'd' => 'Rechargez et confirmez que le site fonctionne',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Connectez-vous au panneau',
                    'd' => 'Ouvrez le panneau de contrôle de votre hébergement dans le navigateur.',
                ],
                2 => [
                    't' => 'Ouvrez Domaines / Sites',
                    'd' => 'Trouvez la section qui liste vos sites web ou domaines.',
                ],
                3 => [
                    't' => 'Ouvrez le domaine',
                    'd' => 'Sélectionnez le domaine et cliquez sur Gérer / Modifier / Paramètres.',
                ],
                4 => [
                    't' => 'Modifier la racine du site',
                    'd' => 'Définissez le dossier racine sur :path',
                ],
                5 => [
                    't' => 'Enregistrer les modifications',
                    'd' => 'Cliquez sur Enregistrer et patientez quelques secondes.',
                ],
                6 => [
                    't' => 'Vérifiez le site',
                    'd' => 'Revenez ici et cliquez sur « Vérifier à nouveau ». Cette page devrait disparaître.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Connectez-vous à cPanel',
                    'd' => 'Ouvrez le tableau de bord cPanel depuis votre hébergeur.',
                ],
                2 => [
                    't' => 'Allez dans Domaines',
                    'd' => 'Trouvez Domaines (ou Domaines additionnels / Sous-domaines).',
                ],
                3 => [
                    't' => 'Ouvrez le domaine',
                    'd' => 'Dans la liste, cliquez sur Gérer à côté de votre domaine.',
                ],
                4 => [
                    't' => 'Modifiez la racine du document',
                    'd' => 'Définissez la racine du document sur :path (doit se terminer par public).',
                ],
                5 => [
                    't' => 'Enregistrer',
                    'd' => 'Enregistrez les paramètres du domaine.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site. Cette page d\'erreur devrait avoir disparu.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Connectez-vous à ISPmanager',
                    'd' => 'Ouvrez ISPmanager dans le navigateur.',
                ],
                2 => [
                    't' => 'WWW → Domaines WWW',
                    'd' => 'Ouvrez la liste des sites web.',
                ],
                3 => [
                    't' => 'Modifiez le domaine',
                    'd' => 'Sélectionnez le domaine et ouvrez les paramètres.',
                ],
                4 => [
                    't' => 'Répertoire racine',
                    'd' => 'Définissez le répertoire du site sur :path',
                ],
                5 => [
                    't' => 'Enregistrer',
                    'd' => 'Enregistrez et appliquez les modifications.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site et confirmez qu\'il fonctionne.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Connectez-vous à Plesk',
                    'd' => 'Ouvrez le panneau Plesk.',
                ],
                2 => [
                    't' => 'Sites web et domaines',
                    'd' => 'Ouvrez la liste des domaines.',
                ],
                3 => [
                    't' => 'Paramètres d\'hébergement',
                    'd' => 'Ouvrez les paramètres d\'hébergement du domaine.',
                ],
                4 => [
                    't' => 'Racine du document',
                    'd' => 'Définissez la racine du document sur :path',
                ],
                5 => [
                    't' => 'Appliquer / OK',
                    'd' => 'Enregistrez les paramètres d\'hébergement.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Connectez-vous à FASTPANEL',
                    'd' => 'Ouvrez FASTPANEL dans le navigateur.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Ouvrez la liste des sites.',
                ],
                3 => [
                    't' => 'Paramètres du site',
                    'd' => 'Ouvrez Paramètres → Général pour le site.',
                ],
                4 => [
                    't' => 'Racine du document',
                    'd' => 'Définissez « Document root / Корневая директория » sur :path',
                ],
                5 => [
                    't' => 'Enregistrer',
                    'd' => 'Enregistrez les paramètres du site.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Connectez-vous à DirectAdmin',
                    'd' => 'Ouvrez DirectAdmin.',
                ],
                2 => [
                    't' => 'Configuration du domaine',
                    'd' => 'Ouvrez Gestion du compte → Configuration du domaine.',
                ],
                3 => [
                    't' => 'Sélectionnez le domaine',
                    'd' => 'Ouvrez le domaine à corriger.',
                ],
                4 => [
                    't' => 'Racine du document',
                    'd' => 'Pointez la racine du document vers :path',
                ],
                5 => [
                    't' => 'Enregistrer',
                    'd' => 'Enregistrer les paramètres du domaine.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Recharger le site.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Ouvrir la config Apache',
                    'd' => 'Modifiez le virtual host (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Trouver DocumentRoot',
                    'd' => 'Localisez DocumentRoot et Directory pour ce site.',
                ],
                3 => [
                    't' => 'Définir le chemin vers public',
                    'd' => 'DocumentRoot doit être :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Définissez AllowOverride All pour ce Directory si vous utilisez .htaccess.',
                ],
                5 => [
                    't' => 'Redémarrer Apache',
                    'd' => 'Redémarrez ou rechargez Apache.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site dans le navigateur.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Ouvrir la config nginx',
                    'd' => 'Modifiez le bloc server de ce site.',
                ],
                2 => [
                    't' => 'Trouver root',
                    'd' => 'Localisez la directive root.',
                ],
                3 => [
                    't' => 'Définir root vers public',
                    'd' => 'root doit être :path',
                ],
                4 => [
                    't' => 'Emplacement PHP',
                    'd' => 'Gardez fastcgi SCRIPT_FILENAME pointant vers le public index.php.',
                ],
                5 => [
                    't' => 'Recharger nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Ouvrir le Gestionnaire IIS',
                    'd' => 'Lancez le Gestionnaire des services Internet (IIS).',
                ],
                2 => [
                    't' => 'Sélectionner le site',
                    'd' => 'Choisissez votre site web sous Sites.',
                ],
                3 => [
                    't' => 'Paramètres de base',
                    'd' => 'Ouvrez Paramètres de base → Chemin physique.',
                ],
                4 => [
                    't' => 'Définir le chemin physique',
                    'd' => 'Pointez-le vers :path',
                ],
                5 => [
                    't' => 'Appliquer',
                    'd' => 'Enregistrez et exécutez iisreset si nécessaire.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Ouvrir Laragon',
                    'd' => 'Ouvrez l\'application de la barre d\'état Laragon.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Ouvrez Apache/Nginx → sites ou le menu du projet.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Définissez Document Root vers le dossier public.',
                ],
                4 => [
                    't' => 'Chemin',
                    'd' => 'Utilisez :path',
                ],
                5 => [
                    't' => 'Recharger les services',
                    'd' => 'Rechargez Apache/Nginx depuis Laragon.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Ouvrez à nouveau l\'URL du site.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Ouvrir OpenServer',
                    'd' => 'Ouvrez le panneau de contrôle Open Server.',
                ],
                2 => [
                    't' => 'Domaines',
                    'd' => 'Ouvrez les paramètres de domaine de ce projet.',
                ],
                3 => [
                    't' => 'Dossier racine',
                    'd' => 'Définissez le dossier racine du site.',
                ],
                4 => [
                    't' => 'Utilisez public',
                    'd' => 'La racine doit être :path',
                ],
                5 => [
                    't' => 'Enregistrer et redémarrer',
                    'd' => 'Enregistrez et redémarrez les modules du serveur.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Ouvrir la config XAMPP',
                    'd' => 'Modifiez httpd-vhosts.conf (ou utilisez une interface de vhost).',
                ],
                2 => [
                    't' => 'Trouver le vhost',
                    'd' => 'Trouvez le VirtualHost de ce site.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Définissez DocumentRoot sur :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All dans Directory.',
                ],
                5 => [
                    't' => 'Redémarrer Apache',
                    'd' => 'Redémarrez Apache depuis le panneau de contrôle XAMPP.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Rechargez le site.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Ouvrir la config compose / image',
                    'd' => 'Trouvez où la racine du serveur web est définie.',
                ],
                2 => [
                    't' => 'Pointer vers public',
                    'd' => 'Montez ou définissez la racine sur le répertoire public.',
                ],
                3 => [
                    't' => 'Chemin',
                    'd' => 'Dans le conteneur, c\'est généralement /var/www/html/public ou :path',
                ],
                4 => [
                    't' => 'Reconstruire / recréer',
                    'd' => 'Recréez le conteneur pour que la modification s\'applique.',
                ],
                5 => [
                    't' => 'Vérifier les logs',
                    'd' => 'Assurez-vous que nginx/apache démarre sans erreur.',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Ouvrez l\'URL du site.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Ouvrir un terminal',
                    'd' => 'Placez-vous dans le dossier du projet (là où se trouve ce index.php).',
                ],
                2 => [
                    't' => 'Lancer avec -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Ne servez pas la racine du projet',
                    'd' => 'Sans -t public, vous verrez cette page d\'erreur.',
                ],
                4 => [
                    't' => 'Routeur facultatif',
                    'd' => 'Si nécessaire : php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Ouvrir l\'URL',
                    'd' => 'Rendez-vous sur http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Vérifier',
                    'd' => 'Cette page d\'installation ne devrait pas s\'afficher.',
                ],
            ],
        ],
    ],
];
