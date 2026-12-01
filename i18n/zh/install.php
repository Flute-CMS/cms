<?php

return [
    'locked' => '该站点已安装，但其配置已被覆盖。请从备份中恢复 config 文件夹。如需重新安装，请删除 storage/.installed 文件。',
    'title' => '安装 Flute',
    'error_back' => '返回安装',
    'requirements' => [
        'installed' => '已安装',
        'not_installed' => '未安装',
        'writable' => '可写入',
        'not_writable' => '不可写入',
    ],
    'common' => [
        'next' => '继续',
        'back' => '返回',
        'change' => '修改',
        'copy' => '复制',
        'language' => '安装语言',
        'checking' => '正在检查',
        'lost' => '服务器没有响应。请检查网络连接后重试。',
        'skip' => '跳过',
    ],
    'lang' => [
        'title' => '选择语言',
    ],
    'host' => [
        'title' => '网站放在哪里',
        'lead' => '我们会告诉您在自己的面板里该点哪里。',
        'detected' => '看起来您用的是 :panel。如果不是，请选择您的面板。',
        'own_hint' => '没有面板，通过 SSH 访问',
        'unsure' => '不确定？面板的链接在主机商发给您的邮件里。',
        'label' => '主机',
    ],
    'check' => [
        'extensions' => '扩展：:passed / :total',
        'folders' => '存放文件的文件夹',
        'title' => '服务器需要调整',
        'lead' => '已通过 :passed 项检查，共 :total 项。其余几项不解决，网站无法启动。',
        'again' => '重新检查',
        'still' => '还没有修好。如果您刚改过设置，请等一分钟：主机需要一点时间才会生效。',
        'guide' => '如何启用 PHP 扩展',
        'advice_title' => '服务器已就绪，还可以更快',
        'advice_lead' => '这些都不会影响安装。趁主机面板还开着，能改的先改掉，或者直接继续。',
        'advice_more' => '这些也值得修复，但不影响安装：',
        'advice_later' => '安装完成后，后台还会在线上站点检查压缩和缓存，并把这份清单保留在“系统信息”中。',
        'speed_guide' => '在哪里给网站提速',
        'ext' => [
            'title' => 'PHP 扩展“:name”未启用',
            'text' => '请在主机的 PHP 设置中启用它。',
        ],
        'php' => [
            'title' => '需要 PHP :name 或更高版本',
            'text' => '网站目前运行在 PHP :current 上。版本可以在主机的网站设置中更改。',
        ],
        'dir' => [
            'title' => '文件夹“:name”不可写入',
            'text' => '网站要把文件保存在这里。请把运行网站的用户设为这个文件夹的所有者。',
        ],
    ],
    'db' => [
        'title' => '连接数据库',
        'lead' => '网站把玩家、购买记录和设置都存在数据库里。在主机面板里创建一个数据库只需一分钟。',
        'kind' => '数据库类型',
        'name' => '数据库名称',
        'user' => '数据库用户',
        'password' => '数据库密码',
        'password_ph' => '粘贴密码，我们会自动检查',
        'owner_password' => '站长账户密码',
        'host' => '数据库服务器',
        'port' => '端口',
        'busy' => '正在检查连接',
        'saved' => '数据库已经连接好，不用再输入密码。',
        'guide' => '这些信息在哪里找',
        'guide_note' => '进不了面板？创建数据库后，主机商会把同样的信息通过邮件发给您。',
        'prefix_note' => '面板会在数据库名和用户名前面加上“:prefix”，请填写完整的名称。',
        'ok' => [
            'empty' => '已连接：:server，数据库是空的。',
            'used' => '已连接：:server。数据库里已经有表（:count 张），网站会在旁边添加自己的表。',
            'missing' => '已连接：:server。数据库“:database”还不存在，安装时会创建。',
        ],
        'err' => [
            'name' => '数据库名称只能包含英文字母、数字和下划线。',
            'name_empty' => '请输入数据库名称。',
            'user_empty' => '请输入数据库用户。',
            'host' => '数据库服务器地址里有多余的字符。通常填 localhost。',
            'port' => '端口是一个数字：MySQL 通常是 3306，PostgreSQL 通常是 5432。',
            'driver' => '服务器上没有启用 PHP 扩展“:driver”，没有它，网站无法连接这种数据库。',
            'denied' => '用户名或密码不对。请在主机面板的数据库部分核对一下。',
            'unreachable' => '数据库服务器没有响应。请检查地址和端口：最常见的是 localhost 和 3306。',
            'no_access' => '密码正确，但这个用户无权访问数据库“:database”。请在主机面板里给它授权。',
            'cannot_create' => '数据库“:database”不存在，这个用户也无权创建。请在主机面板里创建后重试。',
            'old' => ':server :current 版本太旧。需要 :required 或更高版本。',
            'taken' => '这个数据库里已经装了一个 Flute 网站。请换一个空数据库，或者删掉里面的旧表。',
            'unknown' => '无法连接数据库。请检查服务器地址、数据库名称、用户和密码。',
        ],
    ],
    'you' => [
        'title' => '您和您的网站',
        'lead' => '您将用这个账号以所有者身份登录。',
        'email' => '邮箱',
        'password' => '密码',
        'password_ph' => '至少 8 个字符',
        'generate' => '生成',
        'site' => '网站名称',
        'site_ph' => '例如：Arena Community',
        'login' => '登录名',
        'url' => '网站地址',
        'timezone' => '时区',
        'language' => '网站语言',
        'key_ok' => '密钥已保存。安装完成后站点将自动连接。',
        'key_bad' => '密钥无效。请从 flute-cms.com 账号里重新复制一次。',
        'preview' => '您的网站草图。它会随着您的回答逐步填好。',
        'owner' => '所有者',
        'err' => [
            'email' => '请检查邮箱：地址有误。',
            'login' => '登录名为 6 到 20 个字符，可以用英文字母、数字、点、连字符或下划线。',
            'password' => '密码至少要有 8 个字符。',
            'name' => '请输入网站名称，不超过 100 个字符。',
            'url' => '网站地址必须以 http:// 或 https:// 开头。',
            'timezone' => '无法识别时区。',
            'owner' => '站长账号已创建。请输入该账号的密码以继续安装。',
        ],
    ],
    'game' => [
        'title' => '您的社区玩什么游戏',
        'lead' => '我们会为这款游戏配好现成的外观和页面。以后可以再改。',
        'database' => '数据库',
        'owner' => '所有者',
        'install' => '安装',
        'welcome' => ':game 社区',
        'none' => '暂时没有现成的套装。网站会以空白状态安装，外观可以在 Studio 里设置。',
    ],
    'key' => [
        'title' => 'Flute 密钥',
        'lead' => 'flute-cms.com 账号里的密钥可以开启引擎更新和模块目录。这一步可以跳过，以后再在后台添加密钥。',
        'label' => '密钥',
        'mods_title' => '随网站一起安装什么',
        'mods_wait' => '输入密钥后，我们会显示可以马上安装的模块。',
        'mods_lead' => '勾选的模块会在站点安装完成后立即安装。',
        'mods_none' => '模块目录暂时无法访问。模块可以以后在后台安装。',
        'mods_later' => '密钥已连接。模块可在后台的“扩展”中安装。',
        'mods_recommended' => '为您的游戏推荐',
    ],
    'server' => [
        'title' => '添加游戏服务器',
        'lead' => '网站会显示它的状态、地图和玩家。这一步可以跳过，以后再添加服务器。',
        'address' => '服务器地址',
        'map' => '地图',
        'players' => '玩家',
        'card_wait' => '您的服务器会显示在这里',
        'online' => '服务器有响应：:name。',
        'offline' => '服务器没有响应。我们还是会把它加上，地址和端口可以在后台修改。',
        'bad' => '地址的格式类似 1.2.3.4:27015 或 play.example.com。',
    ],
    'steam' => [
        'title' => '通过 Steam 登录',
        'lead' => '玩家可以通过 Steam 登录网站，安装完成后您也可以马上绑定自己的账号。这需要一个 Steam Web API 密钥，它是免费的。这一步可以跳过。',
        'label' => 'Steam Web API 密钥',
        'get' => '在 Steam 网站上获取密钥',
        'domain' => '在“Domain Name”一栏填写 :host。',
        'ok' => '密钥格式正确。Steam 会在第一次登录时验证它。',
        'bad' => 'Steam 密钥是 32 个字符，由数字和字母 A 到 F 组成。',
    ],
    'cron' => [
        'title' => '开启后台任务',
        'lead' => '不开启的话，邮件和通知发不出去，更新装不上，需要延后处理的事情也不会发生：购买不会到期，数据导出不会执行。请在主机的计划任务里添加一个每分钟运行一次的任务。',
        'guide' => '在哪里添加任务',
        'waiting' => '正在等待第一次运行。通常不超过一分钟。',
        'ok' => '后台任务已在运行。',
        'later' => '您可以先继续，以后再开启，后台会提醒您。',
        'skip' => '稍后再做',
        'added' => '安装程序已经把任务添加到面板的计划任务里，您什么都不用做。它每分钟运行一次。',
    ],
    'connect' => [
        'via' => '通过 :panel',
        'manual' => '我自己来',
        'lead' => '安装程序会自动创建数据库并添加后台任务。为此需要您的面板登录信息。',
        'address' => '面板地址',
        'site' => '网站',
        'pick' => '面板里有多个网站。请选择您正在安装的那个，然后再点一次。',
        'no_sites' => '面板没有为这个登录显示任何网站。',
        'login' => '面板登录名',
        'secret' => '面板密码',
        'hint_hestia' => '需要面板管理员。也可以用访问密钥代替密码。',
        'hint_plesk' => '任何 Plesk 用户都可以创建数据库；只有服务器管理员才能添加任务和扩展。也可以用 API 密钥代替密码。',
        'guide' => '安装程序会做什么',
        'steps' => '创建数据库和它的用户，并设置高强度密码。
在计划任务里添加一个每分钟运行一次的任务。
自动把数据库信息填到这里，不用您复制。',
        'note' => '登录信息只使用一次，不会保存在任何地方。',
        'go' => '创建数据库',
        'busy' => '正在面板中创建数据库…',
        'made' => '已通过 :panel 创建数据库“:name”。',
        'made_cron' => '后台任务也已添加。',
        'ext_via' => '通过 :panel 启用',
        'ext_go' => '启用扩展',
        'ext_busy' => '面板正在安装扩展。通常不到一分钟，页面会自动刷新。',
        'ext_left' => '面板里没有这些扩展：:names。请按右侧的说明启用。',
        'err' => [
            'auth' => '面板没有接受登录名或密码。',
            'address' => '安装程序只能连接同一台服务器上的面板。请输入 127.0.0.1 加面板端口，例如 127.0.0.1:8888。',
            'unreachable' => '面板在这台服务器上没有响应。请自己完成这一步，说明在右侧。',
            'rights' => '面板不允许这个用户这样做。请以服务器管理员身份登录，或者自己完成这一步。',
            'limit' => '您在面板里的套餐已用完数据库或计划任务的额度。',
            'exists' => '已经有同名的数据库。请自己用另一个名称创建。',
            'twofa' => '面板要求输入登录验证码，安装程序无法这样登录。请自己完成这一步。',
            'hestia_blocked' => 'HestiaCP 不接受来自服务器本机的请求。请在服务器上以 root 身份运行：v-add-sys-api-ip 127.0.0.1，然后再点一次。',
            'hestia_off' => 'HestiaCP 里的 API 已关闭。请开启：“Server settings”、“System”、“API”。',
            'unknown' => '面板返回了错误。请自己完成这一步，说明在右侧。',
        ],
    ],
    'run' => [
        'title' => '正在安装',
        'lead' => '通常不到一分钟。如果中途被打断，重新打开这个页面即可，我们会从原处继续。',
        'database' => '正在连接数据库',
        'schema' => '正在准备数据库',
        'tables' => '正在创建表和角色',
        'account' => '正在创建您的账号和网站',
        'starter' => '正在准备页面和外观',
        'extras' => '正在添加服务器和 Steam 登录',
        'finish' => '正在检查一切是否正常',
        'failed' => '安装已停止',
        'retry' => '重试',
        'fix' => '修改填写的内容',
        'building' => '正在搭建网站。',
        'slow' => '仍在进行，已用时 :time。',
        'err' => [
            'unknown' => '没有这个安装步骤。',
            'order' => '要先完成上一步。请刷新页面。',
            'database' => '无法保存数据库连接。请检查 config 文件夹是否可写入。',
            'schema' => '无法准备数据库。详情记录在 storage/logs 中。请重试。',
            'tables' => '无法创建表。详情记录在 storage/logs 中。请重试。',
            'account' => '无法创建账号。详情记录在 storage/logs 中。请重试。',
            'starter' => '无法准备页面。',
            'extras' => '无法添加服务器和 Steam。可以以后在后台设置。',
            'finish' => '无法完成安装。详情记录在 storage/logs 中。',
            'no_owner' => '所有者账号没有权限。请回到“您和您的网站”重新创建。',
            'db_locked' => '站长账号已在此数据库中创建，现在无法更换数据库。',
            'db_lost' => '数据库没有响应。输入站长账户的密码即可连接另一个数据库。',
            'db_lost_old' => '数据库没有响应，而此安装没有可用于核对密码的站长记录。请在 config/database.php 中修正连接。',
        ],
    ],
    'done' => [
        'title' => '“:name”已安装',
        'ready' => '您的网站已就绪',
        'lead_in' => '您已经以所有者身份登录。',
        'lead_out' => '请用刚才填写的邮箱和密码在站点上登录，登录后即可打开后台。',
        'admin' => '打开后台',
        'draft' => '为 :game 准备的页面和外观已保存为草稿。打开编辑器，看一看，然后发布。',
        'studio' => '打开编辑器',
        'steam' => '绑定 Steam',
        'mods_run' => '正在安装模块，第 :at 个，共 :count 个：:name',
        'mods_ok' => '已安装模块：:count 个。',
        'mods_unbound' => '模块未安装：站点尚未连接到 Flute。请在后台的“扩展”中连接。',
        'mods_bad' => '未能安装：:names。请在后台安装，那里会显示原因。',
        'site' => '打开网站',
        'next' => '后台侧边栏里有“开始使用”等着您：标志、支付、角色。',
        'link_title' => '把服务器和网站连接起来',
        'link_text' => '在游戏服务器上安装插件，然后在服务器控制台里运行命令。命令只显示一次，请现在复制。',
        'link_download' => '下载插件',
    ],
    'panels' => [
        'last' => '把名称、用户和密码复制到左边的输入框里。',
        'back' => '回到这里，点击“重新检查”。',
        'fast' => [
            'db' => '在菜单中打开“Management”，然后打开“Databases”。
点击“New database”。填写名称和密码，用户登录名面板会自动填好。',
            'ext' => '在菜单中打开“Management”，然后打开“PHP”。
在“PHP modules”标签页中选择您网站的 PHP 版本，找到这个扩展，点击它那一行的安装图标。',
            'cron' => '在菜单中打开“Management”，然后打开“Scheduler”，点击“New task”。
切换到“Classic mode”，把整行内容粘贴到“Task”输入框里。',
            'speed' => '打开网站卡片，进入“Settings”的“Backend (PHP, Reverse proxy, etc.)”标签页，选择 PHP-FPM 处理程序。
在“Static content”标签页勾选“Enable Gzip”，把压缩级别设为 5，并设置“Caching period (days)”，例如 30。
在“HTTPS”标签页的“SSL certificate (https)”中选择证书，之后“Enable HTTP2”才可勾选。
在“Applications”中安装 Redis，再通过 SSH 只以 socket 向网站开放，不要用无密码的 TCP：这样安装程序会把网站缓存放在那里。
面板的 PHP 已经开启了 OPcache。为了不让它反复检查文件，在网站卡片中打开“PHP settings”，找到 opcache.validate_timestamps 并设为 0。',
        ],
        'isp' => [
            'db' => '打开“Databases”，点击“Create a database”。
填写名称、用户和密码。密码可以让面板自动生成。',
            'ext' => '打开“PHP”，选择您网站的 PHP 版本。
在“Extensions”下，点击所需扩展旁边的“Install”或“Enable”。',
            'cron' => '打开“CRON jobs”，创建一个任务。',
            'speed' => '在网站设置中选择 PHP 模式“FastCGI (Nginx + PHP-FPM)”。
在同一设置中开启 5 级压缩和静态文件缓存。
在“PHP”中选择网站的版本，并在“Extensions”中启用 opcache。
HTTP/2 由管理员在 Web 服务器设置中开启，所有带 SSL 证书的网站都会生效。',
        ],
        'hestia' => [
            'db' => '打开“DB”标签页，点击“Add Database”。
填写名称、用户和密码。',
            'ext' => '通过 SSH 连接到服务器。
运行下面的命令。',
            'cron' => '打开“CRON”标签页，点击“Add Cron Job”。',
            'speed' => '打开“Web”，编辑网站并用 Let\'s Encrypt 开启 SSL。
PHP 设置写在网站的 PHP-FPM 池或 .user.ini 中：添加下面的行，然后重启 PHP。
通过 SSH 安装 Redis（apt install redis-server），并只通过 socket 向网站开放，不要用无密码的 TCP：这样安装程序会把网站缓存放在那里。',
        ],
        'cpanel' => [
            'db' => '在“Databases”下打开“Database Wizard”。
创建数据库和用户。在权限这一步勾选“All privileges”。',
            'ext' => '在“Software”下打开“Select PHP Version”，勾选这个扩展。
如果没有这一项，说明扩展由主机商的客服开启，请联系他们。',
            'cron' => '在“Advanced”下打开“Cron Jobs”，点击“Add New Cron Job”。',
            'speed' => '在“Software”中打开“Optimize Website”，选择“Compress All Content”。
OPcache 和 HTTP/2 由服务器管理员在 WHM 的“EasyApache 4”中配置：opcache 扩展和 mod_http2 模块。共享主机请联系客服。
cPanel 上的 Redis 也由管理员安装。',
        ],
        'plesk' => [
            'db' => '在“Websites & Domains”中打开“Databases”，点击“Add Database”。
在同一个窗口里创建用户和密码。',
            'ext' => '打开“Tools & Settings”，然后打开“PHP Settings”。
选择您网站的 PHP 版本，在“Extensions”标签页中勾选这个扩展。只有服务器管理员才能看到这个部分。',
            'cron' => '在“Websites & Domains”中打开“Scheduled Tasks”，点击“Add Task”。
在“Run”中选择“Cron style”，然后输入 * * * * *。',
            'speed' => '在“Websites & Domains”中打开网站的“PHP”设置，开启 opcache.enable。
为网站签发 SSL 证书：有了证书，Plesk 会自动通过 HTTP/2 提供页面并用 brotli 压缩。
管理员可以一次性调整 PHP 和 nginx：“Tools & Settings”，“Performance Booster”。
Redis 由服务器管理员安装（通过 SSH 或 Docker 扩展）；安装程序只通过对其他账户关闭的 socket 或带密码的连接使用它。',
        ],
        'own' => [
            'name' => '自己的服务器',
            'db' => '通过 SSH 连接到服务器，打开 MySQL 控制台。
运行下面的命令，把密码换成您自己的。',
            'ext' => '通过 SSH 连接到服务器。
运行下面的命令。',
            'cron' => '以网站用户的身份运行 crontab -e，然后添加这一行。',
            'speed' => '把下面的 PHP 行写入 PHP 的 conf.d 目录中的一个文件（例如 99-flute.ini），然后重启 PHP-FPM。
安装 Redis（apt install redis-server），并只通过 socket 向网站开放，不要用无密码的 TCP：这样安装程序会把网站缓存放在那里。
在 nginx 或 Apache 中开启 HTTPS 和 HTTP/2。安装完成后，后台会显示适合您服务器的现成配置行。',
        ],
    ],
];
