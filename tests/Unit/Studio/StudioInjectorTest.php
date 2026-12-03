<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Http\StudioChrome;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Http\StudioShellGate;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class StudioInjectorTest extends FluteTestCase
{
    public function test_only_the_known_values_open_a_studio_surface(): void
    {
        self::assertSame(StudioInjector::SHELL, StudioInjector::modeOf('1'));
        self::assertSame(StudioInjector::CANVAS, StudioInjector::modeOf('canvas'));
        self::assertSame(StudioInjector::PALETTE, StudioInjector::modeOf('palette'));

        foreach (['', '0', '2', 'shell', 'CANVAS', 'PALETTE', 'true'] as $value) {
            self::assertSame('', StudioInjector::modeOf($value), $value);
        }
    }

    public function test_canvas_surface_carries_the_agent_and_no_panel(): void
    {
        $canvas = (string) file_get_contents(self::view('canvas'));

        self::assertStringContainsString('data-studio-canvas', $canvas);
        self::assertStringNotContainsString(StudioInjector::MARKER, $canvas);
        self::assertStringNotContainsString('studio-chrome', $canvas);
    }

    public function test_shell_surface_frames_the_page_instead_of_hosting_it(): void
    {
        $shell = (string) file_get_contents(self::view('shell'));

        self::assertStringContainsString('<iframe', $shell);
        self::assertStringContainsString('data-studio-frame', $shell);
        self::assertStringContainsString('{{ $canvas }}', $shell);
    }

    public function test_shell_gets_no_site_skin_nor_site_css(): void
    {
        $shell = (string) file_get_contents(self::view('shell'));
        $params = array_map(
            static fn(\ReflectionParameter $p): string => $p->getName(),
            ( new \ReflectionMethod(StudioChrome::class, 'shell') )->getParameters(),
        );

        // The site head (skin `<style data-studio-draft>`, `<style data-studio-custom-css>`) is the canvas's only.
        self::assertNotContains('head', $params);
        self::assertStringNotContainsString('$head', $shell);
        self::assertStringNotContainsString('data-studio-custom-css', $shell);
        self::assertStringNotContainsString('data-studio-draft', $shell);
    }

    private static function view(string $name): string
    {
        return self::projectPath('app/Core/Modules/Studio/Resources/views/editor/' . $name . '.blade.php');
    }

    public function test_canvas_url_keeps_the_page_and_its_query(): void
    {
        self::assertSame('/news?page=2&studio=canvas', StudioInjector::urlOf(
            '/news',
            ['page' => '2', 'studio' => '1'],
            StudioInjector::CANVAS,
        ));

        self::assertSame('/?studio=1', StudioInjector::urlOf('/', [], StudioInjector::SHELL));
        self::assertSame('/news', StudioInjector::urlOf('/news', ['studio' => '1'], ''));
    }

    public function test_editor_only_paths_are_skipped(): void
    {
        foreach (['/admin', '/admin/users', '/api/x', '/wire', '/_debug', '/live/x'] as $path) {
            self::assertTrue(StudioInjector::skipped($path), $path);
        }

        foreach (['/', '/news', '/administration', '/apiary'] as $path) {
            self::assertFalse(StudioInjector::skipped($path), $path);
        }
    }

    public function test_the_shell_is_served_only_to_a_top_level_navigation(): void
    {
        $navigate = FluteRequest::create('/?studio=1');
        $navigate->headers->set('Sec-Fetch-Mode', 'navigate');
        $fetch = FluteRequest::create('/?studio=1');
        $fetch->headers->set('X-Flute-Soft', '1');
        // A navigation a service worker passes on: Firefox sends it without `navigate`.
        $passed = FluteRequest::create('/?studio=1');
        $passed->headers->set('Sec-Fetch-Mode', 'same-origin');
        $htmx = FluteRequest::create('/?studio=1');
        $htmx->headers->set('HX-Request', 'true');

        self::assertFalse(StudioShellGate::fetched($navigate));
        self::assertFalse(StudioShellGate::fetched(FluteRequest::create('/?studio=1')));
        self::assertFalse(StudioShellGate::fetched($passed));
        self::assertTrue(StudioShellGate::fetched($fetch));
        self::assertTrue(StudioShellGate::fetched($htmx));
    }

    public function test_draft_markup_is_never_indexed_nor_cached(): void
    {
        $response = new Response('<html></html>');
        StudioInjector::seal($response);

        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_custom_css_fields_have_no_payload_without_the_right(): void
    {
        self::assertSame([], StudioChrome::cssTools(false, '.a { color: red }'));

        $allowed = StudioChrome::cssTools(true, '.a { color: red }');

        self::assertSame('.a { color: red }', $allowed['site']);
        self::assertArrayHasKey('block', $allowed['limits']);
    }
}
