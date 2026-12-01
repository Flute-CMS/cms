<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/**
 * The classes the view helpers return, read from their declarations: the native return type, else the `@return` of
 * the docblock, names resolved through the file's `use` lines. Read from source so a process that has not loaded
 * the app's helpers (a unit test) gets the same answer as the app.
 */
final class ThemeLintHelpers
{
    /** @var null|array<string, list<class-string>> */
    private static ?array $results = null;

    /** @return array<string, list<class-string>> helper => classes it may return; helpers returning no object left out */
    public static function results(): array
    {
        if (self::$results !== null) {
            return self::$results;
        }

        $results = [];

        foreach (ThemeLintFunctions::HELPERS as $helper) {
            $file = function_exists($helper)
                ? ( new \ReflectionFunction($helper) )->getFileName()
                : self::declaringFile($helper);
            $classes = is_string($file) ? self::returned((string) file_get_contents($file), $helper) : [];

            if ($classes !== []) {
                $results[$helper] = $classes;
            }
        }

        return self::$results = $results;
    }

    private static function declaringFile(string $helper): ?string
    {
        foreach (glob(dirname(__DIR__, 3) . '/Helpers/*.php') ?: [] as $file) {
            if (
                preg_match('/\bfunction\s+' . preg_quote($helper, '/') . '\s*\(/', (string) file_get_contents($file))
                === 1
            ) {
                return $file;
            }
        }

        return null;
    }

    /** @return list<class-string> */
    private static function returned(string $source, string $helper): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn($token): bool => !is_array($token) || $token[0] !== T_WHITESPACE,
        ));
        $imports = [];
        $doc = '';

        foreach ($tokens as $n => $token) {
            $id = is_array($token) ? $token[0] : null;

            if ($id === T_USE && in_array($tokens[$n + 1][0] ?? null, [T_NAME_QUALIFIED, T_STRING], true)) {
                $name = ltrim($tokens[$n + 1][1], '\\');
                $alias = ( $tokens[$n + 2][0] ?? null ) === T_AS
                    ? $tokens[$n + 3][1]
                    : substr((string) strrchr('\\' . $name, '\\'), 1);
                $imports[strtolower($alias)] = $name;
            }

            $doc = $id === T_DOC_COMMENT ? $token[1] : $doc;

            if ($id !== T_FUNCTION || strtolower($tokens[$n + 1][1] ?? '') !== $helper) {
                continue;
            }

            $type = '';
            $depth = 0;

            for ($j = $n + 2; isset($tokens[$j]); $j++) {
                $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                $depth += $text === '(' ? 1 : ( $text === ')' ? -1 : 0 );

                if ($depth === 0 && $text === ')') {
                    for ($k = $j + 1; isset($tokens[$k]) && !in_array($tokens[$k], ['{', ';'], true); $k++) {
                        $type .= is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                    }

                    break;
                }
            }

            if (trim($type, ': ') === '' && preg_match('/@return\s+(\S.*)/', $doc, $m) === 1) {
                $type = $m[1];
            }

            return self::classes($type, $imports);
        }

        return [];
    }

    /**
     * @param array<string, string> $imports
     * @return list<class-string>
     */
    private static function classes(string $type, array $imports): array
    {
        preg_match_all('/\\\\?[A-Za-z_][\w\\\\]*/', $type, $m);
        $classes = [];

        foreach ($m[0] as $name) {
            $first = strtolower(explode('\\', ltrim($name, '\\'))[0]);
            $class = str_starts_with($name, '\\') || !isset($imports[$first])
                ? ltrim($name, '\\')
                : $imports[$first] . substr(ltrim($name, '\\'), strlen($first));

            if (class_exists($class) || interface_exists($class)) {
                $classes[$class] = true;
            }
        }

        return array_keys($classes);
    }
}
