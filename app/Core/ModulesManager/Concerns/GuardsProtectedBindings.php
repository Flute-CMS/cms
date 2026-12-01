<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Concerns;

use Throwable;

/**
 * Keeps a module from silently redefining a protected core binding: identity before and after its registration,
 * and the policy for a changed one.
 */
trait GuardsProtectedBindings
{
    /**
     * Identity of the protected bindings, compared before and after a module; null when the container is unreadable.
     *
     * @param ?list<string> $keys the protected keys, by default from the config
     * @return ?array<string, array{mixed, mixed}>
     */
    protected static function protectedIdentity(\DI\Container $container, ?array $keys = null): ?array
    {
        static $source = null, $mutableSource = null, $definitions = null, $resolved = null;

        try {
            $source ??= new \ReflectionProperty(\DI\Container::class, 'definitionSource');
            $resolved ??= new \ReflectionProperty(\DI\Container::class, 'resolvedEntries');
            $definitions ??= new \ReflectionProperty(\DI\Definition\Source\DefinitionArray::class, 'definitions');
            $mutableSource ??= new \ReflectionProperty(\DI\Definition\Source\SourceChain::class, 'mutableSource');

            $chain = $source->getValue($container);
            if (!$chain instanceof \DI\Definition\Source\SourceChain) {
                return null;
            }
            $mutable = $mutableSource->getValue($chain);
            if ($mutable !== null && !$mutable instanceof \DI\Definition\Source\DefinitionArray) {
                return null;
            }

            $defined = $mutable === null ? [] : $definitions->getValue($mutable);
            $entries = $resolved->getValue($container);
        } catch (Throwable) {
            return null;
        }

        $identity = [];
        foreach ($keys ?? self::protectedBindingKeys() as $key) {
            $identity[$key] = [$defined[$key] ?? null, $entries[$key] ?? null];
        }

        return $identity;
    }

    /**
     * Signatures of every protected binding before a module runs; a key not yet defined is recorded as null, so a later definition counts as an override.
     *
     * @return array<string, string|null>
     */
    protected static function snapshotProtectedBindings(\DI\Container $container): array
    {
        $snapshot = [];

        foreach (self::protectedBindingKeys() as $key) {
            $snapshot[$key] = self::bindingSignature($container, $key);
        }

        return $snapshot;
    }

    /**
     * Reacts to protected bindings a module (re)defined: throws in debug, only warns in prod; allow-listed overrides only warn.
     *
     * @param array<string, string|null> $snapshot
     * @return array<string, string|null> the signatures as they are now
     */
    protected static function enforceProtectedBindings(
        \DI\Container $container,
        array $snapshot,
        string $moduleKey,
    ): array {
        if ($snapshot === []) {
            return [];
        }

        $debug = function_exists('is_debug') && is_debug();
        $now = [];

        foreach ($snapshot as $key => $before) {
            $now[$key] = self::bindingSignature($container, $key);
            $changed = $now[$key] !== $before;

            $action = self::decideProtectedBindingAction($changed, self::isOverrideAllowed($moduleKey, $key), $debug);

            if ($action === self::ACTION_OK) {
                continue;
            }

            if ($action === self::ACTION_WARN_ALLOWED) {
                logs('modules')->warning(
                    "[MODULE ISOLATION] Module \"{$moduleKey}\" overrides protected core binding "
                    . "\"{$key}\" (baselined in modules.allow_override).",
                );

                continue;
            }

            $message =
                "[MODULE ISOLATION] Module \"{$moduleKey}\" attempted to override protected core "
                . "binding \"{$key}\". Modules must not rebind core services.";

            logs('modules')->warning($message);

            if ($action === self::ACTION_THROW) {
                throw new \Flute\Core\ModulesManager\Exceptions\ProtectedBindingException($message);
            }
        }

        return $now;
    }

    /**
     * Pure policy: whether a changed protected key throws, warns or is allowed; no globals, so unit-testable.
     */
    public static function decideProtectedBindingAction(bool $changed, bool $allowed, bool $debug): string
    {
        if (!$changed) {
            return self::ACTION_OK;
        }

        if ($allowed) {
            return self::ACTION_WARN_ALLOWED;
        }

        // Unallowed override: fail-fast in debug, warn-only (inert) in prod so a
        // currently-working module load is never turned into a fatal.
        return $debug ? self::ACTION_THROW : self::ACTION_WARN_PROD;
    }

    /**
     * What a binding points at, so factory-to-factory rebinds are seen; null when undefined; never throws.
     */
    protected static function bindingSignature(\DI\Container $container, string $key): ?string
    {
        if (!$container->has($key)) {
            return null;
        }

        $fingerprint = self::definitionFingerprint($container, $key);

        try {
            $debug = $container->debugEntry($key);
        } catch (Throwable) {
            $debug = 'defined';
        }

        return $fingerprint === null ? $debug : $debug . '#' . $fingerprint;
    }

    /**
     * Content fingerprint of the entry's Definition, or null if unreadable. Not spl_object_id: ids are recycled between reads.
     */
    protected static function definitionFingerprint(\DI\Container $container, string $key): ?string
    {
        try {
            $reflection = new \ReflectionObject($container);

            if (!$reflection->hasProperty('definitionSource')) {
                return null;
            }

            $property = $reflection->getProperty('definitionSource');
            $source = $property->getValue($container);

            if (!is_object($source) || !method_exists($source, 'getDefinition')) {
                return null;
            }

            $definition = $source->getDefinition($key);

            if (!$definition instanceof \DI\Definition\Definition) {
                return null;
            }

            return get_class($definition) . ':' . self::definitionTarget($definition);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * What a definition resolves to, as a stable string: the closure's
     * declaration site for factories, the target class/entry otherwise.
     */
    protected static function definitionTarget(\DI\Definition\Definition $definition): string
    {
        if ($definition instanceof \DI\Definition\FactoryDefinition) {
            $callable = $definition->getCallable();

            if ($callable instanceof \Closure) {
                $function = new \ReflectionFunction($callable);

                return (string) $function->getFileName() . ':' . $function->getStartLine();
            }

            if (is_array($callable)) {
                $target = $callable[0] ?? '';

                return (
                    ( is_object($target) ? get_class($target) : (string) $target )
                    . '::'
                    . (string) ( $callable[1] ?? '' )
                );
            }

            return is_string($callable) ? $callable : gettype($callable);
        }

        if ($definition instanceof \DI\Definition\Reference) {
            return $definition->getTargetEntryName();
        }

        if ($definition instanceof \DI\Definition\ObjectDefinition) {
            return $definition->getClassName();
        }

        return (string) $definition;
    }

    /**
     * @return list<string>
     */
    protected static function protectedBindingKeys(): array
    {
        if (!function_exists('config')) {
            return [];
        }

        try {
            $keys = config('modules.protected_bindings', []);
        } catch (Throwable) {
            return [];
        }

        if (!is_array($keys)) {
            return [];
        }

        $result = [];

        foreach ($keys as $key) {
            if (is_string($key) && $key !== '') {
                $result[] = $key;
            }
        }

        return $result;
    }

    protected static function isOverrideAllowed(string $moduleKey, string $bindingKey): bool
    {
        if ($moduleKey === '' || !function_exists('config')) {
            return false;
        }

        try {
            $allow = config('modules.allow_override', []);
        } catch (Throwable) {
            return false;
        }

        if (!is_array($allow) || !isset($allow[$moduleKey])) {
            return false;
        }

        $entry = $allow[$moduleKey];

        if ($entry === '*') {
            return true;
        }

        return is_array($entry) && in_array($bindingKey, $entry, true);
    }
}
