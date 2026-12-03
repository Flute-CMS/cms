<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Inserts\InsertInjector;
use Flute\Core\Modules\Studio\Inserts\ViewTrail;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InsertInjectorTest extends TestCase
{
    private const PAGE = '<html><body><div id="box"><p class="a">One</p><p class="b">Two</p></div><img class="logo" src="x"></body></html>';

    public function test_positions_splice_at_the_right_offsets(): void
    {
        [$html, $lost] = $this->inject(self::PAGE, [
            self::insert('1', ['tag' => 'p', 'classes' => ['a'], 'root' => '#box'], 'before'),
            self::insert('2', ['tag' => 'p', 'classes' => ['a'], 'root' => '#box'], 'after'),
            self::insert('3', ['tag' => 'div', 'id' => 'box'], 'prepend'),
            self::insert('4', ['tag' => 'div', 'id' => 'box'], 'append'),
            self::insert('5', ['tag' => 'img', 'classes' => ['logo']], 'after'),
        ]);

        self::assertSame([], $lost);
        self::assertSame(
            '<html><body><div id="box">[3][1]<p class="a">One</p>[2]<p class="b">Two</p>[4]</div>'
            . '<img class="logo" src="x">[5]</body></html>',
            $html,
        );
    }

    public function test_one_spot_nests_outer_around_inner_then_keeps_list_order(): void
    {
        [$html] = $this->inject(self::PAGE, [
            self::insert('1', ['tag' => 'div', 'id' => 'box'], 'append'),
            self::insert('2', ['tag' => 'p', 'classes' => ['b'], 'root' => '#box'], 'after'),
            self::insert('3', ['tag' => 'div', 'id' => 'box'], 'append'),
            self::insert('4', ['tag' => 'p', 'classes' => ['b'], 'root' => '#box'], 'append'),
        ]);

        self::assertStringContainsString('<p class="b">Two[4]</p>[2][1][3]</div>', $html);
    }

    public function test_lost_inserts_are_reported_and_left_out(): void
    {
        [$html, $lost] = $this->inject(self::PAGE, [
            self::insert('gone', ['tag' => 'section', 'classes' => ['promo'], 'text' => 'Sale']),
            self::insert('ok', ['tag' => 'p', 'classes' => ['b'], 'root' => '#box']),
        ]);

        self::assertSame(['gone'], $lost);
        self::assertStringNotContainsString('[gone]', $html);
        self::assertStringContainsString('Two</p>[ok]', $html);
    }

    public function test_canvas_wraps_each_insert_for_the_editor(): void
    {
        [$html] = $this->inject(self::PAGE, [self::insert('7', ['tag' => 'div', 'id' => 'box'], 'append')], true);

        self::assertStringContainsString(
            '<div data-fs-insert="7" data-fs-insert-position="append">[7]</div></div>',
            $html,
        );
    }

    public function test_no_inserts_means_no_scan(): void
    {
        $injector = $this->injector();
        [$html, $lost] = $injector->inject(self::PAGE, [], false, static fn(): string => 'x');

        self::assertSame(self::PAGE, $html);
        self::assertSame([], $lost);
        self::assertSame(0, $injector->scans());
    }

    public function test_skip_rules(): void
    {
        $html = new Response(self::PAGE, 200, ['Content-Type' => 'text/html; charset=UTF-8']);

        self::assertFalse(InsertInjector::skips($html, '/'));
        self::assertTrue(InsertInjector::skips($html, '/admin/pages'));
        self::assertTrue(InsertInjector::skips($html, '/api/users'));
        self::assertTrue(InsertInjector::skips($html, '/_profiler/x'));
        self::assertTrue(InsertInjector::skips($html, '/wire'));
        self::assertTrue(InsertInjector::skips(new JsonResponse(['a' => '</html>']), '/'));
        self::assertTrue(InsertInjector::skips(new Response('<div>partial</div>'), '/'));
        self::assertTrue(InsertInjector::skips(new Response(self::PAGE, 404), '/'));
        self::assertTrue(InsertInjector::skips(new StreamedResponse(static fn() => null), '/'));
        self::assertTrue(InsertInjector::skips(new BinaryFileResponse(__FILE__), '/'));
    }

    /**
     * @param list<array> $inserts
     * @return array{0: string, 1: list<string>}
     */
    private function inject(string $html, array $inserts, bool $canvas = false): array
    {
        return $this->injector()->inject(
            $html,
            $inserts,
            $canvas,
            static fn(array $insert): string => '[' . $insert['id'] . ']',
        );
    }

    private function injector(): InsertInjector
    {
        return new InsertInjector(
            new SiteView(new SiteLayers(SiteDatabase::make())),
            new SectionRenderer(new SectionRegistry()),
            new ViewTrail(),
        );
    }

    private static function insert(string $id, array $anchor, string $position = 'after'): array
    {
        return [
            'id' => $id,
            'scope' => 'global',
            'anchor' => $anchor,
            'position' => $position,
            'content' => [],
            'enabled' => true,
        ];
    }
}
