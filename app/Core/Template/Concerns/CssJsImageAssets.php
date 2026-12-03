<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

use Flute\Core\Http\CspNonce;
use Flute\Core\Support\WebP;
use Nette\Utils\Validators;
use Throwable;

trait CssJsImageAssets
{
    protected function generateTag(string $url, string $type): string
    {
        $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        switch ($type) {
            case 'css':
                return "<link href=\"{$escapedUrl}\" rel=\"stylesheet\">";
            case 'js':
                return '<script src="' . $escapedUrl . '" defer' . CspNonce::attribute() . '></script>';
            case 'img':
                return "<img src=\"{$escapedUrl}\" alt=\"\" loading=\"lazy\" decoding=\"async\">";
            default:
                return '';
        }
    }

    private function processCssAsset(string $expression, string $cssPathBase): string
    {
        if (Validators::isUrl($expression)) {
            return $this->processRemoteAsset($expression, 'css');
        }

        if (!file_exists($cssPathBase)) {
            return '';
        }

        $hash = sha1($cssPathBase);
        $cssPath = self::CSS_CACHE_DIR . "{$hash}.css";
        $cssFullPath = $this->publicRoot . $cssPath;

        // `>=`, not `>`: filemtime is whole seconds, so an edit saved in the same second the
        // copy was written would otherwise be served stale (same ?v=) until the next edit.
        if (!file_exists($cssFullPath) || self::mtime($cssPathBase) >= self::mtime($cssFullPath)) {
            $content = file_get_contents($cssPathBase);
            if ($content === false) {
                logs()->error("Unable to read CSS file: {$cssPathBase}");

                return '';
            }
            $this->saveAsset($cssFullPath, $content);
        }

        $version = self::mtime($cssFullPath) ?: self::mtime($cssPathBase);
        $url = url($cssPath) . "?v={$version}";

        return "<link href=\"{$url}\" rel=\"stylesheet\">";
    }

    private function processJsAsset(string $expression, string $jsPathBase, bool $urlOnly = false): string
    {
        if (Validators::isUrl($expression)) {
            return $this->processRemoteAsset($expression, 'js');
        }

        if (!file_exists($jsPathBase)) {
            $pathParts = explode('/', $expression);
            if (count($pathParts) >= 4 && $pathParts[0] === 'Themes') {
                $relativePath = implode('/', array_slice($pathParts, 4));
                $fallbackPath = $this->findAssetWithFallback($relativePath, 'scripts');
                if ($fallbackPath) {
                    $jsPathBase = $fallbackPath;
                } else {
                    return '';
                }
            } else {
                return '';
            }
        }

        $hash = sha1($jsPathBase);
        $jsPath = self::JS_CACHE_DIR . "{$hash}.js";
        $jsFullPath = $this->publicRoot . $jsPath;

        if (!file_exists($jsFullPath) || self::mtime($jsPathBase) >= self::mtime($jsFullPath)) {
            $lockFile = $jsFullPath . '.lock';
            $this->withFileLock($lockFile, function () use ($jsPathBase, $jsFullPath) {
                if (file_exists($jsFullPath) && self::mtime($jsPathBase) < self::mtime($jsFullPath)) {
                    return;
                }

                $content = file_get_contents($jsPathBase);
                if ($content === false) {
                    logs()->error("Unable to read JS file: {$jsPathBase}");

                    return;
                }
                $this->saveAsset($jsFullPath, $content);
            });
        }

        $version = self::mtime($jsFullPath) ?: self::mtime($jsPathBase);
        $url = url($jsPath) . "?v={$version}";

        return $urlOnly ? $url : '<script src="' . $url . '" defer' . CspNonce::attribute() . '></script>';
    }

    private function processImageAsset(
        string $expression,
        string $imgPathBase,
        string $extension,
        bool $urlOnly = false,
    ): string {
        if (Validators::isUrl($expression)) {
            return $this->processRemoteAsset($expression, 'img');
        }

        if (!file_exists($imgPathBase) || !in_array($extension, self::SUPPORTED_IMAGE_EXTENSIONS)) {
            $pathParts = explode('/', $expression);
            if (count($pathParts) >= 4 && $pathParts[0] === 'Themes') {
                $relativePath = implode('/', array_slice($pathParts, 4));
                $fallbackPath = $this->findAssetWithFallback($relativePath, 'images');
                if ($fallbackPath && in_array($extension, self::SUPPORTED_IMAGE_EXTENSIONS)) {
                    $imgPathBase = $fallbackPath;
                } else {
                    return '';
                }
            } else {
                return '';
            }
        }

        // Debug keeps the file name readable; the path hash stops two modules' logo.svg overwriting each other.
        $hash = $this->debugMode
            ? pathinfo($expression, PATHINFO_FILENAME) . '-' . substr(sha1($expression), 0, 8)
            : sha1($expression);
        $imgPath = self::IMG_CACHE_DIR . "{$hash}.{$extension}";
        $imgFullPath = $this->publicRoot . $imgPath;

        if (in_array($extension, ['png', 'jpg', 'jpeg']) && config('app.convert_to_webp')) {
            $webpPath = self::IMG_CACHE_DIR . "{$hash}.webp";
            $webpFullPath = $this->publicRoot . $webpPath;

            if (!file_exists($webpFullPath) || self::mtime($imgPathBase) > self::mtime($webpFullPath)) {
                $lockFile = $webpFullPath . '.lock';

                try {
                    $this->withFileLock($lockFile, static function () use ($imgPathBase, $webpFullPath) {
                        if (file_exists($webpFullPath) && self::mtime($imgPathBase) <= self::mtime($webpFullPath)) {
                            return;
                        }

                        WebP::convert($imgPathBase, $webpFullPath);
                    });
                } catch (Throwable $e) {
                    logs()->error($e->getMessage());

                    return $this->generateAssetUrl($imgPath);
                }
            }

            $imgPath = $webpPath;
            $imgFullPath = $webpFullPath;
        }

        if (!file_exists($imgFullPath) || self::mtime($imgPathBase) > self::mtime($imgFullPath)) {
            $this->copyAsset($imgPathBase, $imgFullPath);
        }

        return $urlOnly ? (string) url($imgPath) : '<img src="' . url($imgPath) . '" alt="" loading="lazy">';
    }
}
