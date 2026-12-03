<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;
use PHPUnit\Framework\TestCase;

final class InsertStoreTest extends TestCase
{
    private const ANCHOR = [
        'tag' => 'h6',
        'classes' => ['footer__socials-title'],
        'root' => '#footer',
        'text' => 'Our Socials',
    ];

    private SiteLayers $layers;

    /** @var list<string> */
    private array $rights = ['sections.edit'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->layers = new SiteLayers(SiteDatabase::make());
    }

    public function test_add_creates_a_draft_insert_with_a_default_section(): void
    {
        $store = $this->store();
        ['revision' => $revision, 'id' => $id] = $store->add(
            self::ANCHOR,
            'after',
            '',
            '/servers',
            TextSection::key(),
            0,
        );

        self::assertSame(1, $revision);
        $insert = $store->find($id);
        self::assertSame('page:/servers', $insert['scope']);
        self::assertSame('after', $insert['position']);
        self::assertTrue($insert['enabled']);
        self::assertSame('h6', $insert['anchor']['tag']);
        self::assertSame(TextSection::key(), $insert['content'][0]['type']);
        self::assertNull($this->layers->get('inserts')['published'], 'nothing is live before publish');
    }

    public function test_edits_move_toggle_reanchor_remove(): void
    {
        $store = $this->store();
        ['revision' => $rev, 'id' => $id] = $store->add(self::ANCHOR, 'after', 'global', '/', TextSection::key(), 0);
        $node = $store->find($id)['content'][0]['id'];

        $rev = $store->settings($id, $node, ['body' => '<p>Hello</p><script>x</script>'], $rev);
        self::assertStringStartsWith('<p>Hello</p>', $store->find($id)['content'][0]['settings']['body']);
        self::assertStringNotContainsString('<script', $store->find($id)['content'][0]['settings']['body']);

        $rev = $store->move($id, 'prepend', null, $rev);
        self::assertSame('prepend', $store->find($id)['position']);

        $rev = $store->toggle($id, $rev);
        self::assertFalse($store->find($id)['enabled']);

        $rev = $store->reanchor($id, ['tag' => 'footer', 'id' => 'footer'], $rev);
        self::assertSame('footer', $store->find($id)['anchor']['id']);
        self::assertSame('prepend', $store->find($id)['position']);

        $store->remove($id, $rev);
        self::assertSame([], $store->draft());
    }

    public function test_bad_input_is_rejected(): void
    {
        $store = $this->store();

        foreach ([
            static fn() => $store->add(self::ANCHOR, 'inside', '', '/', TextSection::key(), 0),
            static fn() => $store->add(['tag' => 'script'], 'after', '', '/', TextSection::key(), 0),
            static fn() => $store->add(self::ANCHOR, 'after', 'page:no-slash', '/', TextSection::key(), 0),
            static fn() => $store->add(self::ANCHOR, 'after', '', '/', 'no.such.type', 0),
            static fn() => $store->add(['tag' => 'img'], 'append', '', '/', TextSection::key(), 0),
            static fn() => $store->add(['tag' => 'body'], 'before', '', '/', TextSection::key(), 0),
            static fn() => $store->remove('missing', 0),
        ] as $n => $call) {
            try {
                $call();
                self::fail('accepted case ' . $n);
            } catch (\InvalidArgumentException|SectionDocumentException) {
                self::addToAssertionCount(1);
            }
        }

        $this->expectException(StaleRevisionException::class);
        $store->add(self::ANCHOR, 'after', '', '/', TextSection::key(), 7);
    }

    public function test_editing_needs_sections_edit(): void
    {
        $this->rights = [];

        $this->expectException(SectionDocumentException::class);
        $this->store()->add(self::ANCHOR, 'after', '', '/', TextSection::key(), 0);
    }

    public function test_html_code_is_boss_only_but_others_may_move_and_delete(): void
    {
        $this->rights = ['sections.edit', HtmlSection::PERMISSION];
        $boss = $this->store();
        ['revision' => $rev, 'id' => $id] = $boss->add(self::ANCHOR, 'after', '', '/', HtmlSection::KEY, 0);
        $node = $boss->find($id)['content'][0]['id'];
        $rev = $boss->settings($id, $node, ['code' => '<div class="promo">Hi</div><script>go()</script>'], $rev);
        self::assertSame(
            '<div class="promo">Hi</div><script>go()</script>',
            $boss->find($id)['content'][0]['settings']['code'],
        );

        $this->rights = ['sections.edit'];
        $editor = $this->store();

        foreach ([
            static fn() => $editor->add(self::ANCHOR, 'before', '', '/', HtmlSection::KEY, $rev),
            static fn() => $editor->settings($id, $node, ['code' => '<script>steal()</script>'], $rev),
        ] as $n => $call) {
            try {
                $call();
                self::fail('non-boss wrote HTML code, case ' . $n);
            } catch (SectionDocumentException $e) {
                self::assertSame(['html' => 'forbidden'], $e->errors);
            }
        }

        $rev = $editor->move($id, 'before', null, $rev);
        $rev = $editor->reanchor($id, ['tag' => 'footer', 'id' => 'footer'], $rev);
        $rev = $editor->toggle($id, $rev);
        self::assertSame(
            '<div class="promo">Hi</div><script>go()</script>',
            $editor->find($id)['content'][0]['settings']['code'],
        );

        $editor->remove($id, $rev);
        self::assertSame([], $editor->draft());
    }

    public function test_showing_html_code_on_more_pages_takes_the_html_right(): void
    {
        $this->rights = ['sections.edit', HtmlSection::PERMISSION];
        $boss = $this->store();
        ['revision' => $rev, 'id' => $id] = $boss->add(self::ANCHOR, 'after', '', '/news', HtmlSection::KEY, 0);
        $node = $boss->find($id)['content'][0]['id'];
        $rev = $boss->settings($id, $node, ['code' => '<script>go()</script>'], $rev);
        $rev = $boss->toggle($id, $rev);

        $this->rights = ['sections.edit'];
        $editor = $this->store();

        $widened = static function (\Closure $call, string $case): void {
            try {
                $call();
                self::fail('a non-boss widened HTML code: ' . $case);
            } catch (SectionDocumentException $e) {
                self::assertSame(['html' => 'forbidden'], $e->errors, $case);
            }
        };

        $widened(static fn() => $editor->toggle($id, $rev), 'switched on');
        $rev = $editor->scopeTo($id, 'global', '/', $rev);
        $rev = $editor->scopeTo($id, 'page:/news', '/', $rev);

        $this->rights = ['sections.edit', HtmlSection::PERMISSION];
        $rev = $this->store()->toggle($id, $rev);
        $this->rights = ['sections.edit'];
        $widened(static fn() => $editor->scopeTo($id, 'global', '/', $rev), 'made global');

        $rev = $editor->scopeTo($id, 'page:/rules', '/', $rev);
        self::assertSame('page:/rules', $editor->find($id)['scope'], 'a move to another page stays allowed');
        $this->expectException(SectionDocumentException::class);
        $editor->scopeTo($id, 'view:flute::layouts.footer', '/', $rev);
    }

    public function test_html_code_kept_in_old_slots_counts_as_html_code(): void
    {
        $node = ['id' => 'h1', 'type' => HtmlSection::KEY, 'settings' => ['code' => '<script>x()</script>']];

        $this->expectException(SectionDocumentException::class);
        HtmlSection::guard([], [['id' => 'w', 'type' => 'gone.widget', 'slots' => [$node]]], false);
    }

    public function test_restore_goes_through_the_same_rights_and_normalizer(): void
    {
        $store = $this->store();
        ['revision' => $rev] = $store->add(self::ANCHOR, 'after', '', '/', TextSection::key(), 0);
        $before = $this->layers->get('inserts')['draft'];
        $rev = $store->toggle($store->draft()[0]['id'], $rev);

        $rev = $store->restore($before, $rev);

        self::assertTrue($store->draft()[0]['enabled']);
        self::assertSame(3, $rev);

        $this->rights = ['sections.edit'];
        $html = [[
            'id' => 'ix',
            'scope' => 'global',
            'anchor' => self::ANCHOR,
            'position' => 'after',
            'enabled' => true,
            'content' => [['id' => 'n1', 'type' => HtmlSection::KEY, 'settings' => ['code' => '<script>x()</script>']]],
        ]];

        try {
            $this->store()->restore($html, $rev);
            self::fail('a non-boss restored HTML code');
        } catch (SectionDocumentException $e) {
            self::assertSame(['html' => 'forbidden'], $e->errors);
        }

        $this->rights = [];
        $this->expectException(SectionDocumentException::class);
        $this->store()->restore([], $rev);
    }

    public function test_applicable_filters_by_scope_and_enabled(): void
    {
        $layer = [
            [
                'id' => 'a',
                'scope' => 'global',
                'enabled' => true,
                'position' => 'after',
                'anchor' => ['tag' => 'p'],
                'content' => [],
            ],
            [
                'id' => 'b',
                'scope' => 'page:/servers',
                'enabled' => true,
                'position' => 'after',
                'anchor' => ['tag' => 'p'],
                'content' => [],
            ],
            [
                'id' => 'c',
                'scope' => 'view:flute::layouts.footer',
                'enabled' => true,
                'position' => 'after',
                'anchor' => ['tag' => 'p'],
                'content' => [],
            ],
            [
                'id' => 'd',
                'scope' => 'global',
                'enabled' => false,
                'position' => 'after',
                'anchor' => ['tag' => 'p'],
                'content' => [],
            ],
            'garbage',
            [
                'id' => 'e',
                'scope' => 'global',
                'enabled' => true,
                'position' => 'after',
                'anchor' => ['tag' => 'script'],
                'content' => [],
            ],
        ];

        self::assertSame(['a'], array_column(InsertStore::applicable($layer, '/', []), 'id'));
        self::assertSame(['a', 'b'], array_column(InsertStore::applicable($layer, '/servers/', []), 'id'));
        self::assertSame(
            ['a', 'c'],
            array_column(InsertStore::applicable($layer, '/', ['flute::layouts.footer']), 'id'),
        );
        self::assertSame([], InsertStore::applicable('', '/', []));
    }

    private function store(): InsertStore
    {
        $registry = new SectionRegistry();
        $registry->register(TextSection::class);
        $registry->register(HtmlSection::class);

        return new InsertStore(
            $this->layers,
            $registry,
            new DocumentNormalizer($registry),
            fn(string $permission): bool => in_array($permission, $this->rights, true),
        );
    }
}
