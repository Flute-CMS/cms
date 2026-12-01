<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\Theme;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameLayer;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Revisions\VersionStore;
use Flute\Core\Modules\Studio\Site\PendingChanges;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;

final class FramePerThemeTest extends FluteTestCase
{
    private const MANIFESTS = [
        'base' => [
            'name' => 'Base',
            'frame' => [
                'header.layout' => ['type' => 'choice', 'options' => ['top', 'side'], 'default' => 'top'],
                'footer.columns' => ['type' => 'choice', 'options' => [1, 2, 3], 'default' => 2],
                'header.sticky' => ['type' => 'toggle'],
            ],
        ],
        'kit' => [
            'name' => 'Kit',
            'extends' => 'base',
            'frame' => [
                'footer.columns' => ['type' => 'choice', 'options' => [1, 2, 3], 'default' => 3],
            ],
        ],
        'child' => [
            'name' => 'Child',
            'extends' => 'kit',
            'frame' => [
                'header.layout' => ['type' => 'choice', 'options' => ['top', 'side'], 'default' => 'side'],
            ],
        ],
    ];

    private DatabaseInterface $db;

    private SiteLayers $layers;

    private string $current = 'base';

    private string $active = 'base';

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = SiteDatabase::make();
        $this->layers = new SiteLayers($this->db);
    }

    public function test_a_theme_resolves_its_own_values_then_its_manifest_chain_then_core_defaults(): void
    {
        $editor = $this->editor();
        $revision = $editor->set('footer.columns', '1', 0, 'base');

        $child = $editor->state('child')['values'];
        self::assertSame('side', $child['header.layout'], 'the theme\'s own default');
        self::assertSame(3, $child['footer.columns'], 'the parent\'s default, not another theme\'s saved value');
        self::assertFalse($child['header.sticky'], 'core default of a toggle');

        $editor->set('header.layout', 'top', $revision, 'child');
        self::assertSame('top', $editor->state('child')['values']['header.layout']);
        self::assertSame(1, $editor->state('base')['values']['footer.columns']);
    }

    public function test_a_write_and_a_reset_touch_one_theme_only(): void
    {
        $editor = $this->editor();
        $revision = $editor->setBrand('name', 'Site', 0);
        $revision = $editor->set('header.layout', 'side', $revision, 'base');
        $revision = $editor->set('header.layout', 'top', $revision, 'child');
        $editor->reset(null, $revision, 'child');

        self::assertSame(
            ['brand' => ['name' => 'Site'], FrameLayer::THEMES => ['base' => ['header.layout' => 'side']]],
            $this->layers->get('frame')['draft'],
        );
        self::assertFalse($editor->state('child')['own']);
        self::assertTrue($editor->state('base')['own']);
    }

    public function test_a_legacy_flat_layer_belongs_to_the_active_theme(): void
    {
        $legacy = ['brand' => ['name' => 'Site'], 'header.layout' => 'top'];

        self::assertTrue(FrameLayer::legacy($legacy));
        self::assertSame(['header.layout' => 'top'], FrameLayer::slice($legacy, 'base', 'base'));
        self::assertSame([], FrameLayer::slice($legacy, 'child', 'base'));
        self::assertSame(
            ['brand' => ['name' => 'Site'], FrameLayer::THEMES => ['base' => ['header.layout' => 'top']]],
            FrameLayer::upgrade($legacy, 'base'),
        );
        self::assertFalse(FrameLayer::legacy(['brand' => ['name' => 'Site']]));

        $this->layers->write('frame', $legacy, 0);
        $this->editor()->set('footer.columns', 1, 1, 'child');

        self::assertSame(
            [
                'brand' => ['name' => 'Site'],
                FrameLayer::THEMES => [
                    'base' => ['header.layout' => 'top'],
                    'child' => ['footer.columns' => 1],
                ],
            ],
            $this->layers->get('frame')['draft'],
        );
    }

    public function test_the_migration_gives_the_shared_frame_to_the_active_theme_once(): void
    {
        self::assertFalse(FrameLayer::migrate($this->db, 'base'), 'no row');

        $this->layers->write('frame', ['header.layout' => 'side', 'brand' => ['name' => 'Site']], 0);
        $this->layers->publish('frame', ['header.layout' => 'side'], 1);

        self::assertTrue(FrameLayer::migrate($this->db, 'base'));
        self::assertFalse(FrameLayer::migrate($this->db, 'base'), 'idempotent');

        $row = ( new SiteLayers($this->db) )->get('frame');
        self::assertSame(
            ['brand' => ['name' => 'Site'], FrameLayer::THEMES => ['base' => ['header.layout' => 'side']]],
            $row['draft'],
        );
        self::assertSame([FrameLayer::THEMES => ['base' => ['header.layout' => 'side']]], $row['published']);
        self::assertSame($row['revision'], $row['publishedRevision'], 'still clean');

        $this->current = 'child';
        $this->active = 'base';
        self::assertSame('side', $this->editor()->state('child')['values']['header.layout'], 'child keeps its default');
    }

    public function test_pending_changes_count_each_theme_and_name_them(): void
    {
        $published = [FrameLayer::THEMES => ['base' => ['header.layout' => 'side']]];
        $draft = [
            FrameLayer::THEMES => [
                'base' => ['header.layout' => 'side'],
                'child' => ['header.layout' => 'top', 'footer.columns' => 1],
            ],
        ];

        self::assertSame(2, PendingChanges::count('frame', $draft, $published));
        self::assertSame(['child'], FrameLayer::changed($draft, $published, 'base'));
        self::assertSame([], FrameLayer::changed(['header.layout' => 'side'], $published, 'base'));
    }

    public function test_a_version_restores_every_theme_frame(): void
    {
        $editor = $this->editor();
        $revision = $editor->set('header.layout', 'side', 0, 'base');
        $revision = $editor->set('header.layout', 'top', $revision, 'child');
        $publisher = new SitePublisher($this->db, $this->layers, null, null);
        $publisher->publish();
        $published = $publisher->history()[0]['id'];

        $revision = $editor->set('header.layout', 'top', $revision, 'base');
        $editor->reset(null, $revision, 'child');

        $registry = new SectionRegistry();
        $versions = new SiteVersions(
            $this->db,
            $this->layers,
            new VersionStore($this->db),
            new TextOverrides($this->layers, new SiteView($this->layers), $this->createMock(TranslationService::class)),
            new InsertStore($this->layers, $registry, new DocumentNormalizer($registry), static fn(): bool => true),
        );
        $versions->restore($published, static fn(): bool => true, false);

        self::assertSame('side', $editor->state('base')['values']['header.layout']);
        self::assertSame('top', $editor->state('child')['values']['header.layout']);
    }

    private function editor(): FrameEditor
    {
        $themes = self::createStub(ThemeManager::class);
        $themes
            ->method('getThemeData')
            ->willReturnCallback(static fn(string $key): ?array => self::MANIFESTS[$key] ?? null);
        $themes->method('getCurrentTheme')->willReturnCallback(fn(): string => $this->current);
        $themes->method('getAllThemes')->willReturnCallback(fn(): array => [self::theme($this->active)]);

        return new FrameEditor($this->layers, new SiteView($this->layers), new FrameSchema($themes));
    }

    private static function theme(string $key): Theme
    {
        $theme = ( new \ReflectionClass(Theme::class) )->newInstanceWithoutConstructor();
        $theme->key = $key;
        $theme->status = ThemeManager::ACTIVE;

        return $theme;
    }
}
