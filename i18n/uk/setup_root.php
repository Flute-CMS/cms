<?php

return [
    'meta' => [
        'title' => 'Сайт відкрито не з тієї папки',
        'html_lang' => 'uk',
    ],
    'lang' => [
        'label' => 'Мова',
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
        'exists' => ':label уже є, файл не змінено.',
        'no_dir' => 'Немає каталогу: :dir',
        'not_writable' => 'Немає прав на запис: :dir',
        'write_failed' => 'Не вдалося записати :label',
        'created' => ':label створено',
        'runtime_partial' => 'Частину каталогів не готово: :list',
        'runtime_detail' => 'створено: :created, виправлено: :fixed',
        'runtime_ok_skip' => 'Усі runtime-каталоги вже на місці й доступні для запису',
        'runtime_created' => 'створено: :list',
        'runtime_perms' => 'права: :list',
        'no_fixes' => 'Жодну дію не обрано.',
        'unknown_fix' => 'Невідоме виправлення: :id',
        'not_implemented' => 'Не реалізовано',
        'skip_suffix' => ' (пропущено)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: пропущено',
        'err_id' => ':id: помилка',
    ],
    'ui' => [
        'h1'               => 'Сайт відкрито не з тієї папки',
        'lead'             => 'Вебсервер віддає корінь проєкту, а має віддавати папку public.',
        'root_label'       => 'Корінь сайту',
        'now'              => 'Зараз сервер віддає',
        'copy'             => 'Копіювати',
        'check_root_w'     => 'корінь доступний для запису',
        'check_public_w'   => 'public/ доступна для запису',
        'check_htaccess'   => '.htaccess веде в public/',
        'universal_btn'    => 'Запустити сайт звідси',
        'universal_d'      => 'Сайт запрацює одразу, налаштування сервера змінювати не доведеться. Закриті папки залишаться закритими. Згодом усе ж краще вказати public коренем сайту. Ця сторінка залишиться за адресою ?flute_setup=1.',
        'universal_unsafe' => 'Сервер віддає файли з папки storage будь-кому. Якщо запустити сайт звідси, журнали й резервні копії зможе завантажити хто завгодно. Вкажіть public коренем сайту.',
        'bridge_done'      => 'Готово. Відкриваю сайт…',
        'bridge_no_app'    => 'Застосунок не встановлено: немає vendor або public/index.php. Спершу виконайте composer install.',
        'fix_btn'          => 'Виправити автоматично',
        'fix_d'            => 'Flute створить файли, яких бракує, у папці проєкту. Наявні файли не перезаписуються.',
        'restart_d'        => 'Зупиніть сервер через Ctrl+C і запустіть його знову з папкою public.',
        'check_again'      => 'Перевірити знову',
        'tools_title'      => 'Створити допоміжні файли',
        'tools_sub'        => 'Файли з’являться в папці проєкту. Наявні не перезаписуються, налаштування сервера не змінюються.',
        'tools_none'       => 'Створювати нічого: файли вже є або в папку не можна записувати.',
        'apply_selected'   => 'Створити вибрані',
        'already'          => 'вже є',
        'no_perms'         => 'немає прав на запис',
        'select_one'       => 'Виберіть хоча б один файл.',
        'applying'         => 'Виконую…',
        'reloading'        => 'Оновлюю…',
        'request_fail'     => 'Запит не пройшов. Спробуйте ще раз.',
        'done'             => 'Готово.',
        'error'            => 'Не вдалося.',
        'warn_htaccess'    => 'Файл .htaccess у корені проєкту вже веде в public, але сервер його не враховує. Увімкніть mod_rewrite і AllowOverride All або вкажіть public коренем сайту.',
        'warn_ext'         => 'Бракує розширень PHP: :list. Увімкніть їх у панелі хостингу або в php.ini.',
        'guide_over'       => 'Як змінити корінь сайту',
        'guide_change'     => 'Інший сервер',
        'guide_pick'       => 'Вибрати сервер',
        'guide_general'    => 'Будь-який сервер',
        'g_open'           => 'Відкрийте налаштування сайту в панелі',
        'g_field'          => 'У полі :field вкажіть шлях',
        'g_save'           => 'Збережіть і натисніть «Перевірити знову»',
        'g_file'           => 'Відкрийте налаштування сервера',
        'g_code'           => 'Вкажіть папку public коренем',
        'g_restart'        => 'Перезапустіть сервер',
        'g_cli_stop'       => 'Зупиніть сервер через Ctrl+C',
        'g_cli_run'        => 'Запустіть його з папкою public',
    ],

    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess у корені проєкту',
            'desc'  => 'Для Apache і LiteSpeed: надсилає запити в public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc'  => 'Для IIS: надсилає запити в public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc'  => 'Правила адрес усередині public',
        ],
        'runtime_dirs' => [
            'label' => 'Робочі папки',
            'desc'  => 'storage і public/uploads з правом запису',
        ],
        'nginx_snippet' => [
            'label' => 'Приклад налаштувань Nginx',
            'desc'  => 'Файл flute.nginx.conf.example. Сам він не застосовується',
        ],
        'caddy_snippet' => [
            'label' => 'Приклад Caddyfile',
            'desc'  => 'Файл flute.Caddyfile.example. Сам він не застосовується',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc'  => 'Для запуску через php -S, коли папку public вказати не можна',
        ],
    ],

    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Найпоширеніший, підтримує .htaccess',
            'restart' => 'Перезапустіть Apache з панелі :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf або sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, диспетчер IIS',
            'file' => 'Диспетчер IIS → Сайти → Основні параметри → Фізичний шлях',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin Console / OpenLiteSpeed',
            'file' => 'WebAdmin → Virtual Hosts → General → Document Root',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'Вбудований сервер PHP',
            'desc' => 'php -S для локальної розробки',
            'file' => 'Команда запуску (термінал у корені проєкту)',
            'restart' => 'Зупиніть сервер (Ctrl+C) і запустіть знову з -t public',
        ],
        'unknown' => [
            'label' => 'Інший',
            'desc' => 'Не знаю або сервера немає в списку',
            'file' => 'Конфіг вашого веб-сервера (віртуальний хост)',
            'code' => 'Вкажіть у налаштуваннях віртуального хоста корінь:
:path',
            'restart' => 'Перезапустіть веб-сервер після збереження конфігу',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: у compose-файлі спрямуйте веб-сервер на /public і перезберіть контейнер.',
        'openserver' => 'Open Server: домен → коренева папка → вкажіть …/public (не корінь CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot на …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Як у Laravel: веб-сервер має віддавати лише папку public, а не корінь проєкту.',
            1 => 'У панелі зазвичай достатньо змінити кореневу директорію. Редагувати nginx/apache вручну майже не доводиться.',
            2 => 'Після зміни кореня збережіть сайт: панель сама перебудує vhost.',
        ],
        'php_value' => ':php+ (краще 8.3, якщо доступний)',
        'generic_name' => 'Панель хостингу',
        'generic_hint' => 'У панелі сайту змініть Document Root / кореневу директорію на :path',
        'generic_crumbs' => [
            0 => 'Сайти',
            1 => 'ваш домен',
            2 => 'Налаштування',
        ],
        'generic_root' => 'Document Root (коренева папка)',
        'generic_php' => 'Версія PHP',
        'generic_ext' => 'Розширення PHP',
        'generic_notes' => [
            0 => 'Шукайте поле на кшталт Document Root, Website directory, Running directory, Public path.',
            1 => 'Значення має закінчуватися на /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: сайти → сайт → Налаштування → Директорія сайту → Піддиректорія → public',
            'crumbs' => [
                0 => 'Сайти',
                1 => 'ваш домен',
                2 => 'Налаштування',
                3 => 'Директорія сайту',
            ],
            'root_label' => 'Піддиректорія',
            'php_label' => 'PHP → версія для сайту',
            'ext_label' => 'PHP → розширення (або «Додаткові модулі»)',
            'notes' => [
                0 => 'Сайт → Налаштування → вкладка «Директорія сайту»: поле «Піддиректорія» = public.',
                1 => 'Сайт → Налаштування → вкладка «Бекенд (PHP, зворотний проксі тощо)»: обробник PHP-FPM і версія ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → домен → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'домен',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP version',
            'ext_label' => 'PHP settings / extensions',
            'notes' => [
                0 => 'Hosting Settings → Document root: виберіть папку public (або введіть шлях …/public).',
                1 => 'PHP: «FPM application served by nginx» (або Apache+FPM) і версія ≥ :php.',
                2 => 'Не встановлюйте open_basedir так жорстко, щоб відрізати storage/ і vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → домен → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'ваш домен / subdomain',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Extensions у Select PHP Version',
            'notes' => [
                0 => 'Domains → олівець біля Document Root → вкажіть …/public (а не корінь CMS у public_html).',
                1 => 'Якщо основний домен не можна змінити, розмістіть CMS вище public_html і зробіть public_html = public, або використайте subdomain з Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: увімкніть потрібні модулі і не використовуйте застарілий PHP 7.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'домен',
            ],
            'root_label' => 'Document Root / public_html path',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'PHP extensions (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Краще створити домен або субдомен з Document Root одразу на …/public.',
                1 => 'PHP-FPM і версія ≥ :php у PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-домени → Каталог → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-домени',
                2 => 'домен',
                3 => 'Змінити',
            ],
            'root_label' => 'Домашня директорія / Каталог',
            'php_label' => 'Версія PHP / режим (PHP-FPM)',
            'ext_label' => 'Налаштування PHP → модулі',
            'notes' => [
                0 => 'Як у гайдах Laravel для ISPmanager: директорія сайту = public, режим PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Під час створення домену одразу вкажіть …/public як домашню директорію.',
                2 => 'Composer і CLI за потреби запускайте з кореня проєкту (на рівень вище за public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Edit → Custom document root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'домен',
                2 => 'Edit',
            ],
            'root_label' => 'Custom document root / Document Root',
            'php_label' => 'Backend template / PHP version',
            'ext_label' => 'PHP modules',
            'notes' => [
                0 => 'Edit domain → увімкніть Custom document root → Directory = public (або повний шлях …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Edit Domain → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'домен',
                2 => 'Edit',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Версія PHP / шаблон',
            'ext_label' => 'Модулі PHP',
            'notes' => [
                0 => 'Змініть Document Root на …/public і збережіть: vhost оновиться сам.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Website → Settings → Running directory / site directory → public',
            'crumbs' => [
                0 => 'Website',
                1 => 'Settings',
                2 => 'Site directory',
            ],
            'root_label' => 'Website directory + Running directory',
            'php_label' => 'Версія PHP',
            'ext_label' => 'App Store / PHP extensions',
            'notes' => [
                0 => 'Website directory = корінь CMS; Running directory = /public (типовий Laravel-патерн в aaPanel).',
                1 => 'Або вкажіть Website directory одразу на …/public.',
                2 => 'Software Store → PHP → Install extensions: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Websites → Manage → Change root → :path',
            'crumbs' => [
                0 => 'Websites',
                1 => 'List Websites',
                2 => 'Manage',
                3 => 'Rewrite / Path',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP version (Select PHP)',
            'ext_label' => 'PHP extensions (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Manage → Change Document Root на …/public.',
                1 => 'Select PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Sites → Root Directory → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'site',
                2 => 'Settings',
            ],
            'root_label' => 'Root Directory',
            'php_label' => 'PHP Version',
            'ext_label' => 'PHP Extensions',
            'notes' => [
                0 => 'Root Directory = …/public (CloudPanel створює vhost сам).',
                1 => 'PHP Version ≥ :php, потрібні extensions у налаштуваннях сайту.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Sites → Website → Document root → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Website',
                2 => 'Options / Basic',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP version / PHP-FPM',
            'ext_label' => 'PHP settings',
            'notes' => [
                0 => 'Document root на …/public, PHP-FPM увімкнено: конфіги чіпати не потрібно.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domains → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'List Domains',
                2 => 'Edit',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP Selector',
            'ext_label' => 'PHP modules',
            'notes' => [
                0 => 'Document Root → …/public, PHP Selector ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configure Website → Document Root → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Services',
                2 => 'Configure Website',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'PHP version / Execution mode',
            'ext_label' => 'PHP Configuration',
            'notes' => [
                0 => 'Configure Website → Document root = …/public; PHP-FPM mode.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Web Application → Public Path → public',
            'crumbs' => [
                0 => 'Web Applications',
                1 => 'app',
                2 => 'Settings',
            ],
            'root_label' => 'Public Path',
            'php_label' => 'PHP version',
            'ext_label' => 'PHP extensions',
            'notes' => [
                0 => 'Як для Laravel у RunCloud: корінь веб-застосунку = корінь CMS, Public Path = public.',
                1 => 'Не залишайте Document Root на корені репозиторію без Public Path.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → public folder → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Settings',
            ],
            'root_label' => 'App root / public folder',
            'php_label' => 'PHP version',
            'ext_label' => 'PHP extensions',
            'notes' => [
                0 => 'Public folder = public (стандарт для Laravel-застосунків).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domains → Document root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'domain',
                2 => 'Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'PHP configuration',
            'ext_label' => 'PHP extensions',
            'notes' => [
                0 => 'Document root = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Коренева директорія → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'домен',
                2 => 'Параметри',
            ],
            'root_label' => 'Коренева директорія',
            'php_label' => 'Версія PHP',
            'ext_label' => 'Модулі PHP',
            'notes' => [
                0 => 'Коренева директорія = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Довідка',
        'nav_check' => 'Перевірка сервера',
        'nav_diag' => 'Діагностика',
        'nav_docs' => 'Документація',
        'nav_community' => 'Спільнота',
        'nav_support' => 'Звернутися до підтримки',
        'help_title' => 'Потрібна допомога?',
        'help_text' => 'Якщо інструкція не допомогла, зверніться до підтримки.',
        'help_btn' => 'Написати в підтримку',
        'crumb_docs' => 'Документація',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Shared-хостинг',
        'tag_vhost' => 'Віртуальний хост',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Локальна розробка',
        'tag_container' => 'Контейнер',
        'qa_title' => 'Швидкі дії',
        'qa_fix' => 'Автоматично виправити',
        'qa_fix_d' => 'Flute спробує створити файли-помічники в проєкті',
        'qa_guide' => 'Покрокова інструкція',
        'qa_guide_d' => 'Докладні кроки зі скриншотами',
        'qa_copy' => 'Скопіювати повідомлення',
        'qa_copy_d' => 'Для хостингу або техпідтримки',
        'pick_title' => 'Оберіть тип сервера',
        'pick_sub' => 'Інструкція підлаштується під вашу панель або стек.',
        'pick_hint' => 'Не знаєте, що обрати?',
        'pick_auto' => 'Визначити автоматично',
        'checklist_title' => 'Чек-лист налаштування Document Root',
        'checklist_sub' => 'Виконайте кроки по черзі. Це займе 2–3 хвилини.',
        'checklist_note' => 'Після збереження змін серверу може знадобитися кілька секунд, щоб їх застосувати.',
        'status_done' => 'Виконано',
        'status_fail' => 'Потребує уваги',
        'status_progress' => 'У процесі',
        'status_wait' => 'Очікує',
        'back_hub' => 'Усі сервери',
        'step_n' => 'Крок :n з :total',
        'finish' => 'Готово, перевірити сайт',
        'tip_path' => 'Шлях має закінчуватися на public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Увійдіть у :panel',
        'shot_root_title' => 'Укажіть Document Root на public',
        'shot_save_title' => 'Збережіть зміни',
        'shot_save_d' => 'Натисніть Save і зачекайте кілька секунд.',
        'shot_check_title' => 'Відкрийте сайт',
        'shot_check_d' => 'Ця сторінка налаштування має зникнути, якщо Document Root вказано правильно.',
        'check' => [
            1 => [
                't' => 'Визначення сервера',
                'd' => 'Тип сервера визначено',
            ],
            2 => [
                't' => 'Отримання шляху',
                'd' => 'Шлях до папки public готовий до копіювання',
            ],
            3 => [
                't' => 'Відкрити панель хостингу',
                'd' => 'Увійдіть і відкрийте налаштування сайту',
            ],
            4 => [
                't' => 'Змінити Document Root',
                'd' => 'Вкажіть шлях до папки public',
            ],
            5 => [
                't' => 'Зберегти зміни',
                'd' => 'Натисніть Save у панелі',
            ],
            6 => [
                't' => 'Перевірити сайт',
                'd' => 'Оновіть сторінку і переконайтеся, що сайт працює',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Увійти в панель',
                    'd' => 'Відкрийте панель хостингу в браузері.',
                ],
                2 => [
                    't' => 'Розділ Domains / Sites',
                    'd' => 'Знайдіть розділ зі списком сайтів або доменів.',
                ],
                3 => [
                    't' => 'Відкрити потрібний домен',
                    'd' => 'Оберіть домен і натисніть Manage / Змінити.',
                ],
                4 => [
                    't' => 'Змінити Document Root',
                    'd' => 'Вкажіть кореневу папку: :path',
                ],
                5 => [
                    't' => 'Зберегти зміни',
                    'd' => 'Натисніть Save і зачекайте кілька секунд.',
                ],
                6 => [
                    't' => 'Перевірити сайт',
                    'd' => 'Поверніться сюди і натисніть «Перевірити знову». Ця сторінка має зникнути.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Увійти в cPanel',
                    'd' => 'Відкрийте панель керування хостингом.',
                ],
                2 => [
                    't' => 'Перейти в розділ Domains',
                    'd' => 'Знайдіть Domains (або Addon Domains / Subdomains).',
                ],
                3 => [
                    't' => 'Відкрити потрібний домен',
                    'd' => 'У списку натисніть Manage навпроти домену.',
                ],
                4 => [
                    't' => 'Змінити Document Root',
                    'd' => 'Вкажіть: :path (має закінчуватися на public).',
                ],
                5 => [
                    't' => 'Зберегти',
                    'd' => 'Збережіть налаштування домену.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт. Ця сторінка помилки має зникнути.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Увійти в ISPmanager',
                    'd' => 'Відкрийте ISPmanager у браузері.',
                ],
                2 => [
                    't' => 'WWW → WWW-домени',
                    'd' => 'Відкрийте список сайтів.',
                ],
                3 => [
                    't' => 'Змінити домен',
                    'd' => 'Оберіть домен і відкрийте налаштування.',
                ],
                4 => [
                    't' => 'Домашня директорія',
                    'd' => 'Вкажіть директорію сайту: :path',
                ],
                5 => [
                    't' => 'Зберегти',
                    'd' => 'Збережіть і застосуйте зміни.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт і переконайтеся, що він працює.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Увійти в Plesk',
                    'd' => 'Відкрийте панель Plesk.',
                ],
                2 => [
                    't' => 'Websites & Domains',
                    'd' => 'Відкрийте список доменів.',
                ],
                3 => [
                    't' => 'Hosting Settings',
                    'd' => 'Відкрийте Hosting Settings домену.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Вкажіть Document root: :path',
                ],
                5 => [
                    't' => 'Застосувати / OK',
                    'd' => 'Збережіть налаштування хостингу.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Увійти в FASTPANEL',
                    'd' => 'Відкрийте FASTPANEL у браузері.',
                ],
                2 => [
                    't' => 'Сайти',
                    'd' => 'Відкрийте список сайтів.',
                ],
                3 => [
                    't' => 'Налаштування сайту',
                    'd' => 'Відкрийте Налаштування → Основні для сайту.',
                ],
                4 => [
                    't' => 'Коренева директорія',
                    'd' => 'Вкажіть «Document root / Коренева директорія»: :path',
                ],
                5 => [
                    't' => 'Зберегти',
                    'd' => 'Збережіть налаштування сайту.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Увійти в DirectAdmin',
                    'd' => 'Відкрийте DirectAdmin.',
                ],
                2 => [
                    't' => 'Domain Setup',
                    'd' => 'Відкрийте Account Manager → Domain Setup.',
                ],
                3 => [
                    't' => 'Вибрати домен',
                    'd' => 'Відкрийте домен, який потрібно виправити.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Вкажіть Document Root: :path',
                ],
                5 => [
                    't' => 'Зберегти',
                    'd' => 'Збережіть налаштування домену.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Відкрити конфіг Apache',
                    'd' => 'Відредагуйте віртуальний хост (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Знайти DocumentRoot',
                    'd' => 'Знайдіть DocumentRoot і Directory для цього сайту.',
                ],
                3 => [
                    't' => 'Шлях на public',
                    'd' => 'DocumentRoot має бути: :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Якщо використовуєте .htaccess, встановіть AllowOverride All для Directory.',
                ],
                5 => [
                    't' => 'Перезапустити Apache',
                    'd' => 'Перезапустіть або перезавантажте Apache.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт у браузері.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Відкрити конфіг nginx',
                    'd' => 'Відредагуйте server-блок цього сайту.',
                ],
                2 => [
                    't' => 'Знайти root',
                    'd' => 'Знайдіть директиву root.',
                ],
                3 => [
                    't' => 'Вказати root на public',
                    'd' => 'root :path;',
                ],
                4 => [
                    't' => 'Розташування PHP',
                    'd' => 'Нехай fastcgi SCRIPT_FILENAME вказує на index.php у public.',
                ],
                5 => [
                    't' => 'Перезавантажити nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Відкрити IIS Manager',
                    'd' => 'Запустіть Диспетчер служб IIS.',
                ],
                2 => [
                    't' => 'Вибрати сайт',
                    'd' => 'Оберіть ваш сайт у розділі Sites.',
                ],
                3 => [
                    't' => 'Основні параметри',
                    'd' => 'Відкрийте Основні параметри → Фізичний шлях.',
                ],
                4 => [
                    't' => 'Вказати фізичний шлях',
                    'd' => 'Вкажіть: :path',
                ],
                5 => [
                    't' => 'Застосувати',
                    'd' => 'Збережіть і за потреби виконайте iisreset.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Відкрити Laragon',
                    'd' => 'Відкрийте меню Laragon у треї.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Apache/Nginx → sites або меню проєкту.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Вкажіть папку public.',
                ],
                4 => [
                    't' => 'Шлях',
                    'd' => 'Використайте :path',
                ],
                5 => [
                    't' => 'Перезапустити служби',
                    'd' => 'Перезапустіть Apache/Nginx у Laragon.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Відкрийте URL сайту ще раз.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Відкрити OpenServer',
                    'd' => 'Відкрийте панель керування Open Server.',
                ],
                2 => [
                    't' => 'Домени',
                    'd' => 'Відкрийте налаштування домену для цього проєкту.',
                ],
                3 => [
                    't' => 'Коренева папка',
                    'd' => 'Вкажіть кореневу папку сайту.',
                ],
                4 => [
                    't' => 'Використайте public',
                    'd' => 'Коренем має бути :path',
                ],
                5 => [
                    't' => 'Зберегти й перезапустити',
                    'd' => 'Збережіть і перезапустіть модулі сервера.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Конфіг XAMPP',
                    'd' => 'Відкрийте httpd-vhosts.conf (або скористайтеся інтерфейсом vhost).',
                ],
                2 => [
                    't' => 'Знайдіть VirtualHost',
                    'd' => 'Знайдіть VirtualHost для цього сайту.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Вкажіть DocumentRoot :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Встановіть AllowOverride All усередині Directory.',
                ],
                5 => [
                    't' => 'Перезапустити Apache',
                    'd' => 'Перезапустіть Apache з панелі керування XAMPP.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Оновіть сайт.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Compose / конфіг',
                    'd' => 'Знайдіть, де задано document root веб-сервера.',
                ],
                2 => [
                    't' => 'Вказати на public',
                    'd' => 'Змонтуйте або задайте корінь на папку public.',
                ],
                3 => [
                    't' => 'Шлях',
                    'd' => 'Усередині контейнера це зазвичай /var/www/html/public або :path',
                ],
                4 => [
                    't' => 'Пересоздати контейнер',
                    'd' => 'Пересоздайте контейнер, щоб зміни застосувались.',
                ],
                5 => [
                    't' => 'Логи',
                    'd' => 'Переконайтеся, що nginx/apache запускається без помилок.',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Відкрийте URL сайту.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Термінал',
                    'd' => 'Перейдіть (cd) у папку проєкту, де лежить цей index.php.',
                ],
                2 => [
                    't' => 'Команда з -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Не корінь проєкту',
                    'd' => 'Без -t public ви побачите цю сторінку з помилкою.',
                ],
                4 => [
                    't' => 'Необов\'язковий router.php',
                    'd' => 'За потреби: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Відкрити URL',
                    'd' => 'Відкрийте http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Перевірити',
                    'd' => 'Сторінка налаштування не має з\'являтися.',
                ],
            ],
        ],
    ],
];
