<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/**
 * Every function, method and static call in a compiled view, held to the lists of ThemeLintFunctions and
 * ThemeLintMethods. What Blade itself wrote passes only in the shapes ThemeLintCompiler lists, anchored on a token the
 * view cannot write.
 */
final class ThemeLintCalls
{
    /** Tokens that end an expression: a `(` after one of them calls whatever the expression holds. */
    private const CALLEE_ENDS = [
        T_VARIABLE,
        T_CONSTANT_ENCAPSED_STRING,
        T_LNUMBER,
        T_DNUMBER,
        T_END_HEREDOC,
        T_STATIC,
        T_LINE,
        T_FILE,
        T_DIR,
        T_CLASS_C,
        T_FUNC_C,
        T_METHOD_C,
        T_NS_C,
        T_TRAIT_C,
    ];

    /** The container, the view factory, the compiled view itself and variable variables. */
    private const VARIABLE_DENIED = '/^\$(app|this|GLOBALS|__\w*)$/';

    /** What Blade calls methods on after the view's own code ran: the view never puts its own value there. */
    private const BLADE_READS = '/^\$(errors|attributes|component)$/';

    private const ASSIGNMENTS = [
        T_PLUS_EQUAL,
        T_MINUS_EQUAL,
        T_MUL_EQUAL,
        T_DIV_EQUAL,
        T_CONCAT_EQUAL,
        T_MOD_EQUAL,
        T_AND_EQUAL,
        T_OR_EQUAL,
        T_XOR_EQUAL,
        T_SL_EQUAL,
        T_SR_EQUAL,
        T_POW_EQUAL,
        T_COALESCE_EQUAL,
    ];

    private const NAMES = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

    /**
     * Every call in the compiled view must be on a list; anything else is refused.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin per token: the view wrote it (true), Blade did (false), no telling (null)
     * @return list<string>
     */
    public static function calls(array $tokens, array $origin): array
    {
        $issues = [];

        foreach ($tokens as $i => [$id, $text]) {
            $called = ( $tokens[$i + 1] ?? null ) === [null, '('];
            $prev = $tokens[$i - 1] ?? [null, ''];
            $issue = self::variableIssue($tokens, $origin, $i);

            if ($issue !== null) {
                $issues[] = $issue;

                continue;
            }

            if ($id === T_NEW) {
                if (!self::bladeNew($tokens, $origin, $i)) {
                    $issues[] = 'dynamic calls and `new` are not allowed in a theme view';
                }

                continue;
            }

            // An import renames a class or a function, and the lists would be read against the name the view chose.
            if ($id === T_USE && !$called) {
                $issues[] = 'a theme view may not import a name with `use` (the @use directive)';

                continue;
            }

            // Only a plain name may be called: a string, variable, array or expression before `(` calls what it holds.
            if (
                $called
                && (
                    in_array($id, self::CALLEE_ENDS, true)
                    || $id === null
                    && in_array($text, [')', ']', '}', '"'], true)
                )
            ) {
                $issues[] = 'dynamic calls and `new` are not allowed in a theme view';

                continue;
            }

            if (!$called || !in_array($id, self::NAMES, true) || in_array($prev[0], [T_FUNCTION, T_NEW], true)) {
                continue;
            }

            $issue = match ($prev[0]) {
                T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR => self::methodIssue($tokens, $origin, $i),
                T_DOUBLE_COLON => self::staticIssue($tokens, $origin, $i),
                default => self::functionIssue($tokens, $origin, $i),
            };

            if ($issue !== null) {
                $issues[] = $issue;
            }
        }

        return array_values(array_unique($issues));
    }

    /**
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function variableIssue(array $tokens, array $origin, int $i): ?string
    {
        [$id, $text] = $tokens[$i];
        $denied = '$app, $this, $__env and variable variables are not readable from a theme view';

        if ($id === T_DOLLAR_OPEN_CURLY_BRACES) {
            return $denied;
        }

        // Blade's own `$$__key = …` of @props and @aware; the names come from strings the view wrote.
        if ([$id, $text] === [null, '$']) {
            $next = $tokens[$i + 1] ?? [null, ''];

            return ( $origin[$i + 1] ?? null ) === false && in_array($next[1], ['$__key', '$__consumeVariable'], true)
                ? null
                : $denied;
        }

        if ($id !== T_VARIABLE) {
            return null;
        }

        if (( $origin[$i] ?? null ) === false) {
            return preg_match(ThemeLintCompiler::VARIABLES, $text) === 1
                ? self::propsIssue($tokens, $i)
                : "Blade wrote {$text}, which the theme lint does not know";
        }

        if (preg_match(self::VARIABLE_DENIED, $text) === 1) {
            return $denied;
        }

        return preg_match(self::BLADE_READS, $text) === 1 && self::assigned($tokens, $i)
            ? "{$text} belongs to Blade: a theme view never assigns it"
            : null;
    }

    /**
     * @props and @aware turn the names the view lists into variables: never one the view may not read, and for
     * @aware, which assigns whether or not the variable is set, never one Blade reads either.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     */
    private static function propsIssue(array $tokens, int $i): ?string
    {
        if ($tokens[$i][1] !== '$__key' || ( $tokens[$i - 1][0] ?? null ) !== T_AS) {
            return null;
        }

        $aware = ( $tokens[$i + 5][1] ?? '' ) === '$__consumeVariable';

        for ($j = $i - 2; $j >= 0 && $tokens[$j][0] !== T_FOREACH; $j--) {
            $name = '$' . trim($tokens[$j][1], '\'"');

            if (
                $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING
                && (
                    preg_match(self::VARIABLE_DENIED, $name) === 1
                    || $aware
                    && preg_match(self::BLADE_READS, $name) === 1
                )
            ) {
                return "@props and @aware may not name {$name}";
            }
        }

        return null;
    }

    /**
     * Whether the view's variable at `$i` is written: assigned, a foreach target, or inside a `[…] =` / `list(…) =`.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     */
    private static function assigned(array $tokens, int $i): bool
    {
        $next = $tokens[$i + 1] ?? [null, ''];
        $prev = $tokens[$i - 1] ?? [null, ''];

        if (
            $next === [null, '=']
            || in_array($next[0], [...self::ASSIGNMENTS, T_INC, T_DEC], true)
            || in_array($prev[0], [T_AS, T_INC, T_DEC], true)
            || $prev[0] === T_DOUBLE_ARROW && ( $tokens[$i - 3][0] ?? null ) === T_AS
            || $prev === [null, '&']
        ) {
            return true;
        }

        $depth = 0;

        for ($j = $i + 1, $count = count($tokens); $j < $count; $j++) {
            $text = $tokens[$j][1];

            if (in_array($text, ['(', '[', '{'], true) || $tokens[$j][0] === T_CURLY_OPEN) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true) && --$depth < 0) {
                return ( $tokens[$j + 1] ?? [null, ''] ) === [null, '='];
            } elseif ($depth === 0 && !in_array($text, [',', '=>'], true) && $tokens[$j][0] !== T_VARIABLE) {
                return false;
            }
        }

        return false;
    }

    /**
     * `new` as Blade writes it: the attribute bag of @props.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function bladeNew(array $tokens, array $origin, int $i): bool
    {
        return (
            ( $tokens[$i][0] ?? null ) === T_NEW
            && ( $tokens[$i + 1][1] ?? '' ) === '\Illuminate\View\ComponentAttributeBag'
            && ( $origin[$i + 1] ?? null ) === false
        );
    }

    /**
     * `<x-dynamic-component>` is refused: it compiles a Blade template from the name it is given while the page renders.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function staticIssue(array $tokens, array $origin, int $i): ?string
    {
        $owner = $tokens[$i - 2] ?? [null, ''];
        $class = in_array($owner[0], self::NAMES, true) ? strtolower(ltrim($owner[1], '\\')) : '';
        $method = strtolower($tokens[$i][1]);
        $blade = ( $origin[$i - 2] ?? null ) === false;

        if (
            $blade
            && (
                in_array($method, ThemeLintCompiler::STATIC_CALLS[$class] ?? [], true)
                || in_array($method, ['resolve', 'ignoredparameternames'], true)
                && is_subclass_of(ltrim($owner[1], '\\'), \Illuminate\View\Component::class)
                && $class !== strtolower(\Illuminate\View\DynamicComponent::class)
            )
            || !$blade && in_array($method, ThemeLintFunctions::STATIC_CALLS[$class] ?? [], true)
        ) {
            return null;
        }

        return "calls {$owner[1]}::{$tokens[$i][1]}() — a theme view may call only the core's view helpers statically";
    }

    /**
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function methodIssue(array $tokens, array $origin, int $i): ?string
    {
        $text = $tokens[$i][1];
        $name = strtolower($text);
        [$root, $direct, $at] = ThemeLintTokens::receiver($tokens, $i - 1);

        if ($root === 'app' && $at !== null && self::bladeFunction($tokens, $origin, $at, 'app')) {
            return null;
        }

        if ($at !== null && $tokens[$at][0] === T_VARIABLE && ( $origin[$at] ?? null ) === false) {
            return in_array($name, ThemeLintCompiler::METHODS[$tokens[$at][1]] ?? [], true)
                ? null
                : "calls ->{$text}() — not one of the read-only methods a theme view may use";
        }

        $allowed = match (true) {
            $direct && isset(ThemeLintMethods::DIRECT[$root]) => ThemeLintMethods::DIRECT[$root],
            $direct && $root !== '*' && !str_starts_with($root, '$') => [],
            default => [...ThemeLintMethods::VALUE, ...ThemeLintMethods::registered()],
        };

        if (!in_array($name, $allowed, true)) {
            return "calls ->{$text}() — not one of the read-only methods a theme view may use";
        }

        if ($root === '$errors' && $direct || !isset(ThemeLintMethods::CALLABLE_ARGUMENT[$name])) {
            return null;
        }

        [$position, $key] = ThemeLintMethods::CALLABLE_ARGUMENT[$name];
        $start = ThemeLintTokens::argumentStart($tokens, $i + 1, $position);

        if ($start === null || in_array($tokens[$start][0], [T_FN, T_FUNCTION, T_STATIC], true)) {
            return null;
        }

        $literal =
            $tokens[$start][0] === T_CONSTANT_ENCAPSED_STRING
            && in_array($tokens[$start + 1][1] ?? '', [',', ')'], true);

        return $key && $literal ? null : "->{$text}() takes an inline closure, never a function name";
    }

    /**
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function functionIssue(array $tokens, array $origin, int $i): ?string
    {
        $text = ltrim($tokens[$i][1], '\\');
        $name = strtolower($text);

        if (( $origin[$i] ?? null ) === false) {
            return in_array($name, ThemeLintCompiler::FUNCTIONS, true)
                ? null
                : "calls {$text}() — not one of the helpers a theme view may use";
        }

        if (self::bladeFunction($tokens, $origin, $i, $name)) {
            return null;
        }

        return ThemeLintFunctions::issue($tokens, $i);
    }

    /**
     * Calls Blade writes by a plain name, which the view could write too: they pass only where a token beside them
     * comes from Blade (`$__defined_vars = get_defined_vars()`, the variables of an @include, the
     * `foreach (array_filter(…) as $__key` of @props, `app('<class>')` of a directive).
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    private static function bladeFunction(array $tokens, array $origin, int $i, string $name): bool
    {
        $blade = static fn(int $at, string $text): bool => (
            ( $tokens[$at][1] ?? '' ) === $text
            && ( $origin[$at] ?? null ) === false
        );

        return match ($name) {
            'get_defined_vars' => ( $tokens[$i - 1] ?? null ) === [null, '='] && $blade($i - 2, '$__defined_vars')
                || ThemeLintCompiler::includedVariables($tokens, $origin, $i - 2),
            'array_diff_key' => ThemeLintCompiler::includedVariables($tokens, $origin, $i),
            'array_filter' => ( $tokens[$i - 2][0] ?? null ) === T_FOREACH
                && ( $tokens[( ThemeLintTokens::callEnd($tokens, $i + 1) ?? -9 ) + 1][0] ?? null ) === T_AS
                && $blade(( ThemeLintTokens::callEnd($tokens, $i + 1) ?? -9 ) + 2, '$__key'),
            'app' => ( $origin[$i + 2] ?? null ) === false
                && $tokens[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING
                && ( $tokens[$i + 3] ?? null ) === [null, ')']
                && in_array($tokens[$i + 4][0] ?? null, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
                && in_array(
                    strtolower($tokens[$i + 5][1] ?? ''),
                    ThemeLintCompiler::SERVICES[strtolower(trim($tokens[$i + 2][1], '\'"'))] ?? [],
                    true,
                ),
            default => false,
        };
    }
}
