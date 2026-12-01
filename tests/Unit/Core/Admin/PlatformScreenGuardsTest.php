<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Components\Cells\BadgeLink;
use Flute\Admin\Platform\Concerns\HandlesScreenModals;
use Flute\Admin\Platform\Repository;
use Flute\Admin\Platform\Screen;
use Flute\Tests\Support\ComponentTestFactory;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Contracts\Support\Htmlable;
use stdClass;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PlatformScreenGuardsTest extends FluteTestCase
{
    public function testOnlyRepositoryBuildersCanBeNamedAsModal(): void
    {
        $screen = new PlatformScreenGuardsModalFixture();

        self::assertTrue($screen->allows('editModal'));
        self::assertTrue($screen->allows('privateModal'));
        self::assertFalse($screen->allows('deleteEverything'));
        self::assertFalse($screen->allows('rename'));
        self::assertFalse($screen->allows('untypedModal'));
        self::assertFalse($screen->allows('missing'));
    }

    public function testBadgeLinkEscapesRowDataAndIsNeverCompiledAsBlade(): void
    {
        $row = new stdClass();
        $row->name = '"><script>{{ 1 }}';

        $badge = new BadgeLink('{{ 1 }}', $row, '/admin/users/:name');
        $view = $badge->resolveView();

        self::assertInstanceOf(Htmlable::class, $view);
        $html = $view->toHtml();
        self::assertStringNotContainsString('"><script>', $html);
        self::assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
        self::assertStringContainsString('{{ 1 }}', $html);
    }

    public function testScreenRefusesRenderBeforeMountWhenAccessIsDenied(): void
    {
        $screen = ComponentTestFactory::make(PlatformScreenGuardsScreenFixture::class, ['component' => 'x/render']);
        $screen->allowed = true;
        self::assertSame($screen, $screen->boot([], []));

        $denied = ComponentTestFactory::make(PlatformScreenGuardsScreenFixture::class, ['component' => 'x/render']);
        $this->expectException(AccessDeniedHttpException::class);
        $denied->boot([], []);
    }

    public function testTamperedSignedPropFallsBackToItsDefault(): void
    {
        $screen = ComponentTestFactory::make(PlatformScreenGuardsSignedFixture::class, ['userId' => '9']);
        $screen->boot([], []);

        self::assertSame(5, $screen->userId);

        $strict = ComponentTestFactory::make(PlatformScreenGuardsStrictFixture::class, ['ownerId' => '3']);
        $this->expectException(AccessDeniedHttpException::class);
        $strict->boot([], []);
    }

    public function testBadgeLinkDropsScriptSchemes(): void
    {
        foreach ([
            'javascript:alert(1)',
            "java\tscript:alert(1)",
            "java\nscript:alert(1)",
            "\rjavascript:alert(1)",
        ] as $url) {
            $badge = new BadgeLink('x', new stdClass(), $url);

            self::assertStringContainsString('href="#"', $badge->resolveView()->toHtml(), json_encode($url) ?: '');
        }

        $local = new BadgeLink('x', new stdClass(), '/admin/users/1');
        self::assertStringContainsString('href="/admin/users/1"', $local->resolveView()->toHtml());
    }
}

final class PlatformScreenGuardsModalFixture
{
    use HandlesScreenModals;

    /** @var string|null */
    public $modalId = null;

    /** @var mixed */
    public $modalParams = null;

    public function allows(string $method): bool
    {
        return $this->isAllowedModalMethod($method);
    }

    public function editModal(Repository $parameters): void
    {
    }

    public function deleteEverything(): void
    {
    }

    public function rename(string $name): void
    {
    }

    /** @param mixed $parameters */
    public function untypedModal($parameters): void
    {
    }

    private function privateModal(Repository $parameters): void
    {
    }
}

final class PlatformScreenGuardsScreenFixture extends Screen
{
    public bool $allowed = false;

    public function layout(): array
    {
        return [];
    }

    protected function checkAccess(): bool
    {
        return $this->allowed;
    }
}

final class PlatformScreenGuardsSignedFixture extends Screen
{
    public int $userId = 5;

    public function layout(): array
    {
        return [];
    }

    protected function checkAccess(): bool
    {
        return true;
    }
}

final class PlatformScreenGuardsStrictFixture extends Screen
{
    public int $ownerId;

    public function layout(): array
    {
        return [];
    }

    protected function checkAccess(): bool
    {
        return true;
    }
}

namespace Flute\Admin\Platform;

if (!function_exists(__NAMESPACE__ . '\validator')) {
    /** The unit suite boots no container; boot() only stores the validator. */
    function validator(): null
    {
        return null;
    }
}

if (!function_exists(__NAMESPACE__ . '\logs')) {
    function logs(): \Psr\Log\LoggerInterface
    {
        return new \Psr\Log\NullLogger();
    }
}

if (!function_exists(__NAMESPACE__ . '\request')) {
    function request(): \Symfony\Component\HttpFoundation\Request
    {
        return new \Symfony\Component\HttpFoundation\Request();
    }
}
