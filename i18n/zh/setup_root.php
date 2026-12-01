<?php

return [
    'meta' => [
        'title' => '网站从错误的文件夹打开',
        'html_lang' => 'zh',
    ],
    'lang' => [
        'label' => '语言',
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
        'exists' => ':label 已存在，已保持原样。',
        'no_dir' => '目录缺失：:dir',
        'not_writable' => '无写入权限：:dir',
        'write_failed' => '写入 :label 失败',
        'created' => ':label 已创建',
        'runtime_partial' => '部分目录处理失败：:list',
        'runtime_detail' => '已创建：:created，已修复：:fixed',
        'runtime_ok_skip' => '所有运行时目录均已存在且可写',
        'runtime_created' => '已创建：:list',
        'runtime_perms' => '权限：:list',
        'no_fixes' => '未选择任何操作。',
        'unknown_fix' => '未知修复项：:id',
        'not_implemented' => '未实现',
        'skip_suffix' => '（已跳过）',
        'ok_suffix' => ':id：正常',
        'skip_id' => ':id：已跳过',
        'err_id' => ':id：错误',
    ],
    'ui' => [
        'h1' => '网站从错误的文件夹打开',
        'lead' => 'Web 服务器提供的是项目根目录，应改为提供 public 文件夹。',
        'root_label' => '网站根目录',
        'now' => '服务器现在提供',
        'copy' => '复制',
        'check_root_w' => '项目根目录可写',
        'check_public_w' => 'public/ 可写',
        'check_htaccess' => '.htaccess 已指向 public/',
        'universal_btn' => '从此处运行网站',
        'universal_d' => '网站可立即启动，无需修改服务器设置。封闭的文件夹保持封闭。不过，之后将 public 设为网站根目录仍是更好的选择。此页面保留在 ?flute_setup=1。',
        'universal_unsafe' => '此服务器会将 storage 文件夹中的文件提供给任何请求者。如果网站从此处运行，日志和备份可能被下载。请将 public 文件夹设为网站根目录。',
        'bridge_done' => '完成。正在打开网站…',
        'bridge_no_app' => '应用尚未安装：缺少 vendor 或 public/index.php。请先运行 composer install。',
        'fix_btn' => '自动修复',
        'fix_d' => 'Flute 会在项目文件夹中创建缺失的文件。不会覆盖已有文件。',
        'restart_d' => '按 Ctrl+C 停止服务器，然后使用 public 文件夹重新启动。',
        'check_again' => '重新检查',
        'tools_title' => '创建辅助文件',
        'tools_sub' => '文件将放入项目文件夹。不会覆盖已有文件，也不会更改服务器设置。',
        'tools_none' => '无需创建：文件已存在或文件夹不可写。',
        'apply_selected' => '创建所选文件',
        'already' => '已存在',
        'no_perms' => '无写入权限',
        'select_one' => '请至少选择一个文件。',
        'applying' => '处理中…',
        'reloading' => '正在重新加载…',
        'request_fail' => '请求失败，请重试。',
        'done' => '完成。',
        'error' => '出了点问题。',
        'warn_htaccess' => '项目根目录中的 .htaccess 已指向 public，但服务器忽略了它。请启用 mod_rewrite 和 AllowOverride All，或将 public 设为站点根目录。',
        'warn_ext' => '缺少 PHP 扩展：:list。请在主机面板或 php.ini 中启用它们。',
        'guide_over' => '如何更改站点根目录',
        'guide_change' => '其他服务器',
        'guide_pick' => '选择服务器',
        'guide_general' => '任意服务器',
        'g_open' => '在面板中打开站点设置',
        'g_field' => '将此路径填入 :field',
        'g_save' => '保存后点击“再次检查”',
        'g_file' => '打开服务器设置',
        'g_code' => '将 public 文件夹设为根目录',
        'g_restart' => '重启服务器',
        'g_cli_stop' => '按 Ctrl+C 停止服务器',
        'g_cli_run' => '以 public 文件夹启动',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '项目根目录中的 .htaccess',
            'desc' => '适用于 Apache 和 LiteSpeed：将请求转发到 public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => '适用于 IIS：将请求转发到 public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'public 内的地址规则',
        ],
        'runtime_dirs' => [
            'label' => '工作文件夹',
            'desc' => 'storage 和 public/uploads，需可写',
        ],
        'nginx_snippet' => [
            'label' => 'Nginx 配置示例',
            'desc' => 'flute.nginx.conf.example 文件。它不会自动生效',
        ],
        'caddy_snippet' => [
            'label' => 'Caddyfile 示例',
            'desc' => 'flute.Caddyfile.example 文件。它不会自动生效',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => '当无法设置 public 文件夹时用于 php -S',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => '最常见；支持 .htaccess',
            'restart' => '从 :stack 面板重启 Apache',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf 或 sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server，IIS 管理器',
            'file' => 'IIS 管理器 → 站点 → 基本设置 → 物理路径',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin 控制台 / OpenLiteSpeed',
            'file' => 'WebAdmin → 虚拟主机 → 常规 → 文档根目录',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP 内置服务器',
            'desc' => '用于本地开发的 php -S',
            'file' => '启动命令（在项目根目录的终端中）',
            'restart' => '停止服务器（Ctrl+C），然后用 -t public 重新启动',
        ],
        'unknown' => [
            'label' => '其他',
            'desc' => '未知或不在列表中',
            'file' => '你的 Web 服务器配置（虚拟主机）',
            'code' => '将虚拟主机根目录设置为：
:path',
            'restart' => '保存配置后重启 Web 服务器',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker：在 compose 中将 Web 服务器指向 /public 并重新构建容器。',
        'openserver' => 'Open Server：域名 → 根目录 → 设置为 …/public（不是 CMS 根目录）。',
        'laragon' => 'Laragon：菜单 → Apache/Nginx → 站点 → 文档根目录 → …/public',
        'xampp' => 'XAMPP：httpd-vhosts.conf → DocumentRoot 指向 …/public + AllowOverride All',
        'wamp' => 'Wamp：虚拟主机 → 文档根目录 → …/public',
        'mamp' => 'MAMP：主机 → 文档根目录 → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => '与 Laravel 类似：Web 服务器只能提供 public 文件夹，而不是项目根目录。',
            1 => '在面板中通常只需更改文档根目录；很少需要手动编辑 nginx/apache。',
            2 => '更改根目录后，保存站点。面板会自行重建服务器设置。',
        ],
        'php_value' => ':php+（如果可用，首选 8.3）',
        'generic_name' => '主机面板',
        'generic_hint' => '在站点面板中将文档根目录 / 根目录更改为 :path',
        'generic_crumbs' => [
            0 => '站点',
            1 => '你的域名',
            2 => '设置',
        ],
        'generic_root' => '文档根目录（根目录）',
        'generic_php' => 'PHP 版本',
        'generic_ext' => 'PHP 扩展',
        'generic_notes' => [
            0 => '查找类似文档根目录、网站目录、运行目录、公共路径的字段。',
            1 => '该值必须以 /public 结尾。',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL：站点 → 站点 → 设置 → 站点目录 → 子目录 → public',
            'crumbs' => [
                0 => '站点',
                1 => '你的域名',
                2 => '设置',
                3 => '站点目录',
            ],
            'root_label' => '子目录',
            'php_label' => 'PHP → 站点版本',
            'ext_label' => 'PHP → 扩展',
            'notes' => [
                0 => '站点 → 设置 →“站点目录”选项卡：将“子目录”设置为 public。',
                1 => '站点 → 设置 →“后端（PHP、反向代理等）”选项卡：PHP-FPM 处理器和版本 ≥ :php。',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk：网站与域名 → 域名 → 托管设置 → 文档根目录 → :path',
            'crumbs' => [
                0 => '网站与域名',
                1 => '域名',
                2 => '托管与 DNS',
                3 => '托管设置',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本',
            'ext_label' => 'PHP 设置 / 扩展',
            'notes' => [
                0 => '托管设置 → 文档根目录：选择 public 文件夹（或输入 …/public）。',
                1 => 'PHP：“由 nginx 提供服务的 FPM 应用程序”（或 Apache+FPM）且版本 ≥ :php。',
                2 => '不要将 open_basedir 设置得过于严格，以免切断 storage/ 和 vendor/。',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel：域名 → 域名 → 文档根目录 → :path',
            'crumbs' => [
                0 => '域名',
                1 => '你的域名 / 子域名',
                2 => '文档根目录',
            ],
            'root_label' => '文档根目录',
            'php_label' => '选择 PHP 版本（MultiPHP / CloudLinux 选择器）',
            'ext_label' => '选择 PHP 版本中的扩展',
            'notes' => [
                0 => '域名 → 文档根目录旁的铅笔图标 → 设置 …/public（不是 public_html 中的 CMS 根目录）。',
                1 => '如果主域名无法更改根目录，请将 CMS 放在 public_html 之上，并将 public_html 映射为 public，或使用文档根目录为 …/public 的子域名。',
                2 => '选择 PHP 版本 → 扩展：启用所需模块；避免使用旧版 PHP 7。',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin：域名设置 → 文档根目录 → :path',
            'crumbs' => [
                0 => '账户管理器',
                1 => '域名设置',
                2 => '域名',
            ],
            'root_label' => '文档根目录 / public_html 路径',
            'php_label' => 'PHP 版本选择器',
            'ext_label' => 'PHP 扩展（CustomBuild / PHP 设置）',
            'notes' => [
                0 => '最好创建一个文档根目录已在 …/public 的域名/子域名。',
                1 => '在 PHP 设置中使用 PHP-FPM + 版本 ≥ :php。',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager：WWW → WWW 域名 → 目录 → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'WWW 域名',
                2 => '域名',
                3 => '编辑',
            ],
            'root_label' => '主目录 / 目录',
            'php_label' => 'PHP 版本 / 模式（PHP-FPM）',
            'ext_label' => 'PHP 设置 → 模块',
            'notes' => [
                0 => '参照 ISPmanager 的 Laravel 指南：站点目录 = public，PHP 模式 = PHP-FPM（Nginx + PHP-FPM）。',
                1 => '创建域名时，直接将 …/public 设为主目录。',
                2 => '如需使用 Composer/CLI，请在项目根目录（public 的上一级）中运行。',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP：Web → 编辑 → 自定义文档根目录 → :path',
            'crumbs' => [
                0 => 'Web',
                1 => '域名',
                2 => '编辑',
            ],
            'root_label' => '自定义文档根目录 / 文档根目录',
            'php_label' => '后端模板 / PHP 版本',
            'ext_label' => 'PHP 模块',
            'notes' => [
                0 => '编辑域名 → 启用自定义文档根目录 → 目录 = public（或完整路径 …/public）。',
                1 => '后端：PHP-FPM ≥ :php。',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP：Web → 编辑域名 → 文档根目录 → :path',
            'crumbs' => [
                0 => 'Web',
                1 => '域名',
                2 => '编辑',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本 / 模板',
            'ext_label' => 'PHP 模块',
            'notes' => [
                0 => '将文档根目录设为 …/public 并保存。服务器设置会自动更新。',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel：网站 → 设置 → 运行目录 / 站点目录 → public',
            'crumbs' => [
                0 => '网站',
                1 => '设置',
                2 => '站点目录',
            ],
            'root_label' => '网站目录 + 运行目录',
            'php_label' => 'PHP 版本',
            'ext_label' => '应用商店 / PHP 扩展',
            'notes' => [
                0 => '网站目录 = CMS 根目录；运行目录 = /public（aaPanel 中典型的 Laravel 模式）。',
                1 => '或将网站目录直接设为 …/public。',
                2 => '软件商店 → PHP → 安装扩展：intl、fileinfo、pdo、zip、gmp、bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel：网站 → 管理 → 更改根目录 → :path',
            'crumbs' => [
                0 => '网站',
                1 => '网站列表',
                2 => '管理',
                3 => '重写 / 路径',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本（选择 PHP）',
            'ext_label' => 'PHP 扩展（LiteSpeed / lsphp）',
            'notes' => [
                0 => '管理 → 将文档根目录更改为 …/public。',
                1 => '选择 PHP → lsphp ≥ :php。',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel：站点 → 根目录 → :path',
            'crumbs' => [
                0 => '站点',
                1 => '站点',
                2 => '设置',
            ],
            'root_label' => '根目录',
            'php_label' => 'PHP 版本',
            'ext_label' => 'PHP 扩展',
            'notes' => [
                0 => '根目录 = …/public（CloudPanel 会生成 vhost）。',
                1 => 'PHP 版本 ≥ :php，并在站点设置中启用所需扩展。',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig：站点 → 网站 → 文档根目录 → :path',
            'crumbs' => [
                0 => '站点',
                1 => '网站',
                2 => '选项 / 基础',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本 / PHP-FPM',
            'ext_label' => 'PHP 设置',
            'notes' => [
                0 => '文档根目录 → …/public，启用 PHP-FPM。无需编辑配置文件。',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP：域名 → 文档根目录 → :path',
            'crumbs' => [
                0 => '域名',
                1 => '域名列表',
                2 => '编辑',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 选择器',
            'ext_label' => 'PHP 模块',
            'notes' => [
                0 => '文档根目录 → …/public，PHP 选择器 ≥ :php。',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin：配置网站 → 文档根目录 → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => '服务',
                2 => '配置网站',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本 / 执行模式',
            'ext_label' => 'PHP 配置',
            'notes' => [
                0 => '配置网站 → 文档根目录 = …/public；PHP-FPM 模式。',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud：Web 应用 → 公共路径 → public',
            'crumbs' => [
                0 => 'Web 应用',
                1 => 'app',
                2 => '设置',
            ],
            'root_label' => '公共路径',
            'php_label' => 'PHP 版本',
            'ext_label' => 'PHP 扩展',
            'notes' => [
                0 => '与 RunCloud 上的 Laravel 类似：应用根目录 = CMS 根目录，公共路径 = public。',
                1 => '请勿在未设置公共路径的情况下将文档根目录保留在仓库根目录。',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot：应用 → 公共文件夹 → public',
            'crumbs' => [
                0 => '应用',
                1 => 'app',
                2 => '设置',
            ],
            'root_label' => '应用根目录 / 公共文件夹',
            'php_label' => 'PHP 版本',
            'ext_label' => 'PHP 扩展',
            'notes' => [
                0 => '公共文件夹 = public（Laravel 风格应用的标准配置）。',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor：域名 → 文档根目录 → :path',
            'crumbs' => [
                0 => '域名',
                1 => 'domain',
                2 => '设置',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 配置',
            'ext_label' => 'PHP 扩展',
            'notes' => [
                0 => '文档根目录 = …/public。',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP：WWW → 文档根目录 → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domain',
                2 => '设置',
            ],
            'root_label' => '文档根目录',
            'php_label' => 'PHP 版本',
            'ext_label' => 'PHP 模块',
            'notes' => [
                0 => '文档根目录 = …/public，PHP ≥ :php。',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => '帮助',
        'nav_check' => '服务器检查',
        'nav_diag' => '诊断',
        'nav_docs' => '文档',
        'nav_community' => '社区',
        'nav_support' => '联系支持',
        'help_title' => '需要帮助？',
        'help_text' => '如果本指南未能帮到您，请联系技术支持。',
        'help_btn' => '联系技术支持',
        'crumb_docs' => '文档',
        'crumb_root' => '文档根目录',
        'tag_shared' => '共享主机',
        'tag_vhost' => '虚拟主机',
        'tag_windows' => 'Windows 服务器',
        'tag_local' => '本地开发',
        'tag_container' => '容器',
        'qa_title' => '快捷操作',
        'qa_fix' => '自动修复',
        'qa_fix_d' => 'Flute 将尝试在项目中创建辅助文件',
        'qa_guide' => '分步指南',
        'qa_guide_d' => '带截图的详细步骤',
        'qa_copy' => '复制消息',
        'qa_copy_d' => '供主机支持 / 技术团队使用',
        'pick_title' => '选择您的服务器类型',
        'pick_sub' => '指南将匹配您使用的面板或技术栈。',
        'pick_hint' => '不确定选哪个？',
        'pick_auto' => '自动检测',
        'checklist_title' => '文档根目录检查清单',
        'checklist_sub' => '请按顺序完成步骤。约需 2–3 分钟。',
        'checklist_note' => '保存更改后，服务器可能需要几秒钟才能生效。',
        'status_done' => '已完成',
        'status_fail' => '需要处理',
        'status_progress' => '进行中',
        'status_wait' => '等待中',
        'back_hub' => '所有服务器',
        'step_n' => '第 :n 步，共 :total 步',
        'finish' => '完成并检查站点',
        'tip_path' => '路径必须以 public 结尾：',
        'php_hint' => '8.2+',
        'shot_login_title' => '登录 :panel',
        'shot_root_title' => '将文档根目录设置为 public',
        'shot_save_title' => '保存更改',
        'shot_save_d' => '点击保存并等待几秒钟。',
        'shot_check_title' => '打开您的网站',
        'shot_check_d' => '如果文档根目录正确，此设置页面应会消失。',
        'check' => [
            1 => [
                't' => '检测服务器',
                'd' => '已检测到服务器类型',
            ],
            2 => [
                't' => '获取路径',
                'd' => 'public 路径已准备好复制',
            ],
            3 => [
                't' => '打开主机面板',
                'd' => '登录并打开站点设置',
            ],
            4 => [
                't' => '更改文档根目录',
                'd' => '将其指向 public 文件夹',
            ],
            5 => [
                't' => '保存更改',
                'd' => '在面板中点击保存',
            ],
            6 => [
                't' => '验证站点',
                'd' => '重新加载并确认站点正常工作',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => '登录面板',
                    'd' => '在浏览器中打开您的托管控制面板。',
                ],
                2 => [
                    't' => '打开域名 / 站点',
                    'd' => '找到列出您的网站或域名的部分。',
                ],
                3 => [
                    't' => '打开域名',
                    'd' => '选择域名并点击管理 / 编辑 / 设置。',
                ],
                4 => [
                    't' => '更改文档根目录',
                    'd' => '将根文件夹设置为 :path',
                ],
                5 => [
                    't' => '保存更改',
                    'd' => '点击保存，稍等几秒。',
                ],
                6 => [
                    't' => '检查站点',
                    'd' => '返回此处并点击“再次检查”。此页面应会消失。',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => '登录 cPanel',
                    'd' => '从主机服务商处打开 cPanel 控制面板。',
                ],
                2 => [
                    't' => '进入“域名”',
                    'd' => '找到“域名”（或“附加域名 / 子域名”）。',
                ],
                3 => [
                    't' => '打开域名',
                    'd' => '在列表中，点击你的域名旁的“管理”。',
                ],
                4 => [
                    't' => '更改文档根目录',
                    'd' => '将文档根目录设置为 :path（必须以 public 结尾）。',
                ],
                5 => [
                    't' => '保存',
                    'd' => '保存域名设置。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。此错误页面应已消失。',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => '登录 ISPmanager',
                    'd' => '在浏览器中打开 ISPmanager。',
                ],
                2 => [
                    't' => 'WWW → WWW 域名',
                    'd' => '打开网站列表。',
                ],
                3 => [
                    't' => '编辑域名',
                    'd' => '选择该域名并打开设置。',
                ],
                4 => [
                    't' => '主目录',
                    'd' => '将站点目录设置为 :path',
                ],
                5 => [
                    't' => '保存',
                    'd' => '保存并应用更改。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点并确认其正常工作。',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => '登录 Plesk',
                    'd' => '打开 Plesk 面板。',
                ],
                2 => [
                    't' => '网站与域名',
                    'd' => '打开域名列表。',
                ],
                3 => [
                    't' => '主机设置',
                    'd' => '打开该域名的主机设置。',
                ],
                4 => [
                    't' => '文档根目录',
                    'd' => '将文档根目录设置为 :path',
                ],
                5 => [
                    't' => '应用 / 确定',
                    'd' => '保存主机设置。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => '登录 FASTPANEL',
                    'd' => '在浏览器中打开 FASTPANEL。',
                ],
                2 => [
                    't' => '站点',
                    'd' => '打开站点列表。',
                ],
                3 => [
                    't' => '站点设置',
                    'd' => '打开该站点的“设置 → 基本”。',
                ],
                4 => [
                    't' => '文档根目录',
                    'd' => '将“文档根目录 / Корневая директория”设置为 :path',
                ],
                5 => [
                    't' => '保存',
                    'd' => '保存站点设置。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => '登录 DirectAdmin',
                    'd' => '打开 DirectAdmin。',
                ],
                2 => [
                    't' => '域名设置',
                    'd' => '打开“账户管理 → 域名设置”。',
                ],
                3 => [
                    't' => '选择域名',
                    'd' => '打开你要修复的域名。',
                ],
                4 => [
                    't' => '文档根目录',
                    'd' => '将文档根目录指向 :path',
                ],
                5 => [
                    't' => '保存',
                    'd' => '保存域名设置。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'apache' => [
                1 => [
                    't' => '打开 Apache 配置',
                    'd' => '编辑虚拟主机（httpd.conf / sites-available）。',
                ],
                2 => [
                    't' => '找到 DocumentRoot',
                    'd' => '定位此站点的 DocumentRoot 和 Directory。',
                ],
                3 => [
                    't' => '将路径设置为 public',
                    'd' => 'DocumentRoot 必须为 :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => '如果使用 .htaccess，请为该 Directory 设置 AllowOverride All。',
                ],
                5 => [
                    't' => '重启 Apache',
                    'd' => '重启或重新加载 Apache。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '在浏览器中重新加载站点。',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => '打开 nginx 配置',
                    'd' => '编辑此站点的 server 块。',
                ],
                2 => [
                    't' => '找到 root',
                    'd' => '定位 root 指令。',
                ],
                3 => [
                    't' => '将 root 设置为 public',
                    'd' => 'root 必须为 :path',
                ],
                4 => [
                    't' => 'PHP 位置',
                    'd' => '保持 fastcgi SCRIPT_FILENAME 指向 public 目录下的 index.php。',
                ],
                5 => [
                    't' => '重新加载 nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'iis' => [
                1 => [
                    't' => '打开 IIS 管理器',
                    'd' => '启动 Internet Information Services 管理器。',
                ],
                2 => [
                    't' => '选择站点',
                    'd' => '在“站点”下选择你的网站。',
                ],
                3 => [
                    't' => '基本设置',
                    'd' => '打开“基本设置”→“物理路径”。',
                ],
                4 => [
                    't' => '设置物理路径',
                    'd' => '将其指向 :path',
                ],
                5 => [
                    't' => '应用',
                    'd' => '保存，如有需要请运行 iisreset。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => '打开 Laragon',
                    'd' => '打开 Laragon 托盘菜单应用。',
                ],
                2 => [
                    't' => '站点 / 菜单',
                    'd' => '打开 Apache/Nginx → sites 或项目菜单。',
                ],
                3 => [
                    't' => '文档根目录',
                    'd' => '将文档根目录设置为 public 文件夹。',
                ],
                4 => [
                    't' => '路径',
                    'd' => '使用 :path',
                ],
                5 => [
                    't' => '重新加载服务',
                    'd' => '从 Laragon 重新加载 Apache/Nginx。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '再次打开站点 URL。',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => '打开 OpenServer',
                    'd' => '打开 Open Server 控制面板。',
                ],
                2 => [
                    't' => '域名',
                    'd' => '打开此项目的域名设置。',
                ],
                3 => [
                    't' => '根文件夹',
                    'd' => '设置站点根文件夹。',
                ],
                4 => [
                    't' => '使用 public',
                    'd' => '根目录必须为 :path',
                ],
                5 => [
                    't' => '保存并重启',
                    'd' => '保存并重启服务器模块。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => '打开 XAMPP 配置',
                    'd' => '编辑 httpd-vhosts.conf（或使用虚拟主机管理界面）。',
                ],
                2 => [
                    't' => '找到虚拟主机',
                    'd' => '找到此站点的 VirtualHost。',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => '将 DocumentRoot 设置为 :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => '在 Directory 中设置 AllowOverride All。',
                ],
                5 => [
                    't' => '重启 Apache',
                    'd' => '从 XAMPP 控制面板重启 Apache。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '重新加载站点。',
                ],
            ],
            'docker' => [
                1 => [
                    't' => '打开 compose / 镜像配置',
                    'd' => '找到 Web 服务器文档根目录的设置位置。',
                ],
                2 => [
                    't' => '指向 public',
                    'd' => '将根目录挂载或设置为 public 目录。',
                ],
                3 => [
                    't' => '路径',
                    'd' => '在容器内通常是 /var/www/html/public 或 :path',
                ],
                4 => [
                    't' => '重新构建 / 重新创建',
                    'd' => '重新创建容器以使更改生效。',
                ],
                5 => [
                    't' => '检查日志',
                    'd' => '确保 nginx/apache 启动时没有错误。',
                ],
                6 => [
                    't' => '验证',
                    'd' => '打开站点 URL。',
                ],
            ],
            'php' => [
                1 => [
                    't' => '打开终端',
                    'd' => 'cd 进入项目文件夹（即此 index.php 所在位置）。',
                ],
                2 => [
                    't' => '使用 -t public 运行',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => '不要以项目根目录作为服务目录',
                    'd' => '如果不加 -t public，你将看到此错误页面。',
                ],
                4 => [
                    't' => '可选路由',
                    'd' => '如有需要：php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => '打开 URL',
                    'd' => '访问 http://127.0.0.1:8080',
                ],
                6 => [
                    't' => '验证',
                    'd' => '此设置页面不应再出现。',
                ],
            ],
        ],
    ],
];
