<?php

return [
    'title' => [
        'list' => 'Cadres d\'avatar',
        'description' => 'Des superpositions décoratives que les utilisateurs peuvent équiper autour de leur avatar.',
        'create' => 'Ajouter un cadre',
        'edit' => 'Modifier le cadre',
    ],
    'kinds' => [
        'packs_tab' => 'Packs',
        'frame' => [
            'tab' => 'Cadres d\'avatar',
            'title' => 'Cadres d\'avatar',
            'description' => 'Des superpositions décoratives que les utilisateurs peuvent équiper autour de leur avatar.',
            'create' => 'Ajouter un cadre',
            'edit' => 'Modifier le cadre',
            'image_help' => 'Un PNG à centre transparent qui décore le bord de l\'avatar.',
        ],
        'profile_frame' => [
            'tab' => 'Cadres de profil',
            'title' => 'Cadres de profil',
            'description' => 'Une décoration autour de toute la carte de profil ; elle déborde des bords de la carte.',
            'create' => 'Ajouter un cadre de profil',
            'edit' => 'Modifier le cadre de profil',
            'image_help' => 'Un PNG/WebP/SVG carré à centre transparent, découpé en 3×3 : les coins ne sont jamais mis à l\'échelle et les milieux des bords se répètent, il s\'adapte donc à une carte de n\'importe quelle hauteur. Gardez l\'illustration dans le tiers extérieur de chaque côté.',
        ],
        'effect' => [
            'tab' => 'Effets',
            'title' => 'Effets de profil',
            'description' => 'Une animation qui se joue par-dessus la carte de profil.',
            'create' => 'Ajouter un effet',
            'edit' => 'Modifier l\'effet',
            'image_help' => 'Un APNG/GIF/WebP animé de la taille d\'une carte de profil.',
        ],
        'nick_style' => [
            'tab' => 'Styles de pseudo',
            'title' => 'Styles de pseudo',
            'description' => 'L\'apparence d\'un nom affiché : dégradé, halo, animation, police.',
            'create' => 'Ajouter un style',
            'edit' => 'Modifier le style',
        ],
    ],
    'empty' => 'Rien pour l\'instant.',
    'empty_hint' => 'Ajoutez votre propre élément ou installez un pack prêt à l\'emploi.',
    'empty_packs' => 'Installer un pack',
    'empty_hint_nick' => 'Ajoutez le premier style de pseudo.',
    'unpaid' => [
        'title' => 'Impossible d\'acheter les éléments payants',
        'text' => 'Les éléments s\'achètent avec le solde, et il n\'y a encore aucun moyen de le recharger : aucun moyen de paiement n\'est connecté.',
        'action' => 'Connecter les paiements',
    ],
    'hub' => [
        'title' => 'Cosmétiques',
    ],
    'buttons' => [
        'add' => 'Ajouter',
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'toggle' => 'Activer / désactiver',
    ],
    'confirms' => [
        'delete' => 'Le supprimer ? Les utilisateurs qui l\'ont équipé le perdront.',
    ],
    'stats' => [
        'total' => 'Total',
        'active' => 'Actif',
        'inactive' => 'Inactif',
        'sales' => 'Ventes',
        'revenue' => 'Revenus',
    ],
    'status' => [
        'active' => 'Actif',
        'inactive' => 'Inactif',
        'no_file' => 'Fichier non téléversé',
    ],
    'price' => [
        'free' => 'Gratuit',
    ],
    'fields' => [
        'name' => [
            'label' => 'Nom',
            'placeholder' => 'Par exemple, cadre doré',
        ],
        'image' => [
            'label' => 'Image',
            'help' => 'Un PNG à centre transparent qui décore le bord de l\'avatar.',
        ],
        'preview' => [
            'label' => 'Aperçu',
            'hint' => 'L\'apparence du nom sur le thème sombre et le thème clair du site. Le bleu représente la couleur d\'un rôle : elle est conservée quand le style ne définit pas sa propre couleur.',
        ],
        'slug' => [
            'label' => 'Code',
            'help' => 'Rempli automatiquement à partir du nom. Lettres latines, chiffres et tirets ; sur le site, il devient la classe .nick-style--code.',
        ],
        'css' => [
            'label' => 'CSS personnalisé',
            'help' => 'Pour ceux qui connaissent le CSS. Soit de simples déclarations (color: …; text-shadow: …), soit des règles avec « & » pour le nom lui-même : & { … }, &::before { … }, @keyframes, @media. Tout le reste est ignoré. La couleur du nom de l\'utilisateur est currentColor ; modifiez le remplissage avec -webkit-text-fill-color.',
        ],
        'font' => [
            'label' => 'Police',
            'inherit' => 'Par défaut du site',
        ],
        'sort' => [
            'label' => 'Ordre',
            'help' => 'Les numéros les plus bas apparaissent en premier dans la liste.',
        ],
        'price' => [
            'label' => 'Prix',
            'help' => '0 = gratuit pour tous. Sinon, il s\'achète avec le solde ou est accordé par un administrateur.',
        ],
        'owners' => [
            'label' => 'Propriétaires',
        ],
        'revenue' => [
            'label' => 'Revenus',
        ],
        'active' => [
            'label' => 'Actif',
            'help' => 'Les éléments inactifs restent dans le catalogue mais ne peuvent pas être équipés.',
        ],
        'status' => [
            'label' => 'Statut',
        ],
        'look' => [
            'label' => 'Apparence',
            'color' => 'Une couleur',
            'gradient' => 'Dégradé',
            'animation' => 'Animation',
            'custom' => 'CSS personnalisé',
        ],
        'solid_color' => [
            'label' => 'Couleur du nom',
        ],
        'grad_from' => [
            'label' => 'Couleur de départ',
        ],
        'grad_to' => [
            'label' => 'Couleur de fin',
        ],
        'grad_dir' => [
            'label' => 'Direction',
            'right' => '→ Droite',
            'down' => '↓ Bas',
            'diagonal' => '↘ Diagonale',
        ],
        'anim' => [
            'label' => 'Quelle animation',
            'shimmer' => 'Scintillement',
            'pulse' => 'Lueur',
            'rainbow' => 'Arc-en-ciel',
        ],
        'anim_color' => [
            'label' => 'Couleur principale',
        ],
        'anim_color2' => [
            'label' => 'Couleur de surbrillance',
        ],
        'more' => [
            'hint' => 'CSS personnalisé, code et ordre dans la liste',
        ],
        'created_at' => [
            'label' => 'Créé',
        ],
    ],
    'grant' => [
        'user' => 'Joueur',
        'grant' => [
            'title' => 'Accorder à un joueur',
            'description' => 'Le joueur peut porter « :name » sans l\'acheter.',
            'submit' => 'Accorder',
        ],
        'revoke' => [
            'title' => 'Retirer à un joueur',
            'description' => 'Le joueur perd « :name » ; un élément payant qu\'il portait est retiré.',
            'submit' => 'Retirer',
        ],
        'no_user' => 'Choisissez un joueur.',
        'granted' => 'Accordé : :name.',
        'revoked' => 'Élément retiré.',
        'not_owned' => 'Le joueur ne possède pas cet élément.',
    ],
    'missing' => [
        'text' => 'Aucun fichier pour :count d\'entre eux, les joueurs ne voient donc rien. Téléchargez les fichiers dans l\'onglet Packs.',
        'action' => 'Ouvrir les packs',
    ],
    'ai' => [
        'title' => 'Générer avec l\'IA',
        'hint' => 'Décrivez un style et Flute AI propose des variantes',
        'prompt' => 'Style souhaité',
        'placeholder' => 'Par exemple : violet néon avec un scintillement',
        'colors' => 'Couleurs (facultatif)',
        'add_color' => 'Couleur',
        'remove_color' => 'Supprimer la couleur',
        'generate' => 'Générer',
        'again' => 'Plus de variantes',
        'refine' => 'Affiner',
        'refine_placeholder' => 'Par exemple : rends-le plus lumineux',
        'busy' => 'Flute AI travaille sur les variantes…',
        'pick' => 'Choisissez une variante pour remplir les champs ci-dessous, puis définissez le prix et le reste comme d\'habitude.',
        'picked' => 'Variante copiée dans le formulaire. Vérifiez le CSS et enregistrez.',
        'halo' => 'Un contour a été ajouté pour que le nom reste lisible sur les deux thèmes.',
        'prompt_required' => 'Décrivez le style souhaité.',
        'failed' => 'Génération impossible pour le moment. Réessayez dans un instant.',
        'nothing_safe' => 'Aucune variante n\'a passé les contrôles de sécurité et de lisibilité. Réessayez ou reformulez la demande.',
    ],
    'messages' => [
        'nothing_selected' => 'Rien de sélectionné',
        'created' => 'Ajouté.',
        'updated' => 'Enregistré.',
        'deleted' => 'Supprimé.',
        'not_found' => 'Introuvable.',
        'name_required' => 'Un nom est requis.',
        'image_required' => 'Une image est requise.',
        'image_invalid' => 'Importez une image ou collez un lien vers celle-ci.',
        'slug_invalid' => 'Lettres latines, chiffres et tirets uniquement.',
        'slug_taken' => 'Ce code est déjà utilisé.',
        'css_too_long' => 'Le CSS est trop long.',
        'css_empty' => 'Il ne reste rien du CSS après vérification. Vérifiez les sélecteurs et les propriétés.',
        'look_not_built' => 'Le style n\'a pas été généré. Choisissez à nouveau l\'apparence ou rechargez la page.',
        'font_invalid' => 'Police inconnue.',
    ],
];
