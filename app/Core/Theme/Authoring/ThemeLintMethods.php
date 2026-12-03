<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

/**
 * Methods a theme view may call: read-only ones, by what they are called on. A call on a helper's result
 * (`user()->…`) takes the helper's list; a call on a variable or deeper in a chain takes VALUE and the names
 * modules registered for their own view objects. Everything else is refused, so a view never reaches a write,
 * a query or the container.
 */
final class ThemeLintMethods
{
    /** Collections, dates, component attributes and the plain getters of entities a view is handed. */
    public const VALUE = [
        'all',
        'count',
        'isempty',
        'isnotempty',
        'first',
        'firstwhere',
        'last',
        'values',
        'keys',
        'map',
        'filter',
        'reject',
        'each',
        'every',
        'take',
        'slice',
        'chunk',
        'sort',
        'sortby',
        'sortbydesc',
        'groupby',
        'keyby',
        'pluck',
        'sum',
        'avg',
        'min',
        'max',
        'contains',
        'has',
        'implode',
        'join',
        'toarray',
        'tojson',
        'unique',
        'reverse',
        'merge',
        'flatten',
        'only',
        'except',
        'mapwithkeys',
        'flatmap',
        'format',
        'isoformat',
        'translatedformat',
        'diffforhumans',
        'toisostring',
        'todatestring',
        'todatetimestring',
        'gettimestamp',
        'istoday',
        'isyesterday',
        'iscurrentyear',
        'ispast',
        'isfuture',
        'settimezone',
        'class',
        'style',
        'prepends',
        'wherestartswith',
        'wheredoesntstartwith',
        'tohtml',
        'ishtmxrequest',
        'getid',
        'getname',
        'gettitle',
        'getdescription',
        'geticon',
        'gettype',
        'geturl',
        'getlabel',
        'getvalue',
        'getmessage',
        'getavatar',
        'getavatarurl',
        'getavatarframe',
        'getdisplayname',
        'getsortedroles',
        'getprimaryrole',
        'getlastloggedphrase',
        'getnicknamestyleclass',
        'getprofilecolor',
        'profileurlforviewer',
        'isonline',
        'isblocked',
        'hasrole',
        'haspermission',
        'label',
        'title',
        'url',
        'icon',
        'text',
        'name',
    ];

    /** Directly on a helper's result or a view's own variable. */
    public const DIRECT = [
        'app' => ['getlang', 'getversion'],
        'user' => [
            'isloggedin',
            'getcurrentuser',
            'can',
            'canany',
            'canall',
            'haspermission',
            'hasrole',
            'hassocialnetwork',
        ],
        'page' => [
            'getblocks',
            'hasanyblocks',
            'iseditmode',
            'isglobalcontentrendered',
            'getcurrentpage',
            'hasaccesstoedit',
        ],
        'navbar' => ['all', 'count', 'toplevel', 'overflow', 'mobilenavmode', 'hasaccess'],
        'footer' => ['socials', 'all', 'format'],
        'social' => ['getall', 'isempty', 'todisplay'],
        'breadcrumb' => ['all'],
        'request' => [
            'getpathinfo',
            'getrequesturi',
            'is',
            'ismethod',
            'input',
            'get',
            'has',
            'filled',
            'htmx',
            'isboost',
            'isonlyhtmx',
            'isajax',
            'expectsjson',
        ],
        'url' => ['addparams', 'get'],
        'carbon' => self::VALUE,
        'now' => self::VALUE,
        'collect' => self::VALUE,
        '$attributes' => [...self::VALUE, 'get'],
        '$errors' => ['has', 'get', 'any', 'all', 'count', 'isempty', 'isnotempty'],
        '$slot' => ['isempty', 'isnotempty', 'tohtml'],
    ];

    /**
     * Where a method takes a callable: [argument, a string literal is read as a key there].
     * Only an inline closure may stand in such a place; a name or an array would be called.
     */
    public const CALLABLE_ARGUMENT = [
        'map' => [0, false],
        'filter' => [0, false],
        'reject' => [0, false],
        'each' => [0, false],
        'every' => [0, false],
        'first' => [0, false],
        'last' => [0, false],
        'sort' => [0, false],
        'mapwithkeys' => [0, false],
        'flatmap' => [0, false],
        'sortby' => [0, true],
        'sortbydesc' => [0, true],
        'groupby' => [0, true],
        'keyby' => [0, true],
        'sum' => [0, true],
        'avg' => [0, true],
        'min' => [0, true],
        'max' => [0, true],
        'contains' => [0, true],
        'unique' => [0, true],
        'implode' => [0, true],
        'firstwhere' => [0, true],
    ];

    /**
     * Names no module may register. The lint sees names, not types, so a registered name is allowed on every
     * object a view holds: these are the ones that write, query, connect, reach the container or call what they
     * are given on the core's own objects (entities, Cycle selects, collections, core services).
     */
    public const UNREGISTRABLE = [
        'add',
        'apply',
        'assign',
        'attach',
        'average',
        'buildquery',
        'call',
        'chunkwhile',
        'clear',
        'connect',
        'containsmanyitems',
        'containsoneitem',
        'containsstrict',
        'countby',
        'create',
        'decrement',
        'delete',
        'deleteorfail',
        'destroy',
        'detach',
        'diffassocusing',
        'diffkeysusing',
        'diffusing',
        'dispatch',
        'doesntcontain',
        'duplicates',
        'duplicatesstrict',
        'eachspread',
        'emit',
        'exec',
        'execute',
        'fetchall',
        'fetchdata',
        'fetchone',
        'fill',
        'find',
        'findall',
        'findbypk',
        'findone',
        'fire',
        'firstorfail',
        'flush',
        'forcedelete',
        'forget',
        'get',
        'getbuilder',
        'getheap',
        'getiterator',
        'getrepository',
        'handle',
        'hasmany',
        'hassole',
        'increment',
        'insert',
        'instance',
        'intersectassocusing',
        'intersectusing',
        'invoke',
        'load',
        'macro',
        'make',
        'mapinto',
        'mapspread',
        'maptodictionary',
        'maptogroups',
        'mixin',
        'offsetset',
        'offsetunset',
        'partition',
        'percentage',
        'persist',
        'pipe',
        'pipeinto',
        'pipethrough',
        'pop',
        'prepend',
        'pull',
        'push',
        'put',
        'query',
        'random',
        'reduce',
        'reducespread',
        'reducewithkeys',
        'remove',
        'reset',
        'resolve',
        'run',
        'save',
        'saveorfail',
        'search',
        'select',
        'send',
        'set',
        'shift',
        'skipuntil',
        'skipwhile',
        'sole',
        'some',
        'sortkeysusing',
        'splice',
        'sqlstatement',
        'store',
        'sync',
        'takeuntil',
        'takewhile',
        'tap',
        'times',
        'toggle',
        'transact',
        'transform',
        'truncate',
        'unless',
        'unlessempty',
        'unlessnotempty',
        'update',
        'when',
        'whenempty',
        'whennotempty',
        'where',
        'wherebetween',
        'wherein',
        'whereinstanceof',
        'wherenotbetween',
        'wherenotin',
        'wherenotnull',
        'wherenull',
        'wherestrict',
        'with',
        'write',
    ];

    /** @var array<string, string> by lower-cased name */
    private static array $registered = [];

    /** @var null|array<string, true> */
    private static ?array $helperMethods = null;

    /**
     * Read-only methods a module's view objects offer, by exact name, from the module's `boot()`. A name that takes
     * a callable on a core object, writes or queries is refused here (UNREGISTRABLE, CALLABLE_ARGUMENT), and so is
     * any other method of an object a view helper returns (ThemeLintHelpers). That last one can start when the core
     * adds a method: outside debug the name is then skipped and logged once, so the module still boots.
     *
     * @throws \InvalidArgumentException
     */
    public static function register(string ...$names): void
    {
        $add = [];

        foreach ($names as $name) {
            $key = strtolower($name);
            $refused = "->{$name}() cannot be registered as a read-only view method";

            if (
                preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1
                || in_array($key, self::UNREGISTRABLE, true)
                || isset(self::CALLABLE_ARGUMENT[$key])
            ) {
                throw new \InvalidArgumentException($refused);
            }

            if (self::strict() && isset(self::helperMethods()[$key])) {
                throw new \InvalidArgumentException($refused . ': an object a view helper returns has it');
            }

            $add[$key] = $name;
        }

        self::$registered += $add;
    }

    /**
     * The site's debug switch, not is_debug(): that one is on in every CLI process, and a production site's cron and
     * queue boot the module too. Without the app (a unit test) the name is refused.
     */
    private static function strict(): bool
    {
        return (
            !function_exists('config')
            || filter_var(config('app.debug'), FILTER_VALIDATE_BOOLEAN)
            || filter_var(config('app.development_mode'), FILTER_VALIDATE_BOOLEAN)
        );
    }

    /** @return list<string> */
    public static function registered(): array
    {
        // Read here, not in register(): a site registers on every request and lints next to never.
        foreach (array_intersect_key(self::$registered, self::helperMethods()) as $key => $name) {
            unset(self::$registered[$key]);
            logs('templates')->warning(
                "->{$name}() cannot be registered as a read-only view method: an object a view helper returns has it; views lose it",
            );
        }

        return array_keys(self::$registered);
    }

    /** @return array<string, true> */
    private static function helperMethods(): array
    {
        if (self::$helperMethods !== null) {
            return self::$helperMethods;
        }

        $names = [];

        foreach (ThemeLintHelpers::results() as $helper => $classes) {
            $direct = self::DIRECT[$helper] ?? [];

            // A helper whose own list is VALUE hands out plain values; VALUE's rules already cover their methods.
            if ($direct === self::VALUE) {
                continue;
            }

            foreach ($classes as $class) {
                foreach (( new \ReflectionClass($class) )->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    $name = strtolower($method->getName());

                    if (!in_array($name, $direct, true)) {
                        $names[$name] = true;
                    }
                }
            }
        }

        return self::$helperMethods = $names;
    }
}
