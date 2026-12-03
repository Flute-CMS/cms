<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Support\VisibilityActor;
use Flute\Core\Modules\Studio\Content\ZoneTarget;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

final class ZoneTargetTest extends FluteTestCase
{
    private const SCANNED = ['app/Modules', 'app/Core/Modules', 'app/Themes'];

    /** An owner no module has: the contract is checked even on a site without modules. */
    private const PROBE = 'zoneprobe';

    /**
     * Owners as the code declares them: every `ModuleZones::register('owner', …)` call under the scanned roots.
     *
     * @return list<string>
     */
    private static function owners(): array
    {
        $owners = [self::PROBE];

        foreach (self::files('.php') as $file) {
            if (str_contains($file, '/Tests/')) {
                continue;
            }

            preg_match_all(
                "/ModuleZones::register\\(\\s*'([a-z0-9_-]+)'/",
                (string) file_get_contents($file),
                $matches,
            );
            $owners = array_merge($owners, $matches[1]);
        }

        return array_values(array_unique($owners));
    }

    /** @return list<string> */
    private static function files(string $suffix): array
    {
        $found = [];

        foreach (self::SCANNED as $root) {
            $found = [...$found, ...ProjectFiles::under(self::projectPath($root), $suffix)];
        }

        return $found;
    }

    private static function registry(): ZoneRegistry
    {
        $zones = new ZoneRegistry();

        foreach (self::owners() as $owner) {
            ModuleZones::register($owner, 'sections.zones.owners.' . $owner, $zones);
        }

        return $zones;
    }

    /** Module zones plus whatever every installed theme declares in its theme.json. */
    private static function declared(): ZoneRegistry
    {
        $zones = self::registry();

        foreach (glob(self::projectPath('app/Themes') . '/*/theme.json') ?: [] as $manifest) {
            $data = json_decode((string) file_get_contents($manifest), true);

            foreach (FrameSchema::zones(is_array($data) ? $data : []) as $key => $label) {
                $zones->register($key, FrameSchema::text($label, $key, 'en'), 'theme');
            }
        }

        return $zones;
    }

    private static function actor(bool $loggedIn, array $roles = []): VisibilityActor
    {
        return new VisibilityActor($loggedIn, $roles);
    }

    private static function zoneDocument(array $sections): array
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);

        return ( new DocumentNormalizer($registry) )->normalizeZone(['version' => 2, 'sections' => $sections]);
    }

    private static function rendered(): array
    {
        $found = [];

        foreach (self::files('.blade.php') as $file) {
            preg_match_all("/section_zone\\(\\s*'([^']+)'/", (string) file_get_contents($file), $matches);

            foreach ($matches[1] as $key) {
                $owner = (string) strstr($key, '.', true);
                $found[$owner][] = $key;
            }
        }

        foreach ($found as $owner => $keys) {
            $found[$owner] = array_values(array_unique($keys));
            sort($found[$owner]);
        }

        return $found;
    }

    public function test_every_module_surface_declares_a_zone_above_and_below(): void
    {
        $zones = self::registry();

        $owners = self::owners();

        foreach ($owners as $owner) {
            self::assertTrue(ModuleZones::has($owner), "поверхность {$owner} не объявлена");
            self::assertTrue($zones->has($owner . '.above'), "нет зоны {$owner}.above");
            self::assertTrue($zones->has($owner . '.below'), "нет зоны {$owner}.below");
        }

        self::assertContains('profile', $owners, 'поверхности ядра находятся по их объявлению');
        self::assertCount(count($owners) * 2, $zones->all(), 'у поверхности ровно две зоны');
        self::assertFalse($zones->has(self::PROBE . '.middle'), 'придуманный слот не объявляется');
    }

    public function test_templates_render_only_declared_zones_in_pairs(): void
    {
        $zones = self::declared();
        $rendered = self::rendered();

        self::assertNotSame([], $rendered, 'ни один шаблон не вызывает section_zone()');

        foreach ($rendered as $owner => $keys) {
            foreach ($keys as $key) {
                self::assertTrue(
                    $zones->has($key),
                    "шаблон рендерит необъявленную зону {$key}: владелец объявляется литералом в ModuleZones::register('…')",
                );
            }

            if (!ModuleZones::has($owner)) {
                continue;
            }

            self::assertSame(
                [$owner . '.above', $owner . '.below'],
                $keys,
                "поверхность {$owner} рендерит зоны не парой",
            );
        }
    }

    public function test_block_in_a_zone_respects_visibility(): void
    {
        $document = self::zoneDocument([
            ['id' => 'z_all', 'type' => 'hero'],
            ['id' => 'z_guest', 'type' => 'hero', 'visibility' => ['auth' => 'guest']],
            ['id' => 'z_role', 'type' => 'hero', 'visibility' => ['roles' => ['4']]],
        ]);

        [$always, $guestOnly, $roleOnly] = $document['sections'];
        $public = new SectionContext(SectionContext::MODE_PUBLIC);

        self::assertTrue(SectionRenderer::visible($always, $public, self::actor(true, [4])));
        self::assertTrue(SectionRenderer::visible($always, $public, self::actor(false)));

        self::assertTrue(SectionRenderer::visible($guestOnly, $public, self::actor(false)));
        self::assertFalse(
            SectionRenderer::visible($guestOnly, $public, self::actor(true, [4])),
            'авторизованный не видит блок «только гостям»',
        );

        self::assertTrue(SectionRenderer::visible($roleOnly, $public, self::actor(true, [4])));
        self::assertFalse(
            SectionRenderer::visible($roleOnly, $public, self::actor(true, [7])),
            'чужая роль не видит блок зоны',
        );

        self::assertTrue(
            SectionRenderer::visible($guestOnly, new SectionContext(SectionContext::MODE_PREVIEW), self::actor(true)),
            'в режиме правки редактор видит скрытый блок',
        );
    }

    public function test_zone_holds_twenty_five_blocks_and_refuses_the_twenty_sixth(): void
    {
        self::assertSame(25, DocumentNormalizer::MAX_ZONE_SECTIONS);

        $doc = ['version' => 2, 'sections' => []];

        for ($i = 0; $i < DocumentNormalizer::MAX_ZONE_SECTIONS; $i++) {
            $doc = DraftOps::addSection($doc, 'hero', [], 1);
        }

        self::assertSame(25, DraftOps::roomOf($doc), 'у зоны свой потолок');
        self::assertCount(25, self::zoneDocument($doc['sections'])['sections']);

        try {
            DraftOps::addSection($doc, 'hero', [], 1);
            self::fail('26-й блок в зоне должен быть отклонён');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['sections' => 'too_many'], $exception->errors);
        }

        try {
            self::zoneDocument(array_merge($doc['sections'], [['id' => 'z_over', 'type' => 'hero']]));
            self::fail('запись 26 блоков в зону должна быть отклонена');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['sections' => 'too_many'], $exception->errors);
        }
    }

    public function test_module_content_stays_a_locked_system_block(): void
    {
        $system = ZoneTarget::system('unclaimed.above');

        self::assertSame(ZoneTarget::SYSTEM_ID, $system['id']);
        self::assertTrue($system['system']);
        self::assertFalse($system['known'], 'системный блок не редактируется как секция');
        self::assertSame('', $system['title'], 'необъявленная поверхность не даёт подписи');

        $document = self::zoneDocument([['id' => 'z_one', 'type' => 'hero']]);

        try {
            DraftOps::removeSection($document, ZoneTarget::SYSTEM_ID);
            self::fail('системный блок нельзя удалить операцией документа');
        } catch (SectionDocumentException $exception) {
            self::assertSame(['section' => 'not_found'], $exception->errors);
        }
    }
}
