<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Compilers\ComponentTagCompiler;

/**
 * A view compiled the way the engine compiles it, for the lint to judge the PHP that will run. A copy of the engine's
 * compiler, so its directives, component aliases and precompilers apply; nothing is written and nothing is run.
 *
 * Which tokens the view's author wrote is proven, not guessed: the source is compiled a second time with a marker
 * after every `$` and every `\` it holds, and the two outputs must be the same token for token once the marker is
 * dropped. A variable or a qualified name without the marker then comes from Blade itself.
 */
final class ThemeLintCompiler extends BladeCompiler
{
    /** Variables Blade and the engine's directives write into a compiled view. */
    public const VARIABLES =
        '/^\$(__env|__currentLoopData|__empty_\d+|__key|__value|__(?:component|attributes)Original[0-9a-f]{32}|'
            . '__defined_vars|__newAttributes|__propNames|__consumeVariable|__errorArgs|__bag|__messageOriginal|'
            . '__fluteConsent|attributes|component|errors|loop|message|yoyo|this)$/';

    /** Methods Blade calls on its own variables, by variable. */
    public const METHODS = [
        '$__env' => [
            'addloop',
            'appendsection',
            'endslot',
            'exists',
            'first',
            'getconsumablecomponentdata',
            'getlastloop',
            'hasrenderedonce',
            'incrementloopindices',
            'isstackempty',
            'make',
            'markasrenderedonce',
            'poploop',
            'render',
            'rendercomponent',
            'rendereach',
            'rendertranslation',
            'renderunless',
            'renderwhen',
            'slot',
            'startcomponent',
            'startcomponentfirst',
            'startfragment',
            'startprepend',
            'startpush',
            'startsection',
            'starttranslation',
            'stopfragment',
            'stopprepend',
            'stoppush',
            'stopsection',
            'yieldcontent',
            'yieldpushcontent',
            'yieldsection',
        ],
        '$component' => ['data', 'resolveview', 'shouldrender', 'withattributes', 'withname'],
        '$attributes' => ['all', 'except'],
        '$errors' => ['getbag'],
        '$__bag' => ['first', 'has'],
        '$yoyo' => ['mount', 'refresh', 'render'],
        '$this' => ['emit', 'emitto', 'emittowithselector', 'emitself', 'emitup'],
    ];

    /**
     * Static calls Blade and the engine's directives write, by class; `::resolve` and `::ignoredParameterNames` of a
     * component class too.
     */
    public const STATIC_CALLS = [
        'illuminate\support\arr' => ['tocssclasses', 'tocssstyles'],
        'illuminate\support\js' => ['from'],
        'illuminate\support\facades\blade' => ['check'],
        'illuminate\view\compilers\bladecompiler' => ['sanitizecomponentattribute'],
        'illuminate\view\componentattributebag' => ['extractpropnames'],
        'illuminate\view\factory' => ['parentplaceholder'],
        'clickfwd\yoyo\yoyo' => ['getinstance'],
        'flute\core\http\cspnonce' => ['attribute'],
        'flute\core\legal\cookieconsent' => ['defer', 'enabled'],
    ];

    /** Namespaced functions the engine's directives call. */
    public const FUNCTIONS = ['yoyo\is_spinning', 'yoyo\yoyo_scripts'];

    /** Services the engine's directives take from the container (`app('…')->method(`), by class string. */
    public const SERVICES = [
        'flute\core\template\templateassets' => ['assetfunction', 'renderassetgroup'],
        'flute\core\store\storedirective' => ['hydrate'],
    ];

    /**
     * The variables Blade hands an included view, `array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1])`
     * at `$i`: only as the whole last argument of a call on Blade's own `$__env`.
     *
     * @param list<array{0: ?int, 1: string}> $tokens
     * @param list<?bool> $origin
     */
    public static function includedVariables(array $tokens, array $origin, int $i): bool
    {
        $shape = [
            'array_diff_key',
            '(',
            'get_defined_vars',
            '(',
            ')',
            ',',
            '[',
            "'__data'",
            '=>',
            '1',
            ',',
            "'__path'",
        ];
        $shape = [...$shape, '=>', '1', ']', ')', ')'];

        foreach ($shape as $n => $text) {
            if (( $tokens[$i + $n][1] ?? null ) !== $text) {
                return false;
            }
        }

        $open = ThemeLintTokens::opening($tokens, $i + count($shape) - 1);

        return (
            ( $tokens[$i - 1] ?? null ) === [null, ',']
            && $open !== null
            && ( $tokens[$open][1] ?? '' ) === '('
            && in_array(strtolower($tokens[$open - 1][1] ?? ''), ['make', 'first', 'renderwhen', 'renderunless'], true)
            && ( $tokens[$open - 2][0] ?? null ) === T_OBJECT_OPERATOR
            && ( $tokens[$open - 3][1] ?? '' ) === '$__env'
            && ( $origin[$open - 3] ?? null ) === false
        );
    }

    /**
     * The compiled PHP of a view: its code tokens (marker dropped, `?>` read as `;`, HTML left out), for each token
     * whether the view wrote it (true), Blade did (false) or there is no telling (null), and what went wrong.
     * When the proof fails every token counts as the view's own.
     *
     * @return array{0: list<array{0: ?int, 1: string}>, 1: list<?bool>, 2: list<string>}
     */
    public static function tokens(string $source): array
    {
        $marker = 'zqlint';

        while (stripos($source, $marker) !== false) {
            $marker .= 'q';
        }

        try {
            $plain = self::compiler()->compileString($source);
            $marked = self::compiler()->compileString(self::mark($source, $marker));
        } catch (\Throwable $e) {
            return [[], [], [self::problem($e)]];
        }

        $problems = [];

        try {
            $real = token_get_all($plain, TOKEN_PARSE);
        } catch (\ParseError $e) {
            $problems[] = self::problem($e, $plain);
        }

        $real = token_get_all($plain);
        $proof = token_get_all($marked);

        if (!self::same($real, $proof, $marker) || stripos($plain, $marker) !== false) {
            $problems[] =
                'the lint cannot tell this view\'s PHP from the code Blade adds around it: write variables and class '
                . 'names in one piece, never split by a Blade comment or directive';

            return [...self::code($real, null), $problems];
        }

        return [...self::code($proof, $marker), $problems];
    }

    /**
     * What went wrong, said in Blade terms. The line of a parse error is a line of the compiled PHP, which a component
     * tag lengthens and a comment shortens, so the construct it falls in is named instead of a source line.
     */
    public static function problem(\Throwable $e, string $compiled = ''): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'Ramsey\\Uuid')) {
            return "the view does not compile: @once needs a name here, write @once('name')";
        }

        if (!$e instanceof \ParseError) {
            return 'the view does not compile: ' . mb_substr($message, 0, 300);
        }

        if (str_contains($message, 'unexpected end of file')) {
            return (
                "the compiled view is not valid PHP: a block is not closed ({$message}) — an @if, @foreach, "
                . '@section, @push… without its @end, or an <x-…> tag without its closing tag'
            );
        }

        $line = trim(explode("\n", $compiled)[$e->getLine() - 1] ?? '');
        $construct = match (true) {
            preg_match('/startComponent|withAttributes|renderComponent|AnonymousComponent|withName/', $line) === 1
                => 'an <x-…> component tag',
            preg_match('/\bforeach\b|\bendforeach\b|addLoop|popLoop/', $line) === 1 => '@foreach or @forelse',
            preg_match('/\b(?:else)?if\s*\(|\bendif\b|\belse\b/', $line) === 1 => '@if, @elseif or @unless',
            preg_match('/\bfor\s*\(|\bwhile\s*\(/', $line) === 1 => '@for or @while',
            preg_match('/\bswitch\b|\bcase\b/', $line) === 1 => '@switch',
            preg_match('/echo e\(/', $line) === 1 => 'a {{ }} echo',
            preg_match('/\becho\b/', $line) === 1 => 'a {!! !!} echo or a directive',
            default => 'a directive or {{ }}',
        };
        $near = mb_substr(trim(str_replace(['<?php', '?>'], ' ', $line)), 0, 80);

        return "the compiled view is not valid PHP near {$construct} (`{$near}`): {$message}";
    }

    public function compileString($value)
    {
        $stack = static::$componentHashStack;

        try {
            return parent::compileString($value);
        } finally {
            static::$componentHashStack = $stack;
        }
    }

    /** Unknown components compile as anonymous ones, without asking the view finder (which caches what it looked up). */
    protected function compileComponentTags($value)
    {
        if (!$this->compilesComponentTags) {
            return $value;
        }

        $tags = new class($this->classComponentAliases, $this->classComponentNamespaces, $this) extends
            ComponentTagCompiler {
            public function componentClass(string $component)
            {
                return $this->aliases[$component] ?? $this->findClassByComponent($component) ?? $component;
            }
        };

        return $tags->compile($value);
    }

    /** The application always loads its helpers; only a process without one (a unit test, a script) gets bare Blade. */
    private static function compiler(): self
    {
        $engine = function_exists('template') ? template()->getBlade()->compiler() : null;
        $compiler = new self(new Filesystem(), sys_get_temp_dir());

        foreach ($engine !== null ? get_object_vars($engine) : [] as $name => $value) {
            $compiler->{$name} = $value;
        }

        return $compiler;
    }

    /**
     * A `\` before a quote, a `$` or another `\` escapes it: marking that one would change the string. `$attributes`
     * takes the marker after its name: the component tag compiler turns `{{ $attributes… }}` in a tag into a bound
     * attribute only under that name.
     */
    private static function mark(string $source, string $marker): string
    {
        return (string) preg_replace(
            ['/\$(?!attributes\b)/', '/\$attributes\b/', '/\\\\(?![\\\\\'"$])/'],
            ['$' . $marker, '$attributes' . $marker, '\\\\' . $marker],
            $source,
        );
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $real
     * @param list<array{0: int, 1: string, 2: int}|string> $proof
     */
    private static function same(array $real, array $proof, string $marker): bool
    {
        if (count($real) !== count($proof)) {
            return false;
        }

        foreach ($real as $n => $token) {
            $other = $proof[$n];

            if (is_array($token) !== is_array($other)) {
                return false;
            }

            if (
                is_array($token)
                && is_array($other)
                && ( $token[0] !== $other[0] || str_ireplace($marker, '', $other[1]) !== $token[1] )
                || is_string($token) && $token !== $other
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return array{0: list<array{0: ?int, 1: string}>, 1: list<?bool>}
     */
    private static function code(array $tokens, ?string $marker): array
    {
        $code = [];
        $origin = [];

        foreach ($tokens as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_INLINE_HTML], true)) {
                continue;
            }

            if ($id === T_CLOSE_TAG) {
                [$id, $text] = [null, ';'];
            }

            $plain = $marker === null ? $text : str_ireplace($marker, '', $text);
            $code[] = [$id, $plain];
            $origin[] = match (true) {
                $marker === null || $plain !== $text => true,
                in_array($id, [T_VARIABLE, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)
                    || $id === T_CONSTANT_ENCAPSED_STRING && preg_match('/\\\\[A-Za-z_]/', $text) === 1
                    => false,
                default => null,
            };
        }

        return [$code, $origin];
    }
}
