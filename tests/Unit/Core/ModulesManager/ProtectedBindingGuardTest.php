<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use DI\Container;
use Flute\Core\ModulesManager\ModuleRegister;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

use function DI\factory;
use function DI\value;

/**
 * A module must not override a protected core binding: fail fast in debug, warn only in prod.
 */
final class ProtectedBindingGuardTest extends FluteTestCase
{
    /**
     * Unchanged → ok; allow-listed override → warn; otherwise throw in debug, warn (no fatal) in prod.
     */
    public function test_policy_throws_in_debug_warns_in_prod(): void
    {
        self::assertSame(ModuleRegister::ACTION_OK, ModuleRegister::decideProtectedBindingAction(false, false, true));
        self::assertSame(ModuleRegister::ACTION_OK, ModuleRegister::decideProtectedBindingAction(false, true, false));

        self::assertSame(ModuleRegister::ACTION_WARN_ALLOWED, ModuleRegister::decideProtectedBindingAction(
            true,
            true,
            true,
        ));
        self::assertSame(ModuleRegister::ACTION_WARN_ALLOWED, ModuleRegister::decideProtectedBindingAction(
            true,
            true,
            false,
        ));

        self::assertSame(ModuleRegister::ACTION_THROW, ModuleRegister::decideProtectedBindingAction(true, false, true));
        self::assertSame(ModuleRegister::ACTION_WARN_PROD, ModuleRegister::decideProtectedBindingAction(
            true,
            false,
            false,
        ));
    }

    /**
     * Factory-to-factory rebinds must change the signature: debugEntry() renders both as "Factory".
     */
    public function test_signature_detects_factory_rebind(): void
    {
        $container = new Container();
        $container->set('core.service', factory(static fn(): int => 1));

        $before = $this->signature($container, 'core.service');

        $container->set('core.service', factory(static fn(): int => 2));

        $after = $this->signature($container, 'core.service');

        self::assertNotNull($before);
        self::assertNotSame($before, $after, 'A factory→factory rebind must be detected as an override.');
    }

    public function test_signature_is_null_for_undefined_key_and_stable_without_change(): void
    {
        $container = new Container();

        self::assertNull($this->signature($container, 'missing.key'));

        $container->set('core.value', value('x'));
        $sig = $this->signature($container, 'core.value');

        self::assertNotNull($sig);
        self::assertSame($sig, $this->signature($container, 'core.value'), 'Signature is stable without a rebind.');
    }

    /**
     * Cheap pre-check before the signature read: changes only when a protected key is set.
     */
    public function test_identity_changes_only_when_a_protected_entry_is_set(): void
    {
        $container = new Container();
        $container->set('core.service', factory(static fn(): int => 1));
        $identity = $this->method('protectedIdentity');
        $keys = ['core.service', 'core.value'];

        $before = $identity->invoke(null, $container, $keys);
        $container->set('module.own', factory(static fn(): int => 3));
        self::assertNotNull($before);
        self::assertSame($before, $identity->invoke(null, $container, $keys), 'another key is not a protected one');

        $container->set('core.service', factory(static fn(): int => 2));
        $afterDefinition = $identity->invoke(null, $container, $keys);
        self::assertNotSame($before, $afterDefinition, 'a rebound definition');

        $container->set('core.value', new \stdClass());
        self::assertNotSame($afterDefinition, $identity->invoke(null, $container, $keys), 'a value set as it is');
    }

    public function test_override_allow_list_matching(): void
    {
        $method = $this->method('isOverrideAllowed');

        // No allow_override config in test env → nothing is allowed.
        self::assertFalse($method->invoke(null, 'AnyModule', 'core.service'));
        self::assertFalse($method->invoke(null, '', 'core.service'));
    }

    private function signature(Container $container, string $key): ?string
    {
        $method = $this->method('bindingSignature');

        /** @var string|null $result */
        $result = $method->invoke(null, $container, $key);

        return $result;
    }

    private function method(string $name): ReflectionMethod
    {
        $method = new ReflectionMethod(ModuleRegister::class, $name);
        $method->setAccessible(true);

        return $method;
    }
}
