<?php

return [
    'regions' => [
        'start' => '開始',
        'center' => '中央',
        'end' => '終了',
        'controls' => 'コントロール',
    ],
    'fields' => [
        'holder' => '©以降の名前',
        'region' => '配置',
        'show' => '表示',
        'slot' => 'ウィジェット',
        'placement' => '開く',
    ],
    'about' => [
        'menu' => 'メニュー項目は管理パネルで設定します。ここではメニューの移動のみ可能です。',
        'links' => 'フッターの列とリンクは管理パネルで設定します。',
        'socials' => 'ソーシャルリンクの一覧は管理パネルで設定します。',
        'copyright' => '年は自動で更新されます。法的リンクと線の下のテキストは管理パネルで設定します。',
        'edit_menu' => 'メニューを編集',
        'edit_links' => 'リンクを編集',
        'edit_socials' => 'ソーシャルリンクを編集',
        'edit_footer' => 'フッターテキストを編集',
        'widgets' => 'モジュールはここにヘッダーアイコンを配置します。この位置は移動でき、各アイコンはそれぞれのモジュールで設定します。',
        'widgets_none' => 'ここに配置するモジュールはまだありません。',
        'widgets_more' => '名前なし: 他:count件',
        'search' => 'サイト内検索',
        'widgets_others' => '名前なしで他:count件',
        'widgets_go' => 'このブロックを削除すると、ヘッダーからも以下が削除されます: :names。',
        'widgets_gone' => 'ブロックを削除しました。以下も一緒にヘッダーから削除されました: :names。',
        'edit_widget' => '設定: :name',
    ],
    'placements' => [
        'bottom-start' => '下、左揃え',
        'bottom-end' => '下、右揃え',
        'top-start' => '上、左揃え',
        'top-end' => '上、右揃え',
    ],
    'slots' => [
        'logo' => 'ロゴの隣',
        'logo-bare' => 'ロゴの隣（枠なし）',
        'actions' => 'ヘッダー右側',
    ],
    'blocks' => [
        'logo' => [
            'label' => 'ロゴ',
            'variants' => [
                'default' => 'ヘッダー',
                'strip' => '狭いヘッダー',
                'sidebar' => 'サイドバー',
                'footer' => 'フッター',
            ],
        ],
        'widgets' => [
            'label' => 'モジュールウィジェット',
            'variants' => [
                'default' => 'デフォルト',
            ],
        ],
        'nav-menu' => [
            'label' => 'トップメニュー',
            'variants' => [
                'default' => 'デフォルト',
            ],
        ],
        'sidebar-menu' => [
            'label' => 'サイドバーメニュー',
            'variants' => [
                'default' => 'デフォルト',
            ],
        ],
        'search' => [
            'label' => '検索',
            'variants' => [
                'default' => 'ボタン',
                'sidebar' => 'サイドバー',
            ],
        ],
        'notifications' => [
            'label' => '通知',
            'variants' => [
                'default' => 'ベル',
            ],
        ],
        'profile' => [
            'label' => 'プロフィールとサインイン',
            'variants' => [
                'default' => 'デフォルト',
            ],
        ],
        'language' => [
            'label' => '言語',
            'variants' => [
                'default' => 'ヘッダー',
                'footer' => 'フッター',
            ],
        ],
        'theme' => [
            'label' => 'テーマ',
            'variants' => [
                'default' => 'メニュー',
                'segmented' => 'ボタン',
            ],
        ],
        'socials' => [
            'label' => 'ソーシャル',
            'variants' => [
                'default' => 'フッター',
                'sidebar' => 'サイドバー',
            ],
        ],
        'links' => [
            'label' => 'フッターリンク',
            'variants' => [
                'default' => '列',
            ],
        ],
        'copyright' => [
            'label' => '著作権',
            'variants' => [
                'default' => '行',
            ],
        ],
        'crumbs' => [
            'label' => 'パンくずリスト',
            'variants' => [
                'default' => 'デフォルト',
            ],
        ],
        'balance' => [
            'label' => '残高',
            'variants' => [
                'default' => '残高',
                'guest' => 'ゲストチャージ',
            ],
        ],
    ],
];
