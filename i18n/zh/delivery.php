<?php

return [
    'section' => '页面交付',
    'snippet' => '配置片段：:target',
    'recheck' => '重新检查',
    'rechecked' => '交付检查已完成',
    'ioncube_paths' => [
        'title' => '设置 ionCube Loader 路径',
        'text' => '将 Loader 检查限制为仅包含加密模块的目录。请将此行添加到站点的 PHP 设置中。',
    ],
    'builtin_server' => [
        'title' => '网站运行在 PHP 内置服务器上',
        'text' => '它用于开发：一次只处理一个请求，没有 HTTP/2，也没有压缩。正式网站请使用 nginx 或 Apache 配合 PHP-FPM，或使用 FrankenPHP。',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression 已开启',
        'text' => 'PHP 自己压缩输出，因此 Flute 和服务器不再处理页面，以免压缩两次。关闭它后，压缩由 Flute 或服务器接手。',
    ],
    'unchecked' => [
        'title' => '尚未检查交付',
        'text' => '检查每六小时在访客收到页面后自动运行一次。现在可点击“重新检查”运行。',
    ],
    'probe_failed' => [
        'title' => '无法检查交付',
        'text' => '网站没有在设置中的地址上响应自己（:reason）。请检查网站地址是否正确，以及服务器能否打开它。',
    ],
    'probe_status' => [
        'title' => '首页返回了 :status',
        'text' => '检查会读取首页。只要它返回的不是 200（维护、重定向），就无法检查压缩和缓存。',
    ],
    'double_compression' => [
        'title' => '页面被压缩了两次',
        'text' => '浏览器收到的是无法阅读的页面。PHP 和其上的服务器都开启了压缩：只保留一个，关闭 PHP 的输出压缩或服务器配置中多余的过滤器。',
    ],
    'html_by_server' => [
        'title' => '服务器在压缩页面（:encoding）',
        'text' => 'Flute 已发现这一点，不再自己压缩。',
    ],
    'html_uncompressed' => [
        'title' => '页面未经压缩发送',
        'text' => '每个页面比实际需要大 4–6 倍。请在服务器中开启压缩——Flute 会在下次检查时发现并停止自己压缩。',
    ],
    'html_brotli' => [
        'title' => 'PHP 在压缩页面（:encoding）',
        'text' => '可以工作，但 brotli 和 zstd 能再小 15–25%，而此 PHP 没有对应的扩展。请在服务器中开启它们——Flute 会在下次检查时发现并停止自己压缩。',
    ],
    'html_by_php' => [
        'title' => 'PHP 在压缩页面（:encoding）',
        'text' => '服务器不压缩页面，所以由 Flute 压缩。',
    ],
    'asset_cache' => [
        'title' => '样式和脚本的缓存时间太短',
        'text' => '地址中带版本号（?v=）的文件应带有“public, max-age=31536000, immutable”，实际却是“:value”。浏览器每次访问都会重新下载。通常是服务器没有读取 public/.htaccess 或覆盖了该响应头。',
    ],
    'asset_uncompressed' => [
        'title' => '样式和脚本未经压缩发送',
        'text' => '文件到达时大了 3–5 倍。请在服务器中开启静态文件压缩；Flute 已在旁边准备好 .br 副本。',
    ],
    'asset_ok' => [
        'title' => '样式和脚本已压缩（:encoding）并缓存一年',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => '样式和脚本在实时压缩（:encoding）',
        'text' => '旁边已有现成的 .br 副本，服务器却在每次请求时重新压缩；.br 约轻 30%。请让文件服务器直接发送它们。',
    ],
    'html_cache_header' => [
        'title' => '页面缓存响应头被替换了',
        'text' => 'Flute 发送的是带 ETag 的“no-cache”，浏览器收到的却是“:value”。是 :edge 或服务器修改了它——请删除那里针对页面的 Cache-Control 规则。',
    ],
    'html_etag' => [
        'title' => '页面的 ETag 在途中丢失',
        'text' => '没有它，浏览器无法询问“是否有变化”，每次都要下载整个页面。是 :edge 或服务器把它去掉了。',
    ],
    'html_304' => [
        'title' => '重复请求页面没有得到 304',
        'text' => 'ETag 已送达，但“未修改”的响应没有到达浏览器：被 :edge 或服务器拦截了。',
    ],
    'html_revalidate' => [
        'title' => '页面通过 ETag 重新验证',
        'text' => '未改变的页面以不带正文的 304 返回。',
    ],
    'http2' => [
        'title' => '网站通过 HTTP/1.1 运行',
        'text' => '使用 HTTP/2 时，样式、脚本和字体通过一个连接并行加载，103 Early Hints 也能生效。请在开启 HTTPS 的同时开启 HTTP/2。',
    ],
    'hints_103' => [
        'title' => '103 Early Hints 已开启',
        'text' => '在页面生成期间，浏览器已经开始下载字体和主要样式。',
    ],
    'hints_cloudflare' => [
        'title' => '在 Cloudflare 中开启 Early Hints',
        'text' => 'Flute 在 Link 响应头中列出字体和样式，Cloudflare 会把它变成发给后续访客的 103：Speed → Optimization → Content Optimization → Early Hints。',
    ],
    'hints_link' => [
        'title' => '字体和样式已在 Link 响应头中声明',
        'text' => '网站前面的代理或 CDN 可以提前以 103 的形式把它们发给浏览器。',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints 需要 HTTPS',
        'text' => 'FrankenPHP 可以发送 103，但浏览器只在 HTTP/2 和 HTTP/3 下接受——请通过 https 打开网站。',
    ],
    'hints_unavailable' => [
        'title' => '此服务器不支持 103 Early Hints',
        'text' => 'PHP-FPM 无法在响应之前发送 103。FrankenPHP（包括在开启 early_hints 的 nginx 后面）或 Cloudflare 等 CDN 可以。',
    ],
    'environment' => [
        'title' => '网站由 :server 提供，:protocol',
        'text' => 'Flute 自己决定由谁压缩页面，以及字体和样式如何提前发出；下面是服务器还可以做得更好的地方。',
    ],
    'environment_edge' => [
        'title' => '网站由 :server 提供，:protocol，位于 :edge 之后',
        'text' => 'Flute 自己决定由谁压缩页面，以及字体和样式如何提前发出；下面是服务器还可以做得更好的地方。',
    ],
    'images_no_gd' => [
        'title' => '未生成图片变体',
        'text' => '此 PHP 没有支持 WebP 或 AVIF 的 GD，所以缩略图以原尺寸原图发送。请安装 GD 扩展（php-gd 软件包），Flute 会自动生成轻量副本。',
    ],
    'images_no_avif' => [
        'title' => '图片只缩放为 WebP',
        'text' => '此 PHP 中的 GD 编译时未包含 AVIF，而 AVIF 比 WebP 还要小 20–30%。需要 PHP 8.1+，且 GD 编译时链接 libavif。',
    ],
    'images_ok' => [
        'title' => '图片变体：:formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => '图片变体文件夹不可写',
        'text' => 'PHP 无法把缩放后的副本放入 :path，所以访客拿到的是原图。请给运行 PHP 的用户授予写入权限。',
    ],
    'avif_type' => [
        'title' => '服务器以“:type”发送 AVIF',
        'text' => '浏览器不会显示这样的图片。请在服务器配置中添加 image/avif 类型。',
    ],
    'variants_cache' => [
        'title' => '图片变体的缓存时间太短',
        'text' => '副本永远不会改变（名称中带有原图的日期），却带着“:value”发送，浏览器会再次请求。请让服务器读取 public/.htaccess，或自己设置该响应头。',
    ],
    'private_public' => [
        'title' => '私有文件对所有人开放：:folders',
        'text' => '私有文件和备份与公开文件共用一个存储桶，而整个存储桶都可公开读取：任何知道路径的人都能下载。请用下面的存储桶策略只开放 assets/，或为私有文件和备份单独指定存储桶。',
    ],
    'probe_running' => [
        'title' => '正在检查交付',
        'text' => '检查正在进行，需要几秒钟——请刷新页面。',
    ],
    'state_unwritable' => [
        'title' => '文件夹 :path 不可写',
        'text' => 'Flute 把交付检查的结果保存在那里。在 PHP 能写入之前，不会检查压缩和缓存。',
    ],
    'assets_unwritable' => [
        'title' => '无法保存编译后的样式和脚本',
        'text' => 'Flute 会把它们连同 brotli 副本写入 :path。请让运行 PHP 的用户成为该文件夹的所有者。',
    ],
    'memory_limit' => [
        'title' => 'PHP 内存限制过低',
        'text' => '导入、报表和更新可能中途停止。当前为 :value，请设为 128M 或更高。',
    ],
    'max_execution_time' => [
        'title' => '执行时间限制过短',
        'text' => '耗时操作（导入、备份、更新）会被中断。当前为 :value 秒，请设为 30 或更高。',
    ],
    'upload_max_filesize' => [
        'title' => '上传大小限制过小',
        'text' => '大于 :value 的头像、横幅和模块压缩包无法上传。',
    ],
    'post_max_size' => [
        'title' => 'POST 大小限制过小',
        'text' => '大型表单和上传会被截断。当前为 :value。',
    ],
    'performance_mode' => [
        'title' => '性能模式已关闭',
        'text' => '请在网站设置中开启：DI 容器会被编译，配置和路由会被缓存——每个请求都能明显受益。',
    ],
    'opcache' => [
        'title' => 'OPcache 已关闭',
        'text' => '没有 OPcache，PHP 每次请求都会重新编译每个文件。这是成本最低的提速方式——请启用该扩展。',
    ],
    'jit' => [
        'title' => 'JIT 已关闭',
        'text' => '可选：对繁重计算有小幅提速。',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT 不可用',
        'text' => 'JIT 只能与 OPcache 一起工作，而该扩展未安装。',
    ],
    'opcache_validate' => [
        'title' => 'OPcache 每次请求都会重新检查文件',
        'text' => 'PHP 每次请求都会检查每个文件是否有改动。请关闭它——Flute 会在保存和更新后自己重置缓存。',
    ],
    'opcache_memory' => [
        'title' => 'OPcache 内存不足',
        'text' => '高负载时代码缓存会重启，网站会变慢。当前为 :value MB，请设为 128 或更高。',
    ],
    'opcache_files' => [
        'title' => 'OPcache 文件槽位不足',
        'text' => '部分代码没有被缓存。当前为 :value，请设为 10000 或更高。',
    ],
    'opcache_interned' => [
        'title' => 'OPcache 字符串缓冲区较小',
        'text' => '可选：为重复字符串节省内存。当前为 :value MB。',
    ],
    'cache_array' => [
        'title' => '缓存无法跨请求保留',
        'text' => '缓存驱动是“array”。设置、小组件和编译数据在每次请求时都会重建。请使用 Redis 或文件。',
    ],
    'cache_file' => [
        'title' => '缓存保存在文件中',
        'text' => '可以工作，但高负载下 Redis 快得多。请在服务器上安装 Redis（或联系主机商），然后设置 CACHE_DRIVER=redis 和 REDIS_HOST，或在 config/cache.php 中设置驱动。',
    ],
    'cache_apcu' => [
        'title' => '缓存存放在 APCu 中',
        'text' => 'APCu 是 Web 服务器 PHP 内部的内存：计划任务和控制台命令有自己的副本或根本没有，因此网站看不到它们缓存的内容，「php flute cache:clear」也清除不了它。请使用 Redis 或文件。',
    ],
    'cache_fallback' => [
        'title' => '缓存后端无法连接',
        'text' => '配置的驱动是“:driver”，但连接失败——Flute 已回退到文件缓存。请检查 :driver 是否在运行且可以连接。',
    ],
    'sapi' => [
        'title' => 'PHP 以 Apache 模块方式运行',
        'text' => 'mod_php（通常搭配 prefork）占用大量内存并会阻塞工作进程。请改用 PHP-FPM 配合 event MPM，以减少内存占用并提高并发。',
    ],
    'open_basedir' => [
        'title' => '已启用 open_basedir',
        'text' => '启用后 PHP 不会记住文件路径，页面打开时间约为两倍。如果服务器上只有您自己的网站，请在主机面板中关闭它，或联系客服处理。',
    ],
    'realpath_cache' => [
        'title' => '文件系统路径缓存较小',
        'text' => '可选：减少磁盘查找。当前为 :value。',
    ],
    'realpath_cache_ttl' => [
        'title' => '路径缓存有效期较短',
        'text' => '可选：在生产环境中减少磁盘查找。当前为 :value 秒。',
    ],
    'expose_php' => [
        'title' => 'PHP 公开了自己的版本',
        'text' => '每个响应都会向扫描器透露你的 PHP 版本。',
    ],
    'display_errors' => [
        'title' => '错误会显示给访客',
        'text' => '生产环境中开启了 display_errors：错误信息可能暴露路径、查询和密钥。请关闭它——错误仍会记录在日志中。',
    ],
    'svg_renderer' => [
        'title' => 'SVG 标志未能生成应用图标',
        'text' => '此服务器上的 ImageMagick 在没有 librsvg 的情况下绘制 SVG：渐变变黑、描边消失，因此 Flute 没有从标志生成 PNG 图标。请安装 librsvg 委托程序，或以 PNG 格式上传图标。',
    ],
    'storage_sdk' => [
        'title' => '文件没有存到 S3',
        'text' => '存储磁盘设为 s3，但未安装 Flysystem 的 AWS SDK，因此 Flute 仍把文件放在本地磁盘。请在站点目录中安装该软件包。',
    ],
    'redis_shared' => [
        'title' => '这里的 Redis 对服务器上的所有账户开放',
        'text' => '它在 :where 上无需密码即可访问，因此这台服务器上的其他网站可以读取缓存和会话。在 Redis 设置密码或使用只有本网站能打开的 socket 之前，Flute 会继续使用文件。',
    ],
];
