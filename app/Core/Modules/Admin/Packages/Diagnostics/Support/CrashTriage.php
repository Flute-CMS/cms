<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Support;

use Flute\Admin\Packages\Diagnostics\DiagnosticsPackage;
use Flute\Admin\UI\Action\ActionResult;

/**
 * Triage response: the table and stat strip refresh together. The tab strip stays out, since re-rendering it under ?_fragment bakes that parameter into its links.
 */
final class CrashTriage
{
    public const TABLE = 'diagnostics-errors';
    public const STATS = 'diagnostics-stats';
    public const TABS = 'diagnostics-status-tabs';

    /** Where the crash was caught, in the admin's words; an unknown source stays as recorded. */
    public static function sourceLabel(string $source): string
    {
        if (str_starts_with($source, 'log.')) {
            return __('admin-diagnostics.sources.log', ['channel' => substr($source, 4)]);
        }

        $key = 'admin-diagnostics.sources.' . strtr($source, '.', '_');
        $label = __($key);

        return $label === $key ? $source : $label;
    }

    /**
     * Paths relative to the site root, and each nested "(View: …)" tail once: Blade repeats it for every layout level.
     */
    public static function readable(string $text): string
    {
        $root = defined('BASE_PATH') ? realpath(BASE_PATH) : false;
        if ($root) {
            $text = str_replace(rtrim($root, '/') . '/', '', $text);
        }

        $seen = [];

        return (string) preg_replace_callback(
            '/\s*\(View: ([^()]+)\)/',
            static function (array $m) use (&$seen): string {
                if (isset($seen[$m[1]])) {
                    return '';
                }
                $seen[$m[1]] = true;

                return $m[0];
            },
            $text,
        );
    }

    /**
     * Where a crash happened: for a compiled Blade file (a hash name) the template the message names, since the
     * hash means nothing to the owner and its line is not the template's.
     */
    public static function location(?string $file, ?int $line, string $message): string
    {
        if ($file === null) {
            return '';
        }

        if (preg_match('~(^|[/\\\\])[0-9a-f]{40}\.php$~', $file) === 1) {
            if (preg_match('/\(View: ([^()]+)\)/', $message, $view) === 1) {
                return self::readable(trim($view[1]));
            }

            $template = self::compiledTemplate($file);
            if ($template !== null) {
                return self::readable($template);
            }
        }

        return $file . ':' . (int) $line;
    }

    /** Blade ends every compiled file with a PATH marker naming its template; a cleared cache leaves the hash. */
    private static function compiledTemplate(string $file): ?string
    {
        $base = defined('BASE_PATH') ? rtrim((string) constant('BASE_PATH'), '/') . '/' : '';
        foreach ([$file, $base . $file, $base . 'storage/app/' . $file] as $candidate) {
            $size = is_file($candidate) ? filesize($candidate) : false;
            if ($size === false) {
                continue;
            }

            $tail = file_get_contents($candidate, false, null, max(0, $size - 512));

            return is_string($tail) && preg_match('~/\*\*PATH (.+?) ENDPATH\*\*/~', $tail, $m) === 1 ? $m[1] : null;
        }

        return null;
    }

    public static function refresh(string $message, string $type = 'success'): ActionResult
    {
        DiagnosticsPackage::forgetUnresolvedCount();

        return ActionResult::make()->toast($message, $type)->reload(self::TABLE)->reload(self::STATS);
    }
}
