<?php

declare(strict_types = 1);

// Classes most requests use, linked once when php-fpm starts. Composer's own autoloader stays out: the functions it
// declares would be declared again by every request.
$root = '/var/www/html';
$map = require $root . '/vendor/composer/autoload_classmap.php';

spl_autoload_register(static function (string $class) use ($map): void {
    if (isset($map[$class])) {
        require_once $map[$class];
    }
});

foreach (file(__DIR__ . '/preload-classes.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $class) {
    try {
        class_exists($class) || interface_exists($class) || trait_exists($class);
    } catch (Throwable $e) {
        error_log('Preload: ' . $e->getMessage());
    }
}
