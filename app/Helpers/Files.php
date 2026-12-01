<?php

use Flute\Core\Services\FileSystemService;
use Symfony\Component\Finder\Finder;

if (!function_exists('fs')) {
    function fs(): FileSystemService
    {
        return app(FileSystemService::class);
    }
}

if (!function_exists('finder')) {
    function finder(): Finder
    {
        return app()->make(Finder::class);
    }
}

if (!function_exists('media_focus')) {
    /**
     * object-position of an image's focal point, or '' when none is set; for frames that crop the picture.
     */
    function media_focus(?string $path): string
    {
        $path = (string) parse_url((string) $path, PHP_URL_PATH);

        if (!str_contains($path, \Flute\Core\Support\MediaLibrary::ROOT . '/')) {
            return '';
        }

        return ( new \Flute\Core\Support\Media\MediaMeta(storage_path('app/media/meta.json')) )->position(basename(
            $path,
        ));
    }
}
