<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/** Functions and static calls a theme view may make, and where a function takes a callable. */
final class ThemeLintFunctions
{
    /** Functions a view may call: pure built-ins and read-only presentation helpers. */
    public const HELPERS = [
        '__',
        'trans_choice',
        't',
        'tt',
        'at',
        'asset',
        'url',
        'route',
        'active',
        'is_active',
        'e',
        'carbon',
        'now',
        'collect',
        'filled',
        'blank',
        'markdown',
        'format_amount',
        'format_bytes',
        'csrf_token',
        'csrf_field',
        'user',
        'can',
        'request',
        'config',
        'app',
        'section_zone',
        'section_zone_regions',
        'section_zone_oob',
        'site_brand',
        'site_skeleton',
        'frame',
        'theme_scheme',
        'color_scheme',
        'breadcrumb',
        'json_ld',
        'page',
        'navbar',
        'footer',
        'social',
        'transvalue',
        'transconfig',
        'public_path',
        'old',
        'count',
        'sizeof',
        'implode',
        'join',
        'explode',
        'in_array',
        'min',
        'max',
        'abs',
        'ceil',
        'floor',
        'fmod',
        'intdiv',
        'round',
        'number_format',
        'sprintf',
        'date',
        'time',
        'trim',
        'ltrim',
        'rtrim',
        'ucfirst',
        'lcfirst',
        'ucwords',
        'strtolower',
        'strtoupper',
        'strlen',
        'substr',
        'strpos',
        'stripos',
        'strrpos',
        'strcmp',
        'strcasecmp',
        'strtr',
        'strip_tags',
        'nl2br',
        'htmlspecialchars',
        'html_entity_decode',
        'json_encode',
        'json_decode',
        'json_last_error',
        'rawurlencode',
        'urlencode',
        'http_build_query',
        'parse_url',
        'basename',
        'pathinfo',
        'md5',
        'uniqid',
        'bin2hex',
        'hexdec',
        'dechex',
        'random_int',
        'random_bytes',
        'range',
        'key',
        'current',
        'reset',
        'end',
        'next',
        'usort',
        'uasort',
        'uksort',
        'sort',
        'ksort',
        'krsort',
        'rsort',
        'asort',
        'arsort',
        'preg_match',
        'preg_match_all',
        'preg_replace',
        'preg_replace_callback',
        'preg_split',
        'preg_quote',
        'filter_var',
        'intval',
        'floatval',
        'strval',
        'boolval',
        'is_array',
        'is_string',
        'is_numeric',
        'is_null',
        'is_object',
        'is_int',
        'is_float',
        'is_bool',
        'is_scalar',
        'is_iterable',
        'is_countable',
        'ob_start',
        'ob_get_clean',
        'iterator_to_array',
    ];

    /** Families of pure string and array built-ins, minus the members that send mail or change process state. */
    public const FAMILIES = '/^(mb|str|array)_[a-z0-9_]+$/';

    public const FAMILY_DENIED =
        '/^array_(walk\w*|u(diff|intersect)\w*|(diff|intersect)_u\w+)$'
            . '|^mb_(ereg\w*|regex\w*|send_mail|parse_str|output_handler|http_\w+|internal_encoding|language'
            . '|substitute_character|detect_order)$/';

    /** Filters filter_var() may apply in a view. */
    public const FILTERS = [
        'FILTER_VALIDATE_BOOLEAN',
        'FILTER_VALIDATE_BOOL',
        'FILTER_VALIDATE_INT',
        'FILTER_VALIDATE_FLOAT',
        'FILTER_VALIDATE_EMAIL',
        'FILTER_VALIDATE_URL',
        'FILTER_VALIDATE_IP',
        'FILTER_VALIDATE_DOMAIN',
    ];

    /** Where a function takes a callable: only an inline closure may stand there, never a name. */
    public const CALLABLE_ARGUMENT = [
        'array_map' => 0,
        'array_filter' => 1,
        'array_reduce' => 1,
        'array_find' => 1,
        'array_find_key' => 1,
        'array_any' => 1,
        'array_all' => 1,
        'usort' => 1,
        'uasort' => 1,
        'uksort' => 1,
        'preg_replace_callback' => 1,
        'ob_start' => 0,
    ];

    /** app() is the container: only these calls, written directly after it. */
    public const APP_METHODS = ['getlang', 'getversion'];

    /** Static calls a view may make: pure formatting and read helpers of the core, by class and method. */
    public const STATIC_CALLS = [
        'flute\core\template\sectiontext' => ['of', 'plain'],
        'flute\core\http\cspnonce' => ['attribute', 'sign'],
        'flute\core\localization\localetext' => [
            'flag',
            'locales',
            'defaultlocale',
            'currentlocale',
            'ismultilingual',
            'pick',
        ],
        'flute\core\seo\seohead' => ['title', 'canonical', 'alternates', 'langtag', 'oglocale', 'base'],
        'flute\core\seo\jsonld' => ['script', 'id', 'person', 'page'],
        'flute\core\seo\appicons' => ['url'],
        'flute\core\support\urlsupport' => ['ishref'],
        'flute\core\moderation\playerpanel' => ['name', 'duration', 'age'],
        'flute\core\theme\themecssvaluesanitizer' => ['sanitizecustomproperty'],
        'flute\core\modules\studio\fonts\themefonts' => ['link'],
        'flute\core\legal\cookieconsent' => ['enabled', 'text'],
        'illuminate\support\str' => [
            'after',
            'afterlast',
            'before',
            'beforelast',
            'between',
            'camel',
            'contains',
            'endswith',
            'headline',
            'kebab',
            'length',
            'limit',
            'lower',
            'plural',
            'singular',
            'slug',
            'snake',
            'startswith',
            'studly',
            'title',
            'ucfirst',
            'upper',
            'words',
        ],
    ];

    /**
     * Why the view's call of a function at `$i` is refused, or null when the lists allow it.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     */
    public static function issue(array $tokens, int $i): ?string
    {
        $text = ltrim($tokens[$i][1], '\\');
        $name = strtolower($text);

        if (
            !in_array($name, self::HELPERS, true)
            && ( preg_match(self::FAMILIES, $name) !== 1 || preg_match(self::FAMILY_DENIED, $name) === 1 )
        ) {
            return "calls {$text}() — not one of the helpers a theme view may use";
        }

        $after = static fn(int $n): array => $tokens[$i + $n] ?? [null, ''];

        if ($name === 'app') {
            return $after(2)[1] === ')'
            && in_array($after(3)[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
            && in_array(strtolower($after(4)[1]), self::APP_METHODS, true)
                ? null
                : 'app() is available to a theme view only as app()->getLang() / app()->getVersion()';
        }

        if ($name === 'config') {
            $close = ThemeLintTokens::callEnd($tokens, $i + 1);
            $chained =
                $close === null
                || in_array($tokens[$close + 1][0] ?? null, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);

            return $after(2)[1] === ')' || $chained
                ? 'config() is readable from a theme view only as config(\'key\'), never written'
                : null;
        }

        if ($name === 'filter_var') {
            return self::filterIssue($tokens, $i + 1);
        }

        if (!isset(self::CALLABLE_ARGUMENT[$name])) {
            return null;
        }

        $argument = ThemeLintTokens::argumentStart($tokens, $i + 1, self::CALLABLE_ARGUMENT[$name]);
        $unpacked = in_array(
            T_ELLIPSIS,
            array_map(
                static fn(array $tokens): ?int => $tokens[0][0] ?? null,
                ThemeLintTokens::arguments($tokens, $i + 1),
            ),
            true,
        );

        return $argument === null && !$unpacked
        || $argument !== null && in_array($tokens[$argument][0], [T_FN, T_FUNCTION, T_STATIC], true)
            ? null
            : "{$text}() takes an inline closure, never a function name";
    }

    /**
     * filter_var() runs a callback under FILTER_CALLBACK, whatever way its id is written: only a named filter from
     * the list and named flags may stand there, never a number, an expression or an options array.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     */
    private static function filterIssue(array $tokens, int $open): ?string
    {
        $arguments = ThemeLintTokens::arguments($tokens, $open);
        $filter = $arguments[1] ?? [];
        $flags = $arguments[2] ?? null;
        $named = static fn(array $token): bool => (
            $token[0] === T_STRING
            && preg_match('/^FILTER_(FLAG_[A-Z0-9_]+|NULL_ON_FAILURE)$/', $token[1]) === 1
            || $token[1] === '|'
        );

        return count($arguments) <= 3
        && count($filter) === 1
        && $filter[0][0] === T_STRING
        && in_array($filter[0][1], self::FILTERS, true)
        && ( $flags === null || $flags !== [] && count(array_filter($flags, $named)) === count($flags) )
        && !in_array(T_ELLIPSIS, array_column($arguments[0], 0), true)
            ? null
            : 'filter_var() takes a named FILTER_VALIDATE_* filter and FILTER_FLAG_* flags only';
    }
}
