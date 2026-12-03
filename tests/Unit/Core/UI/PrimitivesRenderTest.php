<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\Template\Blade;
use Flute\Core\Template\FluteBladeApplication as Container;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Contracts\View\Factory as FactoryContract;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Component;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Render smoke for core UI primitives via bare Blade: expected BEM classes and attributes appear.
 */
final class PrimitivesRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/flute-primitives-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);

        // Stub `<x-icon>` so icon-using primitives (alert, badge) render standalone.
        $this->mkfile('main/icon-stub.blade.php', '<svg data-icon-stub {{ $attributes }}></svg>');
    }

    protected function tearDown(): void
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);

        $this->rrmdir($this->tmp);
        parent::tearDown();
    }

    /** @return array<string, array{0:string, 1:string[]}> probe markup + required substrings */
    public static function primitiveProvider(): array
    {
        return [
            'button' => [
                '<x-button type="accent" size="small">Go</x-button>',
                ['class="button button--primary button--sm"', 'Go'],
            ],
            'link' => ['<x-link href="/x">L</x-link>', ['class="link"', 'href="/x"']],
            'badge' => [
                '<x-badge type="success" size="tiny">B</x-badge>',
                ['badge', 'badge--secondary', 'badge--success', 'badge--sm', 'badge__label'],
            ],
            // Solid fill only resolves through the vendor compound `.badge--primary.badge--danger`,
            // so both the variant and the colour class must be emitted.
            'badge-solid' => [
                '<x-badge type="error" variant="primary">B</x-badge>',
                ['badge--primary', 'badge--danger'],
            ],
            'badge-soft' => [
                '<x-badge type="warning" soft>B</x-badge>',
                ['badge--soft', 'badge--warning'],
            ],
            'badge-anchor' => [
                '<x-badge-anchor><img src="/a.png" alt="A">'
                    . '<x-badge placement="top-right" type="danger" variant="primary" size="tiny">3</x-badge>'
                    . '</x-badge-anchor>',
                ['class="badge-anchor"', '<img src="/a.png" alt="A">', 'badge--top-right', 'badge--primary'],
            ],
            // An unplaced badge stays inline — no absolute positioning without an anchor.
            'badge-unplaced' => [
                '<x-badge>1</x-badge>',
                ['class="badge badge--secondary badge--default"'],
            ],
            'chip' => [
                '<x-chip variant="danger" soft>C</x-chip>',
                ['chip', 'chip--danger', 'chip--soft', 'chip__label'],
            ],
            'card' => [
                '<x-card title="T">Body</x-card>',
                ['card card--default', 'card__header', 'card__title', 'card__content'],
            ],
            'alert' => [
                '<x-alert type="error">A</x-alert>',
                ['alert alert--danger', 'alert__indicator', 'alert__content', 'close-button'],
            ],
            'separator' => [
                '<x-separator orientation="vertical" />',
                [
                    'separator separator--vertical',
                    'role="separator"',
                    'data-slot="separator"',
                    'data-orientation="vertical"',
                ],
            ],
            'separator-labelled' => [
                '<x-separator>OR</x-separator>',
                [
                    'separator__container separator__container--horizontal',
                    'data-slot="separator"',
                    'data-orientation="horizontal"',
                    '<div class="separator__line" aria-hidden="true"><div class="separator separator--horizontal separator--default"></div></div>',
                    '<span class="separator__content separator__content--horizontal">OR</span>',
                ],
            ],
            'separator-labelled-vertical' => [
                '<x-separator orientation="vertical" variant="secondary">OR</x-separator>',
                [
                    'separator__container separator__container--vertical',
                    '<div class="separator separator--vertical separator--secondary separator__line" aria-hidden="true"></div>',
                    'separator__content--vertical',
                ],
            ],
            'skeleton' => [
                '<x-skeleton animation="shimmer" width="4rem" />',
                ['skeleton skeleton--shimmer', 'width:4rem'],
            ],
            'spinner' => ['<x-spinner size="lg" color="accent" />', ['spinner spinner--lg spinner--accent', '<svg']],
            'avatar' => ['<x-avatar fallback="AB" size="sm" />', ['avatar avatar--sm', 'avatar__fallback', 'AB']],
            'avatar initial from the name' => [
                '<x-avatar fallback="_" alt="__скорость" />',
                ['avatar__fallback--default">С<'],
            ],
            'img' => [
                '<x-img src="https://elsewhere.example/a.png" class="art" alt="A" />',
                ['<img src="https://elsewhere.example/a.png" class="art" alt="A" loading="lazy" decoding="async">'],
            ],
            'progress-bar' => [
                '<x-progress-bar :value="60" variant="success" showValue />',
                ['progress-bar progress-bar--success', 'progress-bar__fill', 'aria-valuenow="60"', '--fill:60'],
            ],
            'progress-circle' => [
                '<x-progress-circle :value="50" />',
                ['progress-circle', 'progress-circle__track', 'progress-circle__fill-circle', 'aria-valuenow="50"'],
            ],
            'meter' => [
                '<x-meter :value="30" variant="warning" />',
                ['meter meter--warning', 'meter__fill', 'aria-valuenow="30"'],
            ],
            'typography' => [
                '<x-typography variant="h2" as="h1">T</x-typography>',
                ['<h1', 'typography typography--h2'],
            ],
            'typography-prose' => [
                '<x-typography-prose as="article"><h2>T</h2></x-typography-prose>',
                ['<article', 'class="typography-prose"', '<h2>T</h2>'],
            ],
            'scroll-shadow' => [
                '<x-scroll-shadow orientation="horizontal">X</x-scroll-shadow>',
                ['scroll-shadow scroll-shadow--horizontal'],
            ],
        ];
    }

    /**
     * @param string[] $mustContain
     */
    #[DataProvider('primitiveProvider')]
    public function test_primitive_renders_with_key_classes(string $markup, array $mustContain): void
    {
        $blade = $this->makeBlade();
        $this->mkfile('main/probe.blade.php', $markup);

        $html = trim($blade->render('probe'));

        foreach ($mustContain as $needle) {
            self::assertStringContainsString($needle, $html, "primitive output missing: {$needle}\n{$html}");
        }
    }

    /**
     * Alert role follows severity (danger/warning interrupt); the caller may still override it.
     */
    public function test_alert_role_follows_severity_and_stays_overridable(): void
    {
        $blade = $this->makeBlade();

        foreach ([
            'error' => 'alert',
            'danger' => 'alert',
            'warning' => 'alert',
            'info' => 'status',
            'success' => 'status',
            'default' => 'status',
        ] as $type => $role) {
            $this->mkfile("main/alert-{$type}.blade.php", '<x-alert type="' . $type . '">A</x-alert>');
            $html = trim($blade->render("alert-{$type}"));

            self::assertStringContainsString('role="' . $role . '"', $html, "alert type={$type}\n{$html}");
            self::assertStringNotContainsString(
                'role="' . ( $role === 'alert' ? 'status' : 'alert' ) . '"',
                $html,
                $html,
            );
        }

        $this->mkfile('main/alert-override.blade.php', '<x-alert type="info" role="alert">A</x-alert>');
        $override = trim($blade->render('alert-override'));
        self::assertStringContainsString('role="alert"', $override, $override);
        self::assertStringNotContainsString('role="status"', $override, $override);
    }

    private function makeBlade(): Blade
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();

        $container = new Container();
        IlluminateContainer::setInstance($container);

        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache-' . bin2hex(random_bytes(4)), $container);
        $container->bind(FactoryContract::class, static fn() => $container->get('view'));

        // Real kit views under ui::; path() is not loaded in the bare bootstrap.
        $blade->addNamespace(
            UIKitServiceProvider::VIEW_NAMESPACE,
            dirname(__DIR__, 4) . '/app/Core/UI/Resources/views',
        );

        // Register every core `<x-*>` alias (button => ui::components.button, …).
        UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());
        require_once dirname(__DIR__, 3) . '/Support/blade-helpers.php';
        $blade->compiler()->component('icon-stub', 'icon');

        return $blade;
    }

    private function mkfile(string $relative, string $contents): void
    {
        $full = $this->tmp . '/' . $relative;
        @mkdir(dirname($full), 0o777, true);
        file_put_contents($full, $contents);
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
