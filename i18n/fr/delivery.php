<?php

return [
    'section' => 'Livraison des pages',
    'snippet' => 'Extrait de configuration : :target',
    'recheck' => 'Vérifier à nouveau',
    'rechecked' => 'Vérification de la livraison terminée',
    'ioncube_paths' => [
        'title' => 'Définir les chemins du Loader ionCube',
        'text' => 'Limiter la vérification du Loader aux répertoires contenant des modules chiffrés. Ajoutez cette ligne aux paramètres PHP du site.',
    ],
    'builtin_server' => [
        'title' => 'Le site tourne sur le serveur intégré de PHP',
        'text' => 'Il sert au développement : une requête à la fois, pas de HTTP/2, pas de compression. Pour un site en production, utilisez nginx ou Apache avec PHP-FPM, ou FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression est activé',
        'text' => 'PHP compresse lui-même la sortie, donc Flute et le serveur ne touchent pas aux pages pour ne pas les compresser deux fois. Désactivez-le et Flute ou le serveur prend le relais.',
    ],
    'unchecked' => [
        'title' => 'La livraison n\'a pas encore été vérifiée',
        'text' => 'La vérification se lance d\'elle-même toutes les six heures, après qu\'un visiteur a reçu la page. Lancez-la maintenant avec « Vérifier à nouveau ».',
    ],
    'probe_failed' => [
        'title' => 'Impossible de vérifier la livraison',
        'text' => 'Le site ne s\'est pas répondu à lui-même à l\'adresse des réglages (:reason). Vérifiez que l\'adresse du site est correcte et que le serveur peut l\'ouvrir.',
    ],
    'probe_status' => [
        'title' => 'La page d\'accueil a répondu :status',
        'text' => 'La vérification lit la page d\'accueil. Tant qu\'elle ne répond pas 200 (maintenance, redirection), la compression et le cache ne peuvent pas être vérifiés.',
    ],
    'double_compression' => [
        'title' => 'Les pages sont compressées deux fois',
        'text' => 'Le navigateur reçoit une page illisible. La compression est active à la fois dans PHP et dans le serveur par-dessus : gardez-en une, désactivez la compression de sortie de PHP ou le filtre en trop dans la configuration du serveur.',
    ],
    'html_by_server' => [
        'title' => 'Le serveur compresse les pages (:encoding)',
        'text' => 'Flute l\'a remarqué et ne les compresse pas lui-même.',
    ],
    'html_uncompressed' => [
        'title' => 'Les pages partent sans compression',
        'text' => 'Chaque page pèse 4 à 6 fois plus que nécessaire. Activez la compression dans le serveur — Flute le verra à la prochaine vérification et cessera de compresser lui-même.',
    ],
    'html_brotli' => [
        'title' => 'PHP compresse les pages (:encoding)',
        'text' => 'Cela fonctionne, mais brotli et zstd sont 15 à 25 % plus petits, et ce PHP n\'a pas d\'extension pour eux. Activez-les dans le serveur — Flute le verra à la prochaine vérification et cessera de compresser lui-même.',
    ],
    'html_by_php' => [
        'title' => 'PHP compresse les pages (:encoding)',
        'text' => 'Le serveur ne compresse pas les pages, donc Flute s\'en charge.',
    ],
    'asset_cache' => [
        'title' => 'Les styles et scripts ne sont pas mis en cache longtemps',
        'text' => 'Un fichier avec une version dans son adresse (?v=) devrait porter « public, max-age=31536000, immutable », mais reçoit « :value ». Le navigateur le retélécharge à chaque visite. En général, le serveur ne lit pas public/.htaccess ou écrase l\'en-tête.',
    ],
    'asset_uncompressed' => [
        'title' => 'Les styles et scripts partent sans compression',
        'text' => 'Les fichiers arrivent 3 à 5 fois plus lourds. Activez la compression des fichiers statiques dans le serveur ; Flute garde déjà des copies .br prêtes à côté.',
    ],
    'asset_ok' => [
        'title' => 'Les styles et scripts sont compressés (:encoding) et mis en cache pour un an',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Les styles et scripts sont compressés à la volée (:encoding)',
        'text' => 'Le serveur les compresse à chaque requête alors que des copies .br prêtes se trouvent à côté, environ 30 % plus légères. Laissez le serveur de fichiers les envoyer.',
    ],
    'html_cache_header' => [
        'title' => 'L\'en-tête de cache des pages est remplacé',
        'text' => 'Flute envoie « no-cache » avec un ETag, mais le navigateur reçoit « :value ». :edge ou le serveur le modifie — supprimez-y sa propre règle Cache-Control pour les pages.',
    ],
    'html_etag' => [
        'title' => 'L\'ETag de la page se perd en route',
        'text' => 'Sans lui, le navigateur ne peut pas demander « a-t-elle changé » et télécharge toute la page à chaque fois. :edge ou le serveur le supprime.',
    ],
    'html_304' => [
        'title' => 'Une requête répétée de la page ne reçoit pas de 304',
        'text' => 'L\'ETag arrive, mais la réponse « non modifiée » n\'atteint pas le navigateur : :edge ou le serveur l\'intercepte.',
    ],
    'html_revalidate' => [
        'title' => 'Les pages sont revalidées par ETag',
        'text' => 'Une page inchangée revient en 304 sans corps.',
    ],
    'http2' => [
        'title' => 'Le site fonctionne en HTTP/1.1',
        'text' => 'En HTTP/2, les styles, scripts et polices se chargent en parallèle sur une seule connexion, et 103 Early Hints fonctionne. Activez HTTP/2 avec HTTPS.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints est activé',
        'text' => 'Pendant que la page se construit, le navigateur télécharge déjà les polices et les styles principaux.',
    ],
    'hints_cloudflare' => [
        'title' => 'Activez Early Hints dans Cloudflare',
        'text' => 'Flute liste les polices et les styles dans l\'en-tête Link, et Cloudflare le transforme en 103 pour les visiteurs suivants : Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Les polices et styles sont déclarés dans l\'en-tête Link',
        'text' => 'Un proxy ou un CDN devant le site peut les envoyer tôt au navigateur sous forme de 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints attend HTTPS',
        'text' => 'FrankenPHP sait envoyer des 103, mais les navigateurs ne les acceptent qu\'en HTTP/2 et HTTP/3 — ouvrez le site en https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints n\'est pas disponible sur ce serveur',
        'text' => 'PHP-FPM ne peut pas envoyer de 103 avant la réponse. FrankenPHP (y compris derrière nginx avec early_hints) ou un CDN comme Cloudflare le peuvent.',
    ],
    'environment' => [
        'title' => 'Le site est servi par :server, :protocol',
        'text' => 'Flute décide lui-même qui compresse les pages et comment les polices et les styles partent tôt ; ci-dessous, ce que le serveur pourrait encore mieux faire.',
    ],
    'environment_edge' => [
        'title' => 'Le site est servi par :server, :protocol, derrière :edge',
        'text' => 'Flute décide lui-même qui compresse les pages et comment les polices et les styles partent tôt ; ci-dessous, ce que le serveur pourrait encore mieux faire.',
    ],
    'images_no_gd' => [
        'title' => 'Les variantes d\'images ne sont pas créées',
        'text' => 'Ce PHP n\'a pas GD avec WebP ou AVIF, donc les miniatures partent en originaux pleine taille. Installez l\'extension GD (paquet php-gd) et Flute créera lui-même des copies légères.',
    ],
    'images_no_avif' => [
        'title' => 'Les images sont redimensionnées en WebP uniquement',
        'text' => 'GD dans ce PHP est compilé sans AVIF, encore 20 à 30 % plus léger que WebP. Il faut PHP 8.1+ avec GD compilé avec libavif.',
    ],
    'images_ok' => [
        'title' => 'Variantes d\'images : :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'Le dossier des variantes d\'images n\'est pas accessible en écriture',
        'text' => 'PHP ne peut pas placer les copies redimensionnées dans :path, donc les visiteurs reçoivent les originaux. Donnez le droit d\'écriture à l\'utilisateur sous lequel tourne PHP.',
    ],
    'avif_type' => [
        'title' => 'Le serveur envoie l\'AVIF en « :type »',
        'text' => 'Le navigateur n\'affichera pas une telle image. Ajoutez le type image/avif à la configuration du serveur.',
    ],
    'variants_cache' => [
        'title' => 'Les variantes d\'images ne sont pas mises en cache longtemps',
        'text' => 'Une copie ne change jamais (son nom contient la date de l\'original), pourtant elle arrive avec « :value » et le navigateur la redemande. Laissez le serveur lire public/.htaccess ou définissez l\'en-tête vous-même.',
    ],
    'private_public' => [
        'title' => 'Les fichiers privés sont ouverts à tous : :folders',
        'text' => 'Les fichiers privés et les sauvegardes partagent le bucket, et tout le bucket est lisible publiquement : quiconque connaît un chemin peut les télécharger. N\'ouvrez que assets/ avec la politique de bucket ci-dessous, ou donnez aux fichiers privés et aux sauvegardes leur propre bucket.',
    ],
    'probe_running' => [
        'title' => 'La livraison est en cours de vérification',
        'text' => 'La vérification tourne en ce moment et prend quelques secondes — rechargez la page.',
    ],
    'state_unwritable' => [
        'title' => 'Le dossier :path n\'est pas accessible en écriture',
        'text' => 'Flute y garde ce que la vérification de livraison a trouvé. Tant que PHP ne peut pas y écrire, la compression et le cache ne sont pas vérifiés.',
    ],
    'assets_unwritable' => [
        'title' => 'Les styles et scripts compilés ne peuvent pas être enregistrés',
        'text' => 'Flute les écrit, avec des copies brotli prêtes, dans :path. Faites de l\'utilisateur sous lequel tourne PHP le propriétaire de ce dossier.',
    ],
    'memory_limit' => [
        'title' => 'La limite de mémoire de PHP est basse',
        'text' => 'Les imports, rapports et mises à jour peuvent s\'arrêter à mi-chemin. Actuellement :value, mettez 128M ou plus.',
    ],
    'max_execution_time' => [
        'title' => 'La limite de temps d\'exécution est courte',
        'text' => 'Les opérations longues (import, sauvegarde, mise à jour) sont interrompues. Actuellement :value s, mettez 30 ou plus.',
    ],
    'upload_max_filesize' => [
        'title' => 'La limite de taille d\'envoi est faible',
        'text' => 'Les avatars, bannières et archives de modules de plus de :value ne peuvent pas être envoyés.',
    ],
    'post_max_size' => [
        'title' => 'La limite de taille POST est faible',
        'text' => 'Les grands formulaires et envois sont tronqués. Actuellement :value.',
    ],
    'performance_mode' => [
        'title' => 'Le mode performance est désactivé',
        'text' => 'Activez-le dans les réglages du site : le conteneur DI est compilé, la configuration et les routes sont mises en cache — un gain mesurable à chaque requête.',
    ],
    'opcache' => [
        'title' => 'OPcache est désactivé',
        'text' => 'Sans OPcache, PHP recompile chaque fichier à chaque requête. C\'est l\'accélération la moins chère qui soit — activez l\'extension.',
    ],
    'jit' => [
        'title' => 'JIT est désactivé',
        'text' => 'Facultatif : une petite accélération pour les calculs lourds.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT n\'est pas disponible',
        'text' => 'JIT ne fonctionne qu\'avec OPcache, et l\'extension n\'est pas installée.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache revérifie les fichiers à chaque requête',
        'text' => 'PHP vérifie chaque fichier à chaque requête pour voir s\'il a changé. Désactivez-le — Flute vide lui-même le cache après les enregistrements et les mises à jour.',
    ],
    'opcache_memory' => [
        'title' => 'La mémoire d\'OPcache est faible',
        'text' => 'Sous charge, le cache du code redémarre et le site ralentit. Actuellement :value Mo, mettez 128 ou plus.',
    ],
    'opcache_files' => [
        'title' => 'OPcache a peu d\'emplacements de fichiers',
        'text' => 'Une partie du code n\'est pas mise en cache. Actuellement :value, mettez 10000 ou plus.',
    ],
    'opcache_interned' => [
        'title' => 'Le tampon de chaînes d\'OPcache est petit',
        'text' => 'Facultatif : moins de mémoire pour les chaînes répétées. Actuellement :value Mo.',
    ],
    'cache_array' => [
        'title' => 'Le cache ne survit pas à une requête',
        'text' => 'Le pilote de cache est « array ». Les réglages, widgets et données compilées sont reconstruits à chaque requête. Utilisez Redis ou des fichiers.',
    ],
    'cache_file' => [
        'title' => 'Le cache est stocké dans des fichiers',
        'text' => 'Cela fonctionne, mais Redis est bien plus rapide sous charge. Installez Redis sur le serveur (ou demandez à l\'hébergeur), puis définissez CACHE_DRIVER=redis et REDIS_HOST, ou le pilote dans config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Le cache est dans APCu',
        'text' => 'APCu est une mémoire interne au PHP du serveur web : le planificateur et les commandes console ont leur propre copie ou aucune, donc le site ne voit pas ce qu\'ils mettent en cache et «php flute cache:clear» ne le vide pas. Utilisez Redis ou les fichiers.',
    ],
    'cache_fallback' => [
        'title' => 'Le backend de cache est injoignable',
        'text' => 'Le pilote configuré est « :driver », mais la connexion a échoué — Flute est passé au cache fichier. Vérifiez que :driver tourne et est joignable.',
    ],
    'sapi' => [
        'title' => 'PHP tourne comme module Apache',
        'text' => 'mod_php (généralement avec prefork) consomme beaucoup de mémoire et bloque les workers. Passez à PHP-FPM avec le MPM event pour moins de RAM et plus de requêtes simultanées.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir est activé',
        'text' => 'Avec lui, PHP ne retient pas les chemins des fichiers et les pages mettent environ deux fois plus de temps à s\'ouvrir. Si le serveur n\'héberge que vos sites, désactivez-le dans le panneau de l\'hébergeur ou demandez au support.',
    ],
    'realpath_cache' => [
        'title' => 'Le cache des chemins du système de fichiers est petit',
        'text' => 'Facultatif : moins d\'accès disque. Actuellement :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'La durée de vie du cache des chemins est courte',
        'text' => 'Facultatif : moins d\'accès disque en production. Actuellement :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP affiche sa version',
        'text' => 'Chaque réponse indique votre version de PHP aux scanners.',
    ],
    'display_errors' => [
        'title' => 'Les erreurs sont affichées aux visiteurs',
        'text' => 'display_errors est activé en production : le texte d\'erreur peut révéler des chemins, des requêtes et des clés. Désactivez-le — les erreurs restent dans les logs.',
    ],
    'svg_renderer' => [
        'title' => 'Le logo SVG n’a pas donné d’icônes',
        'text' => 'Sur ce serveur, ImageMagick dessine le SVG sans librsvg : les dégradés sortent noirs et les contours disparaissent, donc Flute n’a pas produit d’icônes PNG à partir du logo. Installez le délégué librsvg ou téléversez l’icône en PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Les fichiers n’arrivent pas sur S3',
        'text' => 'Le disque de stockage est réglé sur s3, mais le SDK AWS pour Flysystem n’est pas installé : Flute garde les fichiers sur le disque local. Installez le paquet depuis le dossier du site.',
    ],
    'redis_shared' => [
        'title' => 'Ici, Redis est ouvert à tous les comptes du serveur',
        'text' => 'Il répond sur :where sans mot de passe, donc d\'autres sites de ce serveur pourraient lire le cache et les sessions. Flute reste sur les fichiers tant que Redis n\'a pas de mot de passe ou un socket que seul le site peut ouvrir.',
    ],
];
