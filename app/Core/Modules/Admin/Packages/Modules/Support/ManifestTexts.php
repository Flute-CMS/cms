<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Support;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Reads manifest name keys from the lang file for modules that are off or not installed; nothing is cached.
 */
final class ManifestTexts
{
    private const KEY = '/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/i';

    /**
     * @param iterable<ModuleInformation> $modules
     * @param ?string $root where modules live; the site's own by default
     */
    public static function load(iterable $modules, ?string $root = null): void
    {
        $root ??= path('app/Modules');
        $translator = translation()->getTranslator();
        $locales = array_unique([$translator->getLocale(), ...$translator->getFallbackLocales()]);

        foreach ($modules as $module) {
            if ($module->status === ModuleManager::ACTIVE) {
                continue;
            }

            foreach ([$module->name, $module->description] as $text) {
                if (preg_match(self::KEY, $text) !== 1 || __($text) !== $text) {
                    continue;
                }

                [$domain, $id] = explode('.', $text, 2);
                foreach ($locales as $locale) {
                    $value = self::read("{$root}/{$module->key}/Resources/lang/{$locale}/{$domain}.php", $id);
                    if ($value !== null) {
                        $translator->getCatalogue($translator->getLocale())->add([$id => $value], $domain);

                        break;
                    }
                }
            }
        }
    }

    /**
     * The module is not installed, so its code has not been accepted to run: a lang file is read
     * only when it is nothing but a literal array — no calls, variables or constants.
     */
    private static function literal(string $file): bool
    {
        $previous = null;
        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            $id = is_array($token) ? $token[0] : $token;
            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $allowed = match (true) {
                // A string before a bracket would be called as a function.
                $id === '(' => in_array($previous, [T_DECLARE, T_ARRAY], true),
                $id === T_STRING => in_array(strtolower($token[1]), ['true', 'false', 'null', 'strict_types'], true),
                default => in_array(
                    $id,
                    [
                        T_OPEN_TAG,
                        T_DECLARE,
                        T_RETURN,
                        T_ARRAY,
                        T_CONSTANT_ENCAPSED_STRING,
                        T_LNUMBER,
                        T_DNUMBER,
                        T_DOUBLE_ARROW,
                        '[',
                        ']',
                        ')',
                        ',',
                        ';',
                        '.',
                        '=',
                        '-',
                    ],
                    true,
                ),
            };
            if (!$allowed) {
                return false;
            }
            $previous = $id;
        }

        return true;
    }

    private static function read(string $file, string $id): ?string
    {
        $value = is_file($file) && self::literal($file) ? ( include $file ) : null;

        foreach (explode('.', $id) as $part) {
            $value = is_array($value) ? $value[$part] ?? null : null;
        }

        return is_string($value) ? $value : null;
    }
}
