<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Skeleton;

use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRefused;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class SkeletonStoreTest extends FluteTestCase
{
    private const OWN = '<div class="ly">{{&header}}<div class="body">{{&main}}</div>{{&footer}}</div>';

    private SkeletonThemes $themes;
    private SiteLayers $layers;
    private SkeletonStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->themes = new SkeletonThemes(self::createStub(ThemeManager::class));
        $this->layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
        $this->store = new SkeletonStore($this->layers, $this->themes->frame);
    }

    protected function tearDown(): void
    {
        $this->themes->cleanup();
        parent::tearDown();
    }

    public function test_save_is_theme_keyed(): void
    {
        $saved = $this->store->save(self::OWN, '& { gap: 1rem; }', ' Boxed ');

        self::assertSame(['theme' => $this->themes->base, 'before' => 0, 'after' => 1], $saved);
        $draft = $this->layers->get(SkeletonStore::LAYER)['draft'];
        self::assertSame([$this->themes->base], array_keys($draft));
        self::assertSame(
            ['template' => self::OWN, 'css' => '& { gap: 1rem; }', 'label' => 'Boxed'],
            $this->store->draft(),
        );

        $this->themes->current = $this->themes->child;
        self::assertSame(self::OWN, $this->store->draft()['template'] ?? null, 'a child reads its parent\'s entry');
        $this->store->save('{{&main}}', null);
        $draft = $this->layers->get(SkeletonStore::LAYER)['draft'];
        self::assertSame([$this->themes->base, $this->themes->child], array_keys($draft));
        self::assertSame('& { gap: 1rem; }', $draft[$this->themes->child]['css'], 'the half not sent comes with it');
        self::assertSame('{{&main}}', $this->store->draft()['template'] ?? null, 'its own entry wins once written');
        self::assertSame(self::OWN, $draft[$this->themes->base]['template']);
    }

    public function test_half_write_keeps_other_half(): void
    {
        $this->store->save(null, '& { gap: 2rem; }');
        self::assertSame(SkeletonThemes::TEMPLATE, $this->store->draft()['template'] ?? null);

        $this->store->save(self::OWN, null);
        self::assertSame(['template' => self::OWN, 'css' => '& { gap: 2rem; }', 'label' => ''], $this->store->draft());

        $this->store->save(null, '');
        self::assertSame(self::OWN, $this->store->draft()['template'] ?? null);
        self::assertSame('', $this->store->draft()['css'] ?? null);
    }

    public function test_refusal_never_writes(): void
    {
        $this->store->save(self::OWN, '');
        $revision = $this->layers->get(SkeletonStore::LAYER)['revision'];

        foreach ([
            ['{{&header}}',                '',                    'requires'],
            [str_repeat('<p>x</p>', 2000), '',                    'too_large'],
            ['{{&main}}',                  '@import url(x.css);', 'css'],
            ['{{&main}}{{&main}}',         '',                    'twice'],
        ] as [$template, $css, $reason]) {
            try {
                $this->store->save($template, $css);
                self::fail('accepted: ' . $reason);
            } catch (SkeletonRefused $e) {
                self::assertSame($reason, $e->reason);
            }
        }

        self::assertSame($revision, $this->layers->get(SkeletonStore::LAYER)['revision']);
        self::assertSame(self::OWN, $this->store->draft()['template'] ?? null);
    }

    public function test_no_contract_is_refused(): void
    {
        $this->themes->current = $this->themes->plain;

        try {
            $this->store->save('{{&main}}', '');
            self::fail('a theme without a contract was written');
        } catch (SkeletonRefused $e) {
            self::assertSame('no_contract', $e->reason);
        }

        self::assertSame(0, $this->layers->get(SkeletonStore::LAYER)['revision']);
    }

    public function test_css_hiding_main_is_refused(): void
    {
        foreach ([
            '#main{display:none}',
            '@media(max-width:600px){#main{opacity:0}}',
            '.ly [data-fs-slot="main"] { visibility: hidden !important }',
            '#main { & { content-visibility: hidden } }',
            '.ly > main { display: none }',
        ] as $css) {
            try {
                $this->store->save(self::OWN, $css);
                self::fail('accepted: ' . $css);
            } catch (SkeletonRefused $e) {
                self::assertSame('hides_main', $e->reason, $css);
            }
        }

        $this->store->save(
            self::OWN,
            '#main{opacity:0.5} #main-nav{display:none} .x{display:none} .ly-main{display:none}',
        );
        self::assertNotNull($this->store->draft());
    }

    public function test_restore_drops_invalid_entries(): void
    {
        $valid = ['template' => self::OWN, 'css' => '', 'label' => 'ok'];
        $revision = $this->store->restore([
            $this->themes->base => $valid,
            $this->themes->child => ['template' => '{{&header}}', 'css' => '', 'label' => ''],
            '../x' => $valid,
            $this->themes->plain => $valid,
        ], 0);

        self::assertSame(1, $revision);
        self::assertSame([$this->themes->base => $valid], $this->layers->get(SkeletonStore::LAYER)['draft']);
        self::assertSame(2, $this->store->restore('garbage', 1));
        self::assertSame([], $this->layers->get(SkeletonStore::LAYER)['draft']);
    }

    public function test_too_many_themes(): void
    {
        $entry = ['template' => self::OWN, 'css' => '', 'label' => ''];
        $draft = [];

        for ($i = 0; $i < SkeletonStore::MAX_THEMES; $i++) {
            $draft['other-' . $i] = $entry;
        }

        $this->layers->write(SkeletonStore::LAYER, $draft, 0);

        try {
            $this->store->save(self::OWN, '');
            self::fail('a ninth theme was accepted');
        } catch (SkeletonRefused $e) {
            self::assertSame('too_many', $e->reason);
        }

        self::assertSame(1, $this->layers->get(SkeletonStore::LAYER)['revision']);
    }

    public function test_reset_removes_only_active_theme(): void
    {
        $this->store->save(self::OWN, '');
        $this->themes->current = $this->themes->child;
        $this->store->save('{{&main}}', '');

        $reset = $this->store->reset();

        self::assertSame($this->themes->child, $reset['theme']);
        self::assertSame([$this->themes->base], array_keys($this->layers->get(SkeletonStore::LAYER)['draft']));
    }
}
