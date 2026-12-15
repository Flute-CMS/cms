<?php return [
    'section' => 'Page delivery',
    'snippet' => 'Config snippet: :target',
    'recheck' => 'Check again',
    'rechecked' => 'Delivery check finished',
    'ioncube_paths' => [
        'title' => 'Set the ionCube Loader paths',
        'text' => 'Limit the Loader check to directories containing encrypted modules. Add this line to the PHP settings for the site.',
    ],
    'builtin_server' => [
        'title' => 'The site runs on the PHP built-in server',
        'text' => 'It is for development: one request at a time, no HTTP/2, no compression. For a live site use nginx or Apache with PHP-FPM, or FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression is on',
        'text' => 'PHP compresses the output itself, so Flute and the server leave pages alone to avoid compressing them twice. Turn it off and Flute or the server takes over.',
    ],
    'unchecked' => [
        'title' => 'Delivery has not been checked yet',
        'text' => 'The check runs by itself every six hours, after a visitor got the page. Run it now with "Check again".',
    ],
    'probe_failed' => [
        'title' => 'Could not check delivery',
        'text' => 'The site did not answer itself at the address in the settings (:reason). Check that the site address is right and the server can open it.',
    ],
    'probe_status' => [
        'title' => 'The home page answered :status',
        'text' => 'The check reads the home page. While it is not 200 (maintenance, a redirect), compression and caching cannot be checked.',
    ],
    'double_compression' => [
        'title' => 'Pages are compressed twice',
        'text' => 'The browser gets an unreadable page. Compression is on both in PHP and in the server on top of it: keep one, turn off PHP output compression or the extra filter in the server config.',
    ],
    'html_by_server' => [
        'title' => 'The server compresses pages (:encoding)',
        'text' => 'Flute noticed and does not compress them itself.',
    ],
    'html_uncompressed' => [
        'title' => 'Pages go out uncompressed',
        'text' => 'Each page weighs 4–6 times more than it needs to. Turn compression on in the server. Flute sees it at the next check and stops compressing itself.',
    ],
    'html_brotli' => [
        'title' => 'PHP compresses pages (:encoding)',
        'text' => 'It works, but brotli and zstd are 15–25% smaller, and this PHP has no extension for them. Turn them on in the server. Flute sees it at the next check and stops compressing itself.',
    ],
    'html_by_php' => [
        'title' => 'PHP compresses pages (:encoding)',
        'text' => 'The server does not compress pages, so Flute does.',
    ],
    'asset_cache' => [
        'title' => 'Styles and scripts are not cached for long',
        'text' => 'A file with a version in its address (?v=) should carry "public, max-age=31536000, immutable", but gets ":value". The browser downloads it again on every visit. Usually the server does not read public/.htaccess or overrides the header.',
    ],
    'asset_uncompressed' => [
        'title' => 'Styles and scripts go out uncompressed',
        'text' => 'The files arrive 3–5 times heavier. Turn on static compression in the server; Flute already keeps ready .br copies next to them.',
    ],
    'asset_ok' => [
        'title' => 'Styles and scripts are compressed (:encoding) and cached for a year',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Styles and scripts are compressed on the fly (:encoding)',
        'text' => 'The server packs them on every request although ready .br copies lie next to them: they are about 30% lighter. Let the file server send them.',
    ],
    'html_cache_header' => [
        'title' => 'The page cache header is replaced',
        'text' => 'Flute sends "no-cache" with an ETag, but the browser gets ":value". :edge or the server changes it, so remove its own Cache-Control rule for pages.',
    ],
    'html_etag' => [
        'title' => 'The browser cannot check whether a page changed',
        'text' => 'The page version tag (ETag) is lost on the way, so the browser downloads the whole page every time. :edge or the server drops it.',
    ],
    'html_304' => [
        'title' => 'An unchanged page is downloaded again',
        'text' => 'The version tag (ETag) arrives, but :edge or the server intercepts the short "not modified" answer (304).',
    ],
    'html_revalidate' => [
        'title' => 'Unchanged pages are not downloaded again',
        'text' => 'The browser gets a short "not modified" answer instead of the whole page.',
    ],
    'http2' => [
        'title' => 'The site runs over HTTP/1.1',
        'text' => 'Over HTTP/2 styles, scripts and fonts load in parallel over one connection, and the browser can get them early. Turn HTTP/2 on together with HTTPS.',
    ],
    'hints_103' => [
        'title' => 'The browser gets fonts and styles early',
        'text' => 'While the page is built, the browser already downloads the fonts and main styles.',
    ],
    'hints_cloudflare' => [
        'title' => 'Turn on Early Hints in Cloudflare',
        'text' => 'Flute lists fonts and styles in the Link header, and Cloudflare turns it into a 103 for the next visitors: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Fonts and styles are declared in the Link header',
        'text' => 'A proxy or CDN in front of the site can send them to the browser early as a 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Fonts and styles go out early only over HTTPS',
        'text' => 'FrankenPHP can point the browser to files before the page is ready, but browsers accept that only over HTTPS. Open the site over https.',
    ],
    'hints_unavailable' => [
        'title' => 'Fonts and styles are not sent early',
        'text' => 'This server cannot point the browser to files before the page is ready. FrankenPHP and CDNs such as Cloudflare can.',
    ],
    'environment' => [
        'title' => 'The site is served by :server, :protocol',
        'text' => 'Flute itself decides who compresses pages and how fonts and styles go out early; below is what the server could still do better.',
    ],
    'environment_edge' => [
        'title' => 'The site is served by :server, :protocol, behind :edge',
        'text' => 'Flute itself decides who compresses pages and how fonts and styles go out early; below is what the server could still do better.',
    ],
    'images_no_gd' => [
        'title' => 'Image variants are not made',
        'text' => 'This PHP has no GD with WebP or AVIF, so thumbnails go out as full-size originals. Install the GD extension (package php-gd) and Flute makes light copies by itself.',
    ],
    'images_no_avif' => [
        'title' => 'Images are resized to WebP only',
        'text' => 'AVIF is another 20–30% lighter than WebP, but PHP on this server does not support it. Ask your host to turn on AVIF in the GD extension (PHP 8.1 or newer).',
    ],
    'images_ok' => [
        'title' => 'Image variants: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'The image variants folder is not writable',
        'text' => 'PHP cannot put resized copies into :path, so visitors get the originals. Give the user PHP runs as write access.',
    ],
    'avif_type' => [
        'title' => 'The server sends AVIF as ":type"',
        'text' => 'The browser will not show such an image. Add the image/avif type to the server config.',
    ],
    'variants_cache' => [
        'title' => 'Image variants are not cached for long',
        'text' => 'A copy never changes (its name carries the original\'s date), yet it comes with ":value" and the browser asks for it again. Let the server read public/.htaccess or set the header yourself.',
    ],
    'private_public' => [
        'title' => 'Private files are open to everyone: :folders',
        'text' => 'Private files and backups share the bucket, and the whole bucket is readable by anyone: whoever knows a path can download them. Open only assets/ with the bucket policy below, or give private files and backups a bucket of their own.',
    ],
    'probe_running' => [
        'title' => 'Delivery is being checked',
        'text' => 'The check is running right now and takes a few seconds. Reload the page.',
    ],
    'state_unwritable' => [
        'title' => 'The folder :path is not writable',
        'text' => 'Flute keeps what the delivery check found there. Until PHP can write it, compression and caching are not checked.',
    ],
    'assets_unwritable' => [
        'title' => 'Compiled styles and scripts cannot be saved',
        'text' => 'Flute writes them, with ready brotli copies, under :path. Make the user PHP runs as the owner of that folder.',
    ],
    'memory_limit' => [
        'title' => 'PHP memory limit is low',
        'text' => 'Imports, reports and updates can stop halfway. Now :value, set 128 MB or more.',
    ],
    'max_execution_time' => [
        'title' => 'Execution time limit is short',
        'text' => 'Long operations (import, backup, update) get cut off. Now :value s, set 30 or more.',
    ],
    'upload_max_filesize' => [
        'title' => 'Upload size limit is small',
        'text' => 'Avatars, banners and module archives larger than :value cannot be uploaded.',
    ],
    'post_max_size' => [
        'title' => 'POST size limit is small',
        'text' => 'Large forms and uploads get truncated. Now :value.',
    ],
    'performance_mode' => [
        'title' => 'Performance mode is off',
        'text' => 'Turn it on in site settings: the DI container is compiled and config and routes are cached. That is a measurable win on every request.',
    ],
    'opcache' => [
        'title' => 'OPcache is off',
        'text' => 'Without OPcache PHP recompiles every file on every request. This is the cheapest speed-up there is, so enable the extension.',
    ],
    'jit' => [
        'title' => 'JIT is off',
        'text' => 'Optional: a small speed-up for heavy computations.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT is unavailable',
        'text' => 'JIT only works together with OPcache, and the extension is not installed.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache re-checks files on every request',
        'text' => 'PHP checks every file for changes on every request. Turn it off, Flute resets the cache itself after saves and updates.',
    ],
    'opcache_memory' => [
        'title' => 'OPcache memory is low',
        'text' => 'Under load the code cache restarts and the site slows down. Now :value MB, set 128 or more.',
    ],
    'opcache_files' => [
        'title' => 'OPcache file slots are low',
        'text' => 'Part of the code is not cached. Now :value, set 10000 or more.',
    ],
    'opcache_interned' => [
        'title' => 'OPcache string buffer is small',
        'text' => 'Optional: less memory for repeated strings. Now :value MB.',
    ],
    'cache_array' => [
        'title' => 'Cache does not survive a request',
        'text' => 'The cache driver is "array". Settings, widgets and compiled data are rebuilt on every request. Use Redis or files.',
    ],
    'cache_file' => [
        'title' => 'Cache is kept in files',
        'text' => 'It works, but Redis is much faster under load. Install Redis on the server (or ask the hosting), then set CACHE_DRIVER=redis and REDIS_HOST, or the driver in config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'Cache lives in APCu',
        'text' => 'APCu is memory inside the web server\'s PHP: the scheduler and console commands get their own copy or none, so data they cache is not seen by the site and «php flute cache:clear» does not clear it. Use Redis, or files.',
    ],
    'cache_fallback' => [
        'title' => 'Cache backend is unreachable',
        'text' => 'The configured driver is ":driver" but the connection failed, so Flute fell back to the file cache. Check that :driver is running and reachable.',
    ],
    'sapi' => [
        'title' => 'PHP runs as an Apache module',
        'text' => 'mod_php (usually with prefork) is memory-heavy and blocks workers. Move to PHP-FPM with the event MPM for lower RAM use and higher concurrency.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir is on',
        'text' => 'With it PHP does not remember file paths, and pages take about twice as long to open. If the server hosts only your sites, turn it off in the hosting panel or ask support.',
    ],
    'realpath_cache' => [
        'title' => 'Filesystem path cache is small',
        'text' => 'Optional: fewer disk lookups. Now :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'Path cache TTL is short',
        'text' => 'Optional: fewer disk lookups in production. Now :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP advertises its version',
        'text' => 'Every response tells scanners your PHP version.',
    ],
    'display_errors' => [
        'title' => 'Errors are shown to visitors',
        'text' => 'display_errors is on in production: error text can expose paths, queries and keys. Turn it off, errors stay in the logs.',
    ],
    'svg_renderer' => [
        'title' => 'SVG logo did not become app icons',
        'text' => 'ImageMagick on this server draws SVG without librsvg: gradients turn black and strokes vanish, so Flute made no PNG icons from the logo. Install the librsvg delegate, or upload the icon as a PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Files are not reaching S3',
        'text' => 'The storage disk is set to s3, but the AWS SDK for Flysystem is not installed, so Flute keeps files on the local disk. Install the package from the site folder.',
    ],
    'redis_shared' => [
        'title' => 'Redis here is open to every account on the server',
        'text' => 'It answers on :where without a password, so other sites on this server could read the cache and the sessions. Flute keeps files until Redis gets a password or a socket only the site can open.',
    ],
];
