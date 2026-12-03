<?php

return [
    'meta' => [
        'title' => 'Сайт открыт не из той папки',
        'html_lang' => 'ru',
    ],
    'lang' => [
        'label' => 'Язык',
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
        'exists' => ':label уже есть, файл не тронут.',
        'no_dir' => 'Нет каталога: :dir',
        'not_writable' => 'Нет прав на запись: :dir',
        'write_failed' => 'Не удалось записать :label',
        'created' => ':label создан',
        'runtime_partial' => 'Часть каталогов не готова: :list',
        'runtime_detail' => 'создано: :created, исправлено: :fixed',
        'runtime_ok_skip' => 'Все runtime-каталоги уже на месте и доступны для записи',
        'runtime_created' => 'создано: :list',
        'runtime_perms' => 'права: :list',
        'no_fixes' => 'Не выбрано ни одного действия.',
        'unknown_fix' => 'Неизвестный fix: :id',
        'not_implemented' => 'Не реализовано',
        'skip_suffix' => ' (пропуск)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: пропуск',
        'err_id' => ':id: ошибка',
    ],
    'ui' => [
        'h1' => 'Сайт открыт не из той папки',
        'lead' => 'Веб-сервер отдаёт корень проекта, а должен отдавать папку public.',
        'root_label' => 'Корень сайта',
        'now' => 'Сейчас сервер отдаёт',
        'copy' => 'Копировать',
        'check_root_w' => 'корень доступен для записи',
        'check_public_w' => 'public/ доступен для записи',
        'check_htaccess' => '.htaccess ведёт в public/',
        'universal_btn' => 'Запустить сайт отсюда',
        'universal_d' => 'Сайт заработает сразу, настройки сервера менять не придётся. Закрытые папки останутся закрытыми. Позже всё же лучше указать public корнем сайта. Эта страница останется по адресу ?flute_setup=1.',
        'universal_unsafe' => 'Сервер отдаёт файлы из папки storage любому. Если запустить сайт отсюда, логи и резервные копии сможет скачать кто угодно. Укажите public корнем сайта.',
        'bridge_done' => 'Готово. Открываю сайт…',
        'bridge_no_app' => 'Приложение не установлено: нет vendor или public/index.php. Сначала выполните composer install.',
        'fix_btn' => 'Исправить автоматически',
        'fix_d' => 'Flute создаст недостающие файлы в папке проекта. Существующие файлы не перезаписываются.',
        'restart_d' => 'Остановите сервер через Ctrl+C и запустите его снова с папкой public.',
        'check_again' => 'Проверить снова',
        'tools_title' => 'Создать вспомогательные файлы',
        'tools_sub' => 'Файлы появятся в папке проекта. Существующие не перезаписываются, настройки сервера не меняются.',
        'tools_none' => 'Создавать нечего: файлы уже есть или в папку нельзя записывать.',
        'apply_selected' => 'Создать выбранные',
        'already' => 'уже есть',
        'no_perms' => 'нет прав на запись',
        'select_one' => 'Выберите хотя бы один файл.',
        'applying' => 'Выполняю…',
        'reloading' => 'Обновляю…',
        'request_fail' => 'Запрос не прошёл. Попробуйте ещё раз.',
        'done' => 'Готово.',
        'error' => 'Не получилось.',
        'warn_htaccess' => 'Файл .htaccess в корне проекта уже ведёт в public, но сервер его не учитывает. Включите mod_rewrite и AllowOverride All или укажите public корнем сайта.',
        'warn_ext' => 'Не хватает расширений PHP: :list. Включите их в панели хостинга или в php.ini.',
        'guide_over' => 'Как сменить корень сайта',
        'guide_change' => 'Другой сервер',
        'guide_pick' => 'Выбрать сервер',
        'guide_general' => 'Любой сервер',
        'g_open' => 'Откройте настройки сайта в панели',
        'g_field' => 'В поле :field укажите путь',
        'g_save' => 'Сохраните и нажмите «Проверить снова»',
        'g_file' => 'Откройте настройки сервера',
        'g_code' => 'Укажите папку public корнем',
        'g_restart' => 'Перезапустите сервер',
        'g_cli_stop' => 'Остановите сервер через Ctrl+C',
        'g_cli_run' => 'Запустите его с папкой public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess в корне проекта',
            'desc' => 'Для Apache и LiteSpeed: отправляет запросы в public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Для IIS: отправляет запросы в public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Правила адресов внутри public',
        ],
        'runtime_dirs' => [
            'label' => 'Рабочие папки',
            'desc' => 'storage и public/uploads с правом записи',
        ],
        'nginx_snippet' => [
            'label' => 'Пример настроек Nginx',
            'desc' => 'Файл flute.nginx.conf.example. Сам он не применяется',
        ],
        'caddy_snippet' => [
            'label' => 'Пример Caddyfile',
            'desc' => 'Файл flute.Caddyfile.example. Сам он не применяется',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Для запуска через php -S, когда папку public указать нельзя',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'Самый распространённый, поддерживает .htaccess',
            'restart' => 'Перезапустите Apache из панели :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf или sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, диспетчер служб IIS',
            'file' => 'Диспетчер IIS → Сайты → Основные настройки → Физический путь',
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
            'label' => 'PHP built-in',
            'desc' => 'php -S для локальной разработки',
            'file' => 'Команда запуска (терминал в корне проекта)',
            'restart' => 'Остановите сервер (Ctrl+C) и запустите снова с -t public',
        ],
        'unknown' => [
            'label' => 'Другой',
            'desc' => 'Не знаю или сервера нет в списке',
            'file' => 'Конфиг вашего веб-сервера (виртуальный хост)',
            'code' => 'Укажите в настройках виртуального хоста корень:
:path',
            'restart' => 'Перезапустите веб-сервер после сохранения конфига',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: в compose-файле направьте веб-сервер в /public и пересоберите контейнер.',
        'openserver' => 'Open Server: домен → корневая папка → укажите …/public (не корень CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot на …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Как у Laravel: веб-сервер должен смотреть только в папку public, а не в корень проекта.',
            1 => 'В панели обычно достаточно сменить корневую директорию; nginx/apache вручную править не нужно.',
            2 => 'После смены root сохраните сайт. Панель сама обновит настройки сервера.',
        ],
        'php_value' => ':php+ (лучше 8.3, если доступен)',
        'generic_name' => 'Панель хостинга',
        'generic_hint' => 'В панели сайта смените Document Root / корневую директорию на :path',
        'generic_crumbs' => [
            0 => 'Сайты',
            1 => 'ваш домен',
            2 => 'Настройки',
        ],
        'generic_root' => 'Document Root (корневая папка)',
        'generic_php' => 'Версия PHP',
        'generic_ext' => 'Расширения PHP',
        'generic_notes' => [
            0 => 'Ищите поле вроде Document Root, Website directory, Running directory, Public path.',
            1 => 'Значение должно заканчиваться на /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: сайты → сайт → Настройки → Директория сайта → Поддиректория → public',
            'crumbs' => [
                0 => 'Сайты',
                1 => 'ваш домен',
                2 => 'Настройки',
                3 => 'Директория сайта',
            ],
            'root_label' => 'Поддиректория',
            'php_label' => 'PHP → версия для сайта',
            'ext_label' => 'PHP → расширения (или «Дополнительные модули»)',
            'notes' => [
                0 => 'Сайт → Настройки → вкладка «Директория сайта»: поле «Поддиректория» = public.',
                1 => 'Сайт → Настройки → вкладка «Бэкенд (PHP, Обратный прокси и т.п.)»: обработчик PHP-FPM и версия ≥ :php.',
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
                0 => 'Hosting Settings → Document root: выберите папку public (или впишите путь …/public).',
                1 => 'PHP: «FPM application served by nginx» (или Apache+FPM) и версия ≥ :php.',
                2 => 'Не включайте «open_basedir» так, чтобы отрезать storage/ и vendor/.',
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
            'ext_label' => 'Extensions в Select PHP Version',
            'notes' => [
                0 => 'Domains → карандаш у Document Root → укажите …/public (не public_html с корнем CMS).',
                1 => 'Если primary domain нельзя сменить, залейте CMS выше public_html и сделайте public_html = public, либо используйте subdomain с Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: включите нужные модули, не «legacy PHP 7».',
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
                0 => 'Лучше создать домен/субдомен с Document Root сразу на …/public.',
                1 => 'PHP-FPM + версия ≥ :php в PHP Settings.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → WWW-домены → Каталог → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW-домены',
                2 => 'домен',
                3 => 'Изменить',
            ],
            'root_label' => 'Корневая директория / Каталог',
            'php_label' => 'Версия PHP / режим PHP (PHP-FPM)',
            'ext_label' => 'Настройки PHP → модули',
            'notes' => [
                0 => 'Как в гайдах Laravel для ISPmanager: корневая папка сайта = public, режим PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'При создании домена сразу укажите …/public в «Корневая директория».',
                2 => 'Composer/CLI при необходимости запускайте из корня проекта (на уровень выше public).',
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
                0 => 'Edit domain → включите Custom document root → Directory = public (или полный путь …/public).',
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
            'php_label' => 'PHP version / template',
            'ext_label' => 'PHP modules',
            'notes' => [
                0 => 'Document Root смените на …/public и сохраните. Настройки сервера обновятся сами.',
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
            'php_label' => 'PHP version',
            'ext_label' => 'App Store / PHP extensions',
            'notes' => [
                0 => 'Website directory = корень CMS; Running directory = /public (типичный Laravel-паттерн в aaPanel).',
                1 => 'Либо укажите Website directory сразу на …/public.',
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
                0 => 'Root Directory = …/public (CloudPanel создаёт vhost сам).',
                1 => 'PHP Version ≥ :php, нужные extensions в site settings.',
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
                0 => 'Document root на …/public, PHP-FPM включён. Конфиги трогать не нужно.',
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
                0 => 'Как для Laravel в RunCloud: Web Application root = корень CMS, Public Path = public.',
                1 => 'Не кладите сайт так, чтобы Document Root был корнем репозитория без public Path.',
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
                0 => 'Public folder = public (стандарт для Laravel-приложений).',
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
            'hint' => 'BrainyCP: WWW → Корневая директория → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'домен',
                2 => 'Параметры',
            ],
            'root_label' => 'Корневая директория',
            'php_label' => 'Версия PHP',
            'ext_label' => 'Модули PHP',
            'notes' => [
                0 => 'Корневая директория = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Помощь',
        'nav_check' => 'Проверка сервера',
        'nav_diag' => 'Диагностика',
        'nav_docs' => 'Документация',
        'nav_community' => 'Сообщество',
        'nav_support' => 'Связаться с поддержкой',
        'help_title' => 'Нужна помощь?',
        'help_text' => 'Если инструкция не помогла, обратитесь в поддержку.',
        'help_btn' => 'Написать в поддержку',
        'crumb_docs' => 'Документация',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Shared hosting',
        'tag_vhost' => 'Виртуальный хост',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Локальная разработка',
        'tag_container' => 'Контейнер',
        'qa_title' => 'Быстрые действия',
        'qa_fix' => 'Автоматически исправить',
        'qa_fix_d' => 'Flute попробует создать файлы-помощники в проекте',
        'qa_guide' => 'Пошаговая инструкция',
        'qa_guide_d' => 'Подробные шаги со скриншотами',
        'qa_copy' => 'Скопировать сообщение',
        'qa_copy_d' => 'Для хостинга или техподдержки',
        'pick_title' => 'Выберите тип сервера',
        'pick_sub' => 'Инструкция будет показана для вашего сервера.',
        'pick_hint' => 'Не знаете что выбрать?',
        'pick_auto' => 'Определить автоматически',
        'checklist_title' => 'Чек-лист настройки Document Root',
        'checklist_sub' => 'Выполните шаги по порядку. Это займёт 2–3 минуты.',
        'checklist_note' => 'После сохранения изменений может потребоваться несколько секунд для применения настроек на сервере.',
        'status_done' => 'Выполнено',
        'status_fail' => 'Требует внимания',
        'status_progress' => 'В процессе',
        'status_wait' => 'Ожидает',
        'back_hub' => 'Все серверы',
        'step_n' => 'Шаг :n из :total',
        'finish' => 'Готово, проверить сайт',
        'tip_path' => 'Путь должен заканчиваться на public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Войдите в :panel',
        'shot_root_title' => 'Укажите Document Root на public',
        'shot_save_title' => 'Сохраните изменения',
        'shot_save_d' => 'Нажмите Save и подождите несколько секунд.',
        'shot_check_title' => 'Откройте сайт',
        'shot_check_d' => 'Эта страница настройки должна исчезнуть, если Document Root верный.',
        'check' => [
            1 => [
                't' => 'Определение сервера',
                'd' => 'Тип сервера определён',
            ],
            2 => [
                't' => 'Получение пути',
                'd' => 'Путь к папке public скопирован',
            ],
            3 => [
                't' => 'Открыть панель хостинга',
                'd' => 'Войдите и откройте настройки сайта',
            ],
            4 => [
                't' => 'Изменить Document Root',
                'd' => 'Укажите путь к папке public',
            ],
            5 => [
                't' => 'Сохранить изменения',
                'd' => 'Нажмите Save',
            ],
            6 => [
                't' => 'Проверить сайт',
                'd' => 'Проверьте, что сайт работает',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Войти в панель',
                    'd' => 'Откройте панель хостинга в браузере.',
                ],
                2 => [
                    't' => 'Раздел Domains / Sites',
                    'd' => 'Найдите список сайтов или доменов.',
                ],
                3 => [
                    't' => 'Открыть нужный домен',
                    'd' => 'Выберите домен и нажмите Manage / Изменить.',
                ],
                4 => [
                    't' => 'Изменить Document Root',
                    'd' => 'Укажите корневую папку: :path',
                ],
                5 => [
                    't' => 'Сохранить изменения',
                    'd' => 'Нажмите Save и подождите.',
                ],
                6 => [
                    't' => 'Проверить сайт',
                    'd' => 'Вернитесь сюда и нажмите «Проверить снова».',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Войти в cPanel',
                    'd' => 'Откройте панель управления хостингом.',
                ],
                2 => [
                    't' => 'Перейти в раздел Domains',
                    'd' => 'Найдите раздел управления доменами.',
                ],
                3 => [
                    't' => 'Открыть нужный домен',
                    'd' => 'В списке нажмите Manage напротив домена.',
                ],
                4 => [
                    't' => 'Изменить Document Root',
                    'd' => 'Укажите путь: :path',
                ],
                5 => [
                    't' => 'Сохранить изменения',
                    'd' => 'Нажмите Save.',
                ],
                6 => [
                    't' => 'Проверить сайт',
                    'd' => 'Обновите сайт. Эта ошибка должна исчезнуть.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Войти в ISPmanager',
                    'd' => 'Откройте ISPmanager в браузере.',
                ],
                2 => [
                    't' => 'WWW → WWW-домены',
                    'd' => 'Откройте список сайтов.',
                ],
                3 => [
                    't' => 'Изменить домен',
                    'd' => 'Выберите домен и откройте настройки.',
                ],
                4 => [
                    't' => 'Корневая директория',
                    'd' => 'Укажите: :path',
                ],
                5 => [
                    't' => 'Сохранить',
                    'd' => 'Сохраните изменения.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Войти в Plesk',
                    'd' => 'Откройте панель Plesk.',
                ],
                2 => [
                    't' => 'Websites & Domains',
                    'd' => 'Откройте список доменов.',
                ],
                3 => [
                    't' => 'Hosting Settings',
                    'd' => 'Откройте Hosting Settings домена.',
                ],
                4 => [
                    't' => 'Document root',
                    'd' => 'Укажите: :path',
                ],
                5 => [
                    't' => 'Применить',
                    'd' => 'Сохраните настройки.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Войти в FASTPANEL',
                    'd' => 'Откройте FASTPANEL.',
                ],
                2 => [
                    't' => 'Сайты',
                    'd' => 'Откройте список сайтов.',
                ],
                3 => [
                    't' => 'Настройки сайта',
                    'd' => 'Настройки → Основные.',
                ],
                4 => [
                    't' => 'Корневая директория',
                    'd' => 'Укажите: :path',
                ],
                5 => [
                    't' => 'Сохранить',
                    'd' => 'Сохраните сайт.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Войти в DirectAdmin',
                    'd' => 'Откройте DirectAdmin.',
                ],
                2 => [
                    't' => 'Domain Setup',
                    'd' => 'Account Manager → Domain Setup.',
                ],
                3 => [
                    't' => 'Выбрать домен',
                    'd' => 'Откройте нужный домен.',
                ],
                4 => [
                    't' => 'Document Root',
                    'd' => 'Укажите: :path',
                ],
                5 => [
                    't' => 'Сохранить',
                    'd' => 'Сохраните настройки.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Открыть конфиг Apache',
                    'd' => 'httpd.conf / sites-available.',
                ],
                2 => [
                    't' => 'Найти DocumentRoot',
                    'd' => 'Блок VirtualHost этого сайта.',
                ],
                3 => [
                    't' => 'Путь на public',
                    'd' => 'DocumentRoot = :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All для Directory.',
                ],
                5 => [
                    't' => 'Перезапуск Apache',
                    'd' => 'Restart / reload Apache.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Открыть конфиг nginx',
                    'd' => 'server-блок сайта.',
                ],
                2 => [
                    't' => 'Найти root',
                    'd' => 'Директива root.',
                ],
                3 => [
                    't' => 'root на public',
                    'd' => 'root :path;',
                ],
                4 => [
                    't' => 'PHP location',
                    'd' => 'SCRIPT_FILENAME должен указывать на public/index.php.',
                ],
                5 => [
                    't' => 'Reload nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Открыть IIS Manager',
                    'd' => 'Диспетчер служб IIS.',
                ],
                2 => [
                    't' => 'Выбрать сайт',
                    'd' => 'Sites → ваш сайт.',
                ],
                3 => [
                    't' => 'Основные настройки',
                    'd' => 'Physical path.',
                ],
                4 => [
                    't' => 'Путь',
                    'd' => 'Укажите: :path',
                ],
                5 => [
                    't' => 'Применить',
                    'd' => 'Сохранить, при необходимости iisreset.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Открыть Laragon',
                    'd' => 'Меню Laragon в трее.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Apache/Nginx → sites.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Укажите папку public.',
                ],
                4 => [
                    't' => 'Путь',
                    'd' => ':path',
                ],
                5 => [
                    't' => 'Reload',
                    'd' => 'Перезапустите Apache/Nginx в Laragon.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Откройте URL сайта.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Открыть OpenServer',
                    'd' => 'Панель Open Server.',
                ],
                2 => [
                    't' => 'Домены',
                    'd' => 'Настройки домена проекта.',
                ],
                3 => [
                    't' => 'Корневая папка',
                    'd' => 'Укажите корень сайта.',
                ],
                4 => [
                    't' => 'public',
                    'd' => 'Должно быть: :path',
                ],
                5 => [
                    't' => 'Сохранить и перезапуск',
                    'd' => 'Сохраните и перезапустите модули.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Конфиг XAMPP',
                    'd' => 'httpd-vhosts.conf.',
                ],
                2 => [
                    't' => 'VirtualHost',
                    'd' => 'Найдите vhost сайта.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'DocumentRoot :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All.',
                ],
                5 => [
                    't' => 'Restart Apache',
                    'd' => 'Из панели XAMPP.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Обновите сайт.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Compose / конфиг',
                    'd' => 'Где задан document root веб-сервера.',
                ],
                2 => [
                    't' => 'На public',
                    'd' => 'root / mount на public.',
                ],
                3 => [
                    't' => 'Путь',
                    'd' => 'Часто /var/www/html/public или :path',
                ],
                4 => [
                    't' => 'Пересоздать контейнер',
                    'd' => 'Чтобы применить изменения.',
                ],
                5 => [
                    't' => 'Логи',
                    'd' => 'Убедитесь, что nginx/apache стартует без ошибок.',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Откройте URL.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Терминал',
                    'd' => 'cd в папку проекта (где этот index.php).',
                ],
                2 => [
                    't' => 'Команда с -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Не корень проекта',
                    'd' => 'Без -t public вы увидите эту ошибку.',
                ],
                4 => [
                    't' => 'Опционально router.php',
                    'd' => 'php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Открыть URL',
                    'd' => 'http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Проверить',
                    'd' => 'Страница настройки не должна появляться.',
                ],
            ],
        ],
    ],
];
