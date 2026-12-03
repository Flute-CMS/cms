<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\Packages\Stickers\Surfaces\StickerPackSurface;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StickerPacksPageTest extends IntegrationTestCase
{
    private ?StickerPack $pack = null;

    protected static function ownedTables(): array
    {
        return ['sticker_packs', 'stickers'];
    }

    protected function tearDown(): void
    {
        try {
            if ($this->pack !== null && function_exists('db')) {
                app(StickerPacks::class)->delete($this->pack);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_page_its_actions_and_the_pack_surface_need_the_sticker_permission(): void
    {
        $this->bootApp('/');
        $page = new StickerPacksPage();
        $surface = new StickerPackSurface();
        $without = new PageContext(
            [],
            [],
            static fn(array $p): bool => !in_array(StickerCatalog::PERMISSION, $p, true),
        );
        $with = new PageContext([], [], static fn(array $p): bool => $p === [StickerCatalog::PERMISSION]);

        self::assertSame('admin.stickers', $page->permission());
        self::assertFalse($page->authorize($without));
        self::assertTrue($page->authorize($with));
        self::assertFalse($surface->authorize($without));

        $registries = [$page->actions($without), $surface->actions($without)];
        foreach ($registries as $registry) {
            foreach ($registry->all() as $name => $descriptor) {
                self::assertFalse($descriptor->isAuthorized($without), "{$name} runs without the permission");
                self::assertTrue($descriptor->isAuthorized($with), "{$name} refuses a holder of the permission");
            }
        }
        self::assertGreaterThanOrEqual(11, count($page->actions($without)->all()));
    }

    public function test_an_upload_of_a_broken_file_answers_with_an_error_toast(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->pack = app(StickerPacks::class)->create('phpunit broken upload', []);
        $path = (string) tempnam(sys_get_temp_dir(), 'flute-sticker-admin');
        file_put_contents($path, 'not a picture');
        $files = ['files' => [new UploadedFile($path, 'broken.png', 'image/png', null, true)]];
        $ctx = new PageContext(
            ['pack' => $this->pack->id],
            [],
            static fn(array $p): bool => $p === [StickerCatalog::PERMISSION],
            $files,
        );

        $result = AdminUI::executor()->execute(( new StickerPacksPage() )->actions($ctx), 'uploadStickers', $ctx);

        self::assertFalse($result->isOk());
        $toasts = array_values(array_filter(
            $result->operations(),
            static fn(array $op): bool => $op['event'] === 'flute:toast',
        ));
        self::assertCount(1, $toasts);
        self::assertSame('error', $toasts[0]['payload']['type']);
        self::assertStringStartsWith(
            trans_choice('admin-stickers.upload.refused_count', 1) . ': ',
            $toasts[0]['payload']['message'],
        );
        self::assertSame([], app(StickerCatalog::class)->grouped([$this->pack->id])[$this->pack->id] ?? []);

        $this->expectException(ActionUnauthorizedException::class);
        $denied = new PageContext(['pack' => $this->pack->id], [], static fn(array $p): bool => false, $files);
        AdminUI::executor()->execute(( new StickerPacksPage() )->actions($denied), 'uploadStickers', $denied);
    }
}
