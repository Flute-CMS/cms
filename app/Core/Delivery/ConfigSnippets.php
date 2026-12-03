<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

// `apache` also covers LiteSpeed (it reads .htaccess), `caddy` FrankenPHP's Caddyfile.
final class ConfigSnippets
{
    private const PRECOMPRESSED = "@built {\n    file\n    path *.css *.js *.svg\n}\nhandle @built {\n    file_server {\n        precompressed br zstd gzip\n    }\n}";

    private const SNIPPETS = [
        'zlib_output' => [
            'php.ini' => 'zlib.output_compression = Off',
        ],
        'opcache' => [
            'php.ini' => "zend_extension = opcache\nopcache.enable = 1",
        ],
        'opcache_validate' => ['php.ini' => 'opcache.validate_timestamps = 0'],
        'opcache_memory' => ['php.ini' => 'opcache.memory_consumption = 128'],
        'opcache_files' => ['php.ini' => 'opcache.max_accelerated_files = 20000'],
        'opcache_interned' => ['php.ini' => 'opcache.interned_strings_buffer = 16'],
        'jit' => ['php.ini' => "opcache.jit = tracing\nopcache.jit_buffer_size = 64M"],
        'memory_limit' => ['php.ini' => 'memory_limit = 256M'],
        'max_execution_time' => ['php.ini' => 'max_execution_time = 60'],
        'upload_max_filesize' => ['php.ini' => 'upload_max_filesize = 64M'],
        'post_max_size' => ['php.ini' => 'post_max_size = 64M'],
        'realpath_cache' => ['php.ini' => 'realpath_cache_size = 4096K'],
        'realpath_cache_ttl' => ['php.ini' => 'realpath_cache_ttl = 600'],
        'expose_php' => ['php.ini' => 'expose_php = Off'],
        'display_errors' => ['php.ini' => 'display_errors = Off'],
        'redis_shared' => [
            'redis.conf' => "# a socket only the site's user can open (add that user to the redis group)\nunixsocket /run/redis/redis-server.sock\nunixsocketperm 770\nport 0\n\n# or a password, given to the site as REDIS_HOST=127.0.0.1 and REDIS_PASSWORD\nrequirepass <long random password>",
        ],
        'state_unwritable' => [
            'shell' => "# from the site folder, as the user PHP runs under (often www-data)\nchown -R www-data:www-data storage\nchmod -R u+rwX storage",
        ],
        'assets_unwritable' => [
            'shell' => "# from the site folder, as the user PHP runs under (often www-data)\nmkdir -p public/assets/css/cache public/assets/js/cache\nchown -R www-data:www-data public/assets\nchmod -R u+rwX public/assets",
        ],
        'html_uncompressed' => [
            'nginx' => "gzip on;\ngzip_types text/css application/javascript application/json image/svg+xml;",
            'apache' => "<IfModule mod_deflate.c>\n    AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml\n</IfModule>",
            'caddy' => 'encode zstd gzip',
        ],
        'html_brotli' => [
            'nginx' => "# ngx_brotli module\nbrotli on;\nbrotli_comp_level 5;\nbrotli_types text/css application/javascript application/json image/svg+xml;\ngzip on;\ngzip_types text/css application/javascript application/json image/svg+xml;",
            'apache' => "# public/.htaccess already lists the types; the module has to be on\na2enmod brotli   # Debian/Ubuntu; elsewhere: LoadModule brotli_module modules/mod_brotli.so",
            'caddy' => 'encode zstd gzip',
        ],
        'asset_uncompressed' => [
            'nginx' => "gzip on;\ngzip_static on;\ngzip_types text/css application/javascript application/json image/svg+xml;\n# with ngx_brotli: serves the ready .br copies Flute writes\nbrotli_static on;",
            'apache' => "# the rules are in public/.htaccess; Apache has to read it\n<Directory \"/path/to/flute/public\">\n    AllowOverride All\n</Directory>",
            'caddy' => "encode zstd gzip\n\n" . self::PRECOMPRESSED,
        ],
        'asset_precompressed' => [
            'caddy' => self::PRECOMPRESSED,
        ],
        'asset_cache' => [
            'nginx' => "map \$arg_v \$flute_asset_cache {\n    \"\"      \"no-cache\";\n    default \"public, max-age=31536000, immutable\";\n}\n\nlocation ~* \\.(css|js|mjs|svg|woff2|webp|avif|png|jpe?g|gif|ico)\$ {\n    add_header Cache-Control \$flute_asset_cache always;\n    try_files \$uri /index.php\$is_args\$args;\n}",
            'apache' => "# the rules are in public/.htaccess; Apache has to read it\n<Directory \"/path/to/flute/public\">\n    AllowOverride All\n</Directory>",
            'caddy' => "@versioned {\n    query v=*\n    file\n}\nheader @versioned Cache-Control \"public, max-age=31536000, immutable\"\n@fonts path *.woff2 *.woff *.ttf\nheader @fonts Cache-Control \"public, max-age=31536000\"",
        ],
        'variants_unwritable' => [
            'shell' => "# from the site folder, as the user PHP runs under (often www-data)\nmkdir -p public/assets/img/cache/sizes\nchown -R www-data:www-data public/assets/img/cache\nchmod -R u+rwX public/assets/img/cache",
        ],
        'avif_type' => [
            'nginx' => "# /etc/nginx/mime.types, inside types { … } (nginx before 1.25 lacks them)\nimage/avif  avif;\nimage/webp  webp;",
            'apache' => "AddType image/avif .avif\nAddType image/webp .webp",
        ],
        'variants_cache' => [
            'nginx' => "location ^~ /assets/img/cache/sizes/ {\n    add_header Cache-Control \"public, max-age=31536000, immutable\" always;\n}",
            'apache' => "# the rules are in public/.htaccess; Apache has to read it\n<Directory \"/path/to/flute/public\">\n    AllowOverride All\n</Directory>",
            'caddy' => "@variants path /assets/img/cache/sizes/*\nheader @variants Cache-Control \"public, max-age=31536000, immutable\"",
        ],
        'svg_renderer' => [
            'shell' => "# Debian/Ubuntu: rsvg-convert is the SVG delegate ImageMagick calls\nsudo apt install imagemagick librsvg2-bin\n# the SVG coder built with librsvg (ImageMagick 6 or 7, whichever the system has)\nsudo apt install libmagickcore-6.q16-6-extra || sudo apt install libmagickcore-7.q16-10-extra\nsudo systemctl restart 'php*-fpm'\n# check: the SVG line should name RSVG\nconvert -list format | grep -i svg",
            'brew' => "# Homebrew's imagemagick is built without librsvg, and no formula option turns it on:\n# upload the icon as a 512×512 PNG in the site settings, or build ImageMagick yourself\nbrew install librsvg\n# then ImageMagick from source: ./configure --with-rsvg && make && make install",
        ],
        'storage_sdk' => [
            'shell' => "cd /path/to/flute\ncomposer require league/flysystem-aws-s3-v3",
        ],
        'http2' => [
            'nginx' => "listen 443 ssl;\nhttp2 on;  # nginx 1.25.1+, older: listen 443 ssl http2;",
            'apache' => "# mod_http2 with the event MPM and PHP-FPM\nProtocols h2 http/1.1",
        ],
    ];

    /** @return null|array{target: string, snippet: string} */
    public static function for(string $finding, string $target): ?array
    {
        $snippet = self::SNIPPETS[$finding][$target] ?? null;

        return $snippet === null ? null : ['target' => $target, 'snippet' => $snippet];
    }

    /** @return null|array{target: string, snippet: string} */
    public static function php(string $finding, string $sapi): ?array
    {
        $fix = self::for($finding, 'php.ini');
        if ($fix === null || $sapi !== 'frankenphp') {
            return $fix;
        }

        $lines = [];
        foreach (explode("\n", $fix['snippet']) as $line) {
            [$name, $value] = array_map(trim(...), explode('=', $line, 2));
            // FrankenPHP has OPcache built in and loads no extension from a path.
            if ($name !== 'zend_extension') {
                $lines[] = "        php_ini {$name} {$value}";
            }
        }

        return ['target' => 'caddy', 'snippet' => "{\n    frankenphp {\n" . implode("\n", $lines) . "\n    }\n}"];
    }
}
