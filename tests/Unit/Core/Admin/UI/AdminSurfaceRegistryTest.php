<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Tests\Support\FluteTestCase;

/**
 * The registry IS the admin surface allow-list: only registered ids resolve;
 * an unknown id yields null so the controllers can map it to 404 (no request
 * string can reach an unregistered surface). Mirror of the public WireRegistry
 * contract.
 */
final class AdminSurfaceRegistryTest extends FluteTestCase
{
    public function testUnknownIdResolvesToNull(): void
    {
        $registry = new AdminSurfaceRegistry();

        self::assertNull($registry->get('nope'));
        self::assertFalse($registry->has('nope'));
    }

    public function testRegisterThenGetByDeclaredId(): void
    {
        $registry = new AdminSurfaceRegistry();
        $surface = new AdminSurfaceRegistryTestSurface('user.edit');

        $registry->register($surface);

        self::assertTrue($registry->has('user.edit'));
        self::assertSame($surface, $registry->get('user.edit'));
        self::assertSame(['user.edit' => $surface], $registry->all());
    }

    public function testReRegisterSameIdReplaces(): void
    {
        $registry = new AdminSurfaceRegistry();
        $first = new AdminSurfaceRegistryTestSurface('dup');
        $second = new AdminSurfaceRegistryTestSurface('dup');

        $registry->register($first)->register($second);

        self::assertCount(1, $registry->all());
        self::assertSame($second, $registry->get('dup'));
    }
}

final class AdminSurfaceRegistryTestSurface implements AdminSurface
{
    public function __construct(
        private readonly string $id,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        return '<div>' . $this->id . '</div>';
    }
}
