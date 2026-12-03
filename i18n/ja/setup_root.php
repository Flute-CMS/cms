<?php

return [
    'meta' => [
        'title' => 'サイトが間違ったフォルダから開かれています',
        'html_lang' => 'ja',
    ],
    'lang' => [
        'label' => '言語',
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
        'exists' => ':label は既に存在するため、そのままにしました。',
        'no_dir' => 'ディレクトリが見つかりません: :dir',
        'not_writable' => '書き込み権限がありません: :dir',
        'write_failed' => ':label の書き込みに失敗しました',
        'created' => ':label を作成しました',
        'runtime_partial' => '一部のディレクトリで失敗しました: :list',
        'runtime_detail' => '作成: :created、修正: :fixed',
        'runtime_ok_skip' => '実行時ディレクトリはすべて既に存在し、書き込み可能です',
        'runtime_created' => '作成: :list',
        'runtime_perms' => '権限: :list',
        'no_fixes' => '操作が選択されていません。',
        'unknown_fix' => '不明な修正: :id',
        'not_implemented' => '未実装',
        'skip_suffix' => ' (スキップ)',
        'ok_suffix' => ':id: OK',
        'skip_id' => ':id: スキップ',
        'err_id' => ':id: エラー',
    ],
    'ui' => [
        'h1' => 'サイトが間違ったフォルダから開かれています',
        'lead' => 'Webサーバーがプロジェクトのルートを配信しています。publicフォルダを配信する必要があります。',
        'root_label' => 'サイトルート',
        'now' => 'サーバーが現在配信している場所',
        'copy' => 'コピー',
        'check_root_w' => 'プロジェクトルートは書き込み可能です',
        'check_public_w' => 'public/ は書き込み可能です',
        'check_htaccess' => '.htaccess が public/ にルーティングしています',
        'universal_btn' => 'ここからサイトを起動',
        'universal_d' => 'サーバー設定を変更せずに、すぐにサイトを起動できます。非公開フォルダは非公開のままです。後からpublicをサイトルートに設定する方が依然として良い選択です。このページは ?flute_setup=1 のままです。',
        'universal_unsafe' => 'このサーバーはstorageフォルダ内のファイルを誰にでも配信します。ここからサイトを起動すると、ログやバックアップがダウンロード可能になります。publicフォルダをサイトルートに設定してください。',
        'bridge_done' => '完了しました。サイトを開いています…',
        'bridge_no_app' => 'アプリがインストールされていません: vendor または public/index.php がありません。先に composer install を実行してください。',
        'fix_btn' => '自動修正',
        'fix_d' => 'Fluteがプロジェクトフォルダに不足しているファイルを作成します。既存のファイルは上書きされません。',
        'restart_d' => 'Ctrl+C でサーバーを停止し、publicフォルダを指定して再度起動してください。',
        'check_again' => '再確認',
        'tools_title' => 'ヘルパーファイルを作成',
        'tools_sub' => 'ファイルはプロジェクトフォルダに作成されます。既存のファイルは上書きされず、サーバー設定も変更されません。',
        'tools_none' => '作成するものがありません: ファイルは既に存在するか、フォルダに書き込み権限がありません。',
        'apply_selected' => '選択項目を作成',
        'already' => '既に存在します',
        'no_perms' => '書き込み権限がありません',
        'select_one' => '少なくとも1つのファイルを選択してください。',
        'applying' => '処理中…',
        'reloading' => '再読み込み中…',
        'request_fail' => 'リクエストに失敗しました。もう一度お試しください。',
        'done' => '完了しました。',
        'error' => '問題が発生しました。',
        'warn_htaccess' => 'プロジェクトルートの .htaccess はすでに public を指していますが、サーバーがそれを無視しています。mod_rewrite と AllowOverride All を有効にするか、public をサイトルートに設定してください。',
        'warn_ext' => 'PHP 拡張機能が不足しています: :list。ホスティングパネルまたは php.ini で有効にしてください。',
        'guide_over' => 'サイトルートの変更方法',
        'guide_change' => '別のサーバー',
        'guide_pick' => 'サーバーを選択',
        'guide_general' => 'すべてのサーバー',
        'g_open' => 'パネルでサイト設定を開く',
        'g_field' => 'このパスを :field に入力',
        'g_save' => '保存して「再確認」を押す',
        'g_file' => 'サーバー設定を開く',
        'g_code' => 'public フォルダをルートに設定',
        'g_restart' => 'サーバーを再起動',
        'g_cli_stop' => 'Ctrl+C でサーバーを停止',
        'g_cli_run' => 'public フォルダで起動',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => 'プロジェクトルートの .htaccess',
            'desc' => 'Apache と LiteSpeed 用: リクエストを public に転送',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'IIS 用: リクエストを public に転送',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'public 内のアドレスルール',
        ],
        'runtime_dirs' => [
            'label' => '作業フォルダ',
            'desc' => 'storage と public/uploads、書き込み可能',
        ],
        'nginx_snippet' => [
            'label' => 'Nginx 設定例',
            'desc' => 'flute.nginx.conf.example ファイル。単体では適用されません',
        ],
        'caddy_snippet' => [
            'label' => 'Caddyfile の例',
            'desc' => 'flute.Caddyfile.example ファイル。単体では適用されません',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'public フォルダを設定できない場合の php -S 用',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => '最も一般的。.htaccess に対応',
            'restart' => ':stack パネルから Apache を再起動',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf または sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server、IIS マネージャー',
            'file' => 'IIS マネージャー → サイト → 基本設定 → 物理パス',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin コンソール / OpenLiteSpeed',
            'file' => 'WebAdmin → 仮想ホスト → 一般 → ドキュメントルート',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP ビルトイン',
            'desc' => 'ローカル開発用の php -S',
            'file' => '起動コマンド（プロジェクトルートのターミナル）',
            'restart' => 'サーバーを停止（Ctrl+C）し、-t public を付けて再度起動',
        ],
        'unknown' => [
            'label' => 'その他',
            'desc' => '不明またはリストにありません',
            'file' => 'Web サーバー設定（仮想ホスト）',
            'code' => '仮想ホストのルートを次に設定:
:path',
            'restart' => '設定を保存したら Web サーバーを再起動',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker：compose で Web サーバーの参照先を /public に設定し、コンテナを再ビルドしてください。',
        'openserver' => 'Open Server：ドメイン → ルートフォルダ → …/public を設定（CMS のルートではない）。',
        'laragon' => 'Laragon：メニュー → Apache/Nginx → サイト → Document Root → …/public',
        'xampp' => 'XAMPP：httpd-vhosts.conf → DocumentRoot を …/public に + AllowOverride All',
        'wamp' => 'Wamp：バーチャルホスト → Document Root → …/public',
        'mamp' => 'MAMP：ホスト → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Laravel と同様、Web サーバーはプロジェクトのルートではなく public フォルダのみを配信する必要があります。',
            1 => 'パネルでは通常ドキュメントルートを変更するだけで十分です。nginx/apache を手動で編集する必要はほとんどありません。',
            2 => 'ルートを変更したらサイトを保存してください。パネルがサーバー設定を自動で再構築します。',
        ],
        'php_value' => ':php+（利用可能なら 8.3 推奨）',
        'generic_name' => 'ホスティングパネル',
        'generic_hint' => 'サイトパネルで Document Root / ルートディレクトリを :path に変更',
        'generic_crumbs' => [
            0 => 'サイト',
            1 => 'あなたのドメイン',
            2 => '設定',
        ],
        'generic_root' => 'Document Root（ルートディレクトリ）',
        'generic_php' => 'PHP バージョン',
        'generic_ext' => 'PHP 拡張機能',
        'generic_notes' => [
            0 => 'Document Root、Website directory、Running directory、Public path などの項目を探してください。',
            1 => '値は /public で終わる必要があります。',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL：サイト → サイト → 設定 → サイトディレクトリ → サブディレクトリ → public',
            'crumbs' => [
                0 => 'サイト',
                1 => 'あなたのドメイン',
                2 => '設定',
                3 => 'サイトディレクトリ',
            ],
            'root_label' => 'サブディレクトリ',
            'php_label' => 'PHP → サイトのバージョン',
            'ext_label' => 'PHP → 拡張機能',
            'notes' => [
                0 => 'サイト → 設定 →「サイトディレクトリ」タブ：「サブディレクトリ」を public に設定。',
                1 => 'サイト → 設定 →「バックエンド（PHP、リバースプロキシなど）」タブ：PHP-FPM ハンドラーとバージョン ≥ :php。',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk：ウェブサイトとドメイン → ドメイン → ホスティング設定 → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'ウェブサイトとドメイン',
                1 => 'ドメイン',
                2 => 'ホスティングと DNS',
                3 => 'ホスティング設定',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHP バージョン',
            'ext_label' => 'PHP 設定 / 拡張機能',
            'notes' => [
                0 => 'ホスティング設定 → ドキュメントルート：public フォルダを選択（または …/public を入力）。',
                1 => 'PHP：「nginx で提供される FPM アプリケーション」（または Apache+FPM）とバージョン ≥ :php。',
                2 => 'storage/ と vendor/ が除外されるほど open_basedir を厳しく設定しないでください。',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel：ドメイン → ドメイン → Document Root → :path',
            'crumbs' => [
                0 => 'ドメイン',
                1 => 'あなたのドメイン / サブドメイン',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP バージョンを選択（MultiPHP / CloudLinux Selector）',
            'ext_label' => 'PHP バージョンを選択で拡張機能',
            'notes' => [
                0 => 'ドメイン → Document Root の横の鉛筆アイコン → …/public を設定（public_html 内の CMS ルートではない）。',
                1 => 'プライマリドメインのルートを変更できない場合は、CMS を public_html の上に配置して public_html = public にマッピングするか、Document Root = …/public のサブドメインを使用してください。',
                2 => 'PHP バージョンを選択 → 拡張機能：必要なモジュールを有効化。レガシーな PHP 7 は避けてください。',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin：ドメイン設定 → Document Root → :path',
            'crumbs' => [
                0 => 'アカウントマネージャー',
                1 => 'ドメイン設定',
                2 => 'ドメイン',
            ],
            'root_label' => 'Document Root / public_html パス',
            'php_label' => 'PHP バージョンセレクター',
            'ext_label' => 'PHP 拡張機能（CustomBuild / PHP 設定）',
            'notes' => [
                0 => 'Document Root がすでに …/public になっているドメイン/サブドメインを作成することをおすすめします。',
                1 => 'PHP 設定で PHP-FPM + バージョン ≥ :php。',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWWドメイン → ディレクトリ → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWWドメイン',
                2 => 'ドメイン',
                3 => '編集',
            ],
            'root_label' => 'ホームディレクトリ / ディレクトリ',
            'php_label' => 'PHPバージョン / モード (PHP-FPM)',
            'ext_label' => 'PHP設定 → モジュール',
            'notes' => [
                0 => 'ISPmanager向けLaravelガイドと同様: サイトディレクトリ = public、PHPモード = PHP-FPM (Nginx + PHP-FPM)。',
                1 => 'ドメイン作成時に、ホームディレクトリをすぐに …/public に設定してください。',
                2 => 'Composer/CLI が必要な場合は、プロジェクトルート (public の1つ上) から実行してください。',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → 編集 → カスタムドキュメントルート → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'ドメイン',
                2 => '編集',
            ],
            'root_label' => 'カスタムドキュメントルート / ドキュメントルート',
            'php_label' => 'バックエンドテンプレート / PHPバージョン',
            'ext_label' => 'PHPモジュール',
            'notes' => [
                0 => 'ドメインを編集 → カスタムドキュメントルートを有効化 → ディレクトリ = public (またはフルパス …/public)。',
                1 => 'バックエンド: PHP-FPM ≥ :php。',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → ドメイン編集 → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'ドメイン',
                2 => '編集',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPバージョン / テンプレート',
            'ext_label' => 'PHPモジュール',
            'notes' => [
                0 => 'ドキュメントルートを …/public に設定して保存してください。サーバー設定は自動的に更新されます。',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: ウェブサイト → 設定 → 実行ディレクトリ / サイトディレクトリ → public',
            'crumbs' => [
                0 => 'ウェブサイト',
                1 => '設定',
                2 => 'サイトディレクトリ',
            ],
            'root_label' => 'ウェブサイトディレクトリ + 実行ディレクトリ',
            'php_label' => 'PHPバージョン',
            'ext_label' => 'App Store / PHP拡張',
            'notes' => [
                0 => 'ウェブサイトディレクトリ = CMSルート、実行ディレクトリ = /public (aaPanelでの一般的なLaravelパターン)。',
                1 => 'または、ウェブサイトディレクトリを直接 …/public に設定してください。',
                2 => 'ソフトウェアストア → PHP → 拡張をインストール: intl、fileinfo、pdo、zip、gmp、bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: ウェブサイト → 管理 → ルート変更 → :path',
            'crumbs' => [
                0 => 'ウェブサイト',
                1 => 'ウェブサイト一覧',
                2 => '管理',
                3 => 'リライト / パス',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPバージョン (PHPを選択)',
            'ext_label' => 'PHP拡張 (LiteSpeed / lsphp)',
            'notes' => [
                0 => '管理 → ドキュメントルートを …/public に変更してください。',
                1 => 'PHPを選択 → lsphp ≥ :php。',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: サイト → ルートディレクトリ → :path',
            'crumbs' => [
                0 => 'サイト',
                1 => 'サイト',
                2 => '設定',
            ],
            'root_label' => 'ルートディレクトリ',
            'php_label' => 'PHPバージョン',
            'ext_label' => 'PHP拡張',
            'notes' => [
                0 => 'ルートディレクトリ = …/public (CloudPanelがvhostを構築します)。',
                1 => 'サイト設定でPHPバージョン ≥ :php と必要な拡張を設定してください。',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: サイト → ウェブサイト → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'サイト',
                1 => 'ウェブサイト',
                2 => 'オプション / 基本',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPバージョン / PHP-FPM',
            'ext_label' => 'PHP設定',
            'notes' => [
                0 => 'ドキュメントルート → …/public、PHP-FPMを有効に。設定ファイルの編集は不要です。',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: ドメイン → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'ドメイン',
                1 => 'ドメイン一覧',
                2 => '編集',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPセレクター',
            'ext_label' => 'PHPモジュール',
            'notes' => [
                0 => 'ドキュメントルート → …/public、PHPセレクター ≥ :php。',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Webサイトの設定 → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'サービス',
                2 => 'Webサイトの設定',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPバージョン / 実行モード',
            'ext_label' => 'PHP設定',
            'notes' => [
                0 => 'Webサイトの設定 → ドキュメントルート = …/public、PHP-FPMモード。',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Webアプリケーション → パブリックパス → public',
            'crumbs' => [
                0 => 'Webアプリケーション',
                1 => 'app',
                2 => '設定',
            ],
            'root_label' => 'パブリックパス',
            'php_label' => 'PHPバージョン',
            'ext_label' => 'PHP拡張',
            'notes' => [
                0 => 'RunCloud上のLaravelと同様: アプリルート = CMSルート、パブリックパス = public。',
                1 => 'パブリックパスを設定せずに、ドキュメントルートをリポジトリのルートにしたままにしないでください。',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: アプリ → パブリックフォルダ → public',
            'crumbs' => [
                0 => 'アプリ',
                1 => 'app',
                2 => '設定',
            ],
            'root_label' => 'アプリルート / パブリックフォルダ',
            'php_label' => 'PHPバージョン',
            'ext_label' => 'PHP拡張',
            'notes' => [
                0 => 'パブリックフォルダ = public（Laravel形式アプリの標準）。',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: ドメイン → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'ドメイン',
                1 => 'domain',
                2 => '設定',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHP設定',
            'ext_label' => 'PHP拡張',
            'notes' => [
                0 => 'ドキュメントルート = …/public。',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → ドキュメントルート → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domain',
                2 => '設定',
            ],
            'root_label' => 'ドキュメントルート',
            'php_label' => 'PHPバージョン',
            'ext_label' => 'PHPモジュール',
            'notes' => [
                0 => 'ドキュメントルート = …/public、PHP ≥ :php。',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'ヘルプ',
        'nav_check' => 'サーバーチェック',
        'nav_diag' => '診断',
        'nav_docs' => 'ドキュメント',
        'nav_community' => 'コミュニティ',
        'nav_support' => 'サポートに問い合わせ',
        'help_title' => 'お困りですか？',
        'help_text' => 'このガイドで解決しない場合は、サポートまでお問い合わせください。',
        'help_btn' => 'サポートに問い合わせる',
        'crumb_docs' => 'ドキュメント',
        'crumb_root' => 'ドキュメントルート',
        'tag_shared' => '共有ホスティング',
        'tag_vhost' => '仮想ホスト',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'ローカル開発',
        'tag_container' => 'コンテナ',
        'qa_title' => 'クイック操作',
        'qa_fix' => '自動修正',
        'qa_fix_d' => 'Fluteがプロジェクト内にヘルパーファイルを作成します',
        'qa_guide' => 'ステップバイステップガイド',
        'qa_guide_d' => 'スクリーンショット付きの詳細手順',
        'qa_copy' => 'メッセージをコピー',
        'qa_copy_d' => 'ホスティングサポート・技術チーム向け',
        'pick_title' => 'サーバータイプを選択',
        'pick_sub' => 'ご利用のパネルや環境に合わせたガイドを表示します。',
        'pick_hint' => 'どれを選べばいいかわからない場合',
        'pick_auto' => '自動検出',
        'checklist_title' => 'ドキュメントルート チェックリスト',
        'checklist_sub' => '手順を順番に完了してください。所要時間は約2〜3分です。',
        'checklist_note' => '変更を保存した後、サーバーに反映されるまで数秒かかる場合があります。',
        'status_done' => '完了',
        'status_fail' => '要確認',
        'status_progress' => '進行中',
        'status_wait' => '待機中',
        'back_hub' => 'すべてのサーバー',
        'step_n' => 'ステップ :n / :total',
        'finish' => '完了してサイトを確認',
        'tip_path' => 'パスは public で終わる必要があります:',
        'php_hint' => '8.2+',
        'shot_login_title' => ':panel にサインイン',
        'shot_root_title' => 'ドキュメントルートを public に設定',
        'shot_save_title' => '変更を保存',
        'shot_save_d' => '保存をクリックして数秒お待ちください。',
        'shot_check_title' => 'ウェブサイトを開く',
        'shot_check_d' => 'ドキュメントルートが正しければ、このセットアップページは表示されなくなります。',
        'check' => [
            1 => [
                't' => 'サーバーを検出',
                'd' => 'サーバータイプを検出しました',
            ],
            2 => [
                't' => 'パスを取得',
                'd' => 'public パスをコピーできます',
            ],
            3 => [
                't' => 'ホスティングパネルを開く',
                'd' => 'ログインしてサイト設定を開く',
            ],
            4 => [
                't' => 'ドキュメントルートを変更',
                'd' => 'public フォルダを指定',
            ],
            5 => [
                't' => '変更を保存',
                'd' => 'パネルで保存をクリック',
            ],
            6 => [
                't' => 'サイトを確認',
                'd' => '再読み込みしてサイトが動作するか確認',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'パネルにログイン',
                    'd' => 'ブラウザでホスティングコントロールパネルを開きます。',
                ],
                2 => [
                    't' => 'ドメイン / サイトを開く',
                    'd' => 'ウェブサイトやドメインの一覧があるセクションを探します。',
                ],
                3 => [
                    't' => 'ドメインを開く',
                    'd' => 'ドメインを選択し、管理 / 編集 / 設定をクリックします。',
                ],
                4 => [
                    't' => 'ドキュメントルートを変更',
                    'd' => 'ルートフォルダを :path に設定',
                ],
                5 => [
                    't' => '変更を保存',
                    'd' => '保存をクリックして数秒お待ちください。',
                ],
                6 => [
                    't' => 'サイトを確認',
                    'd' => 'ここに戻って「再確認」をクリックしてください。このページは表示されなくなるはずです。',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'cPanelにログイン',
                    'd' => 'ホストのcPanelダッシュボードを開きます。',
                ],
                2 => [
                    't' => 'ドメインへ移動',
                    'd' => 'ドメイン（またはアドオンドメイン／サブドメイン）を探します。',
                ],
                3 => [
                    't' => 'ドメインを開く',
                    'd' => '一覧でお使いのドメインの横にある「管理」をクリックします。',
                ],
                4 => [
                    't' => 'ドキュメントルートを変更',
                    'd' => 'ドキュメントルートを :path に設定します（末尾は public である必要があります）。',
                ],
                5 => [
                    't' => '保存',
                    'd' => 'ドメイン設定を保存します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。このエラーページは表示されなくなるはずです。',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'ISPmanagerにログイン',
                    'd' => 'ブラウザでISPmanagerを開きます。',
                ],
                2 => [
                    't' => 'WWW → WWWドメイン',
                    'd' => 'ウェブサイトの一覧を開きます。',
                ],
                3 => [
                    't' => 'ドメインを編集',
                    'd' => 'ドメインを選択して設定を開きます。',
                ],
                4 => [
                    't' => 'ホームディレクトリ',
                    'd' => 'サイトディレクトリを :path に設定します',
                ],
                5 => [
                    't' => '保存',
                    'd' => '保存して変更を適用します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みして動作を確認します。',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Pleskにログイン',
                    'd' => 'Pleskパネルを開きます。',
                ],
                2 => [
                    't' => 'ウェブサイトとドメイン',
                    'd' => 'ドメイン一覧を開きます。',
                ],
                3 => [
                    't' => 'ホスティング設定',
                    'd' => 'ドメインのホスティング設定を開きます。',
                ],
                4 => [
                    't' => 'ドキュメントルート',
                    'd' => 'ドキュメントルートを :path に設定します',
                ],
                5 => [
                    't' => '適用 / OK',
                    'd' => 'ホスティング設定を保存します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'FASTPANELにログイン',
                    'd' => 'ブラウザでFASTPANELを開きます。',
                ],
                2 => [
                    't' => 'サイト',
                    'd' => 'サイトの一覧を開きます。',
                ],
                3 => [
                    't' => 'サイト設定',
                    'd' => 'サイトの設定 → 基本を開きます。',
                ],
                4 => [
                    't' => 'ドキュメントルート',
                    'd' => '「ドキュメントルート / Корневая директория」を :path に設定します',
                ],
                5 => [
                    't' => '保存',
                    'd' => 'サイト設定を保存します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'DirectAdminにログイン',
                    'd' => 'DirectAdminを開きます。',
                ],
                2 => [
                    't' => 'ドメイン設定',
                    'd' => 'アカウントマネージャー → ドメイン設定を開きます。',
                ],
                3 => [
                    't' => 'ドメインを選択',
                    'd' => '修正するドメインを開きます。',
                ],
                4 => [
                    't' => 'ドキュメントルート',
                    'd' => 'ドキュメントルートを :path に設定します',
                ],
                5 => [
                    't' => '保存',
                    'd' => 'ドメイン設定を保存します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Apache設定を開く',
                    'd' => 'バーチャルホスト（httpd.conf / sites-available）を編集します。',
                ],
                2 => [
                    't' => 'DocumentRootを探す',
                    'd' => 'このサイトのDocumentRootとDirectoryを特定します。',
                ],
                3 => [
                    't' => 'パスをpublicに設定',
                    'd' => 'DocumentRootは:pathである必要があります',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => '.htaccessを使用する場合は、そのDirectoryにAllowOverride Allを設定してください。',
                ],
                5 => [
                    't' => 'Apacheを再起動',
                    'd' => 'Apacheを再起動またはリロードします。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'ブラウザでサイトを再読み込みします。',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'nginx設定を開く',
                    'd' => 'このサイトのserverブロックを編集します。',
                ],
                2 => [
                    't' => 'rootを探す',
                    'd' => 'rootディレクティブを特定します。',
                ],
                3 => [
                    't' => 'rootをpublicに設定',
                    'd' => 'rootは:pathである必要があります',
                ],
                4 => [
                    't' => 'PHPのlocation',
                    'd' => 'fastcgiのSCRIPT_FILENAMEがpublicのindex.phpを指すようにしてください。',
                ],
                5 => [
                    't' => 'nginxをリロード',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'IISマネージャーを開く',
                    'd' => 'インターネットインフォメーションサービス（IIS）マネージャーを起動します。',
                ],
                2 => [
                    't' => 'サイトを選択',
                    'd' => 'サイトから対象のウェブサイトを選択します。',
                ],
                3 => [
                    't' => '基本設定',
                    'd' => '基本設定 → 物理パスを開きます。',
                ],
                4 => [
                    't' => '物理パスを設定',
                    'd' => ':pathを指定します',
                ],
                5 => [
                    't' => '適用',
                    'd' => '保存し、必要に応じてiisresetを実行します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Laragonを開く',
                    'd' => 'Laragonのメニュートレイアプリを開きます。',
                ],
                2 => [
                    't' => 'サイト / メニュー',
                    'd' => 'Apache/Nginx → sites、またはプロジェクトメニューを開きます。',
                ],
                3 => [
                    't' => 'ドキュメントルート',
                    'd' => 'ドキュメントルートをpublicフォルダに設定します。',
                ],
                4 => [
                    't' => 'パス',
                    'd' => ':pathを使用します',
                ],
                5 => [
                    't' => 'サービスをリロード',
                    'd' => 'LaragonからApache/Nginxをリロードします。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトのURLをもう一度開きます。',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'OpenServerを開く',
                    'd' => 'Open Serverのコントロールパネルを開きます。',
                ],
                2 => [
                    't' => 'ドメイン',
                    'd' => 'このプロジェクトのドメイン設定を開きます。',
                ],
                3 => [
                    't' => 'ルートフォルダ',
                    'd' => 'サイトのルートフォルダを設定します。',
                ],
                4 => [
                    't' => 'publicを使用',
                    'd' => 'ルートは:pathである必要があります',
                ],
                5 => [
                    't' => '保存して再起動',
                    'd' => 'サーバーモジュールを保存して再起動します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'XAMPP設定を開く',
                    'd' => 'httpd-vhosts.confを編集します（またはvhost UIを使用します）。',
                ],
                2 => [
                    't' => 'vhostを探す',
                    'd' => 'このサイトのVirtualHostを見つけます。',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'DocumentRootを:pathに設定します',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Directory内でAllowOverride Allを設定します。',
                ],
                5 => [
                    't' => 'Apacheを再起動',
                    'd' => 'XAMPPコントロールパネルからApacheを再起動します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトを再読み込みします。',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'compose / イメージ設定を開く',
                    'd' => 'Webサーバーのドキュメントルートが設定されている場所を探します。',
                ],
                2 => [
                    't' => 'publicを指定',
                    'd' => 'publicディレクトリをマウントするか、ルートとして設定します。',
                ],
                3 => [
                    't' => 'パス',
                    'd' => 'コンテナ内では通常 /var/www/html/public または :path です',
                ],
                4 => [
                    't' => '再ビルド / 再作成',
                    'd' => '変更を反映するためにコンテナを再作成します。',
                ],
                5 => [
                    't' => 'ログを確認',
                    'd' => 'nginx/apacheがエラーなく起動することを確認します。',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'サイトのURLを開きます。',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'ターミナルを開く',
                    'd' => 'プロジェクトフォルダ（このindex.phpがある場所）にcdします。',
                ],
                2 => [
                    't' => '-t publicを付けて実行',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'プロジェクトルートを公開しない',
                    'd' => '-t publicを付けないと、このエラーページが表示されます。',
                ],
                4 => [
                    't' => 'オプションのルーター',
                    'd' => '必要に応じて: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'URLを開く',
                    'd' => 'http://127.0.0.1:8080 にアクセスします',
                ],
                6 => [
                    't' => '確認',
                    'd' => 'このセットアップページは表示されないはずです。',
                ],
            ],
        ],
    ],
];
