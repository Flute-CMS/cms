<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Exception;
use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Server\Controllers\RankUploadController;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Servers\RankPack;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\IconPacks;
use Flute\Core\Support\IconPacks\IconPackException;
use Flute\Core\Support\IconPacks\IconPackKind;
use Flute\Tests\Support\IntegrationTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;
use ZipArchive;

/** Icon packs as a module uses them, plus the rank sets on top. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IconPacksIntegrationTest extends IntegrationTestCase
{
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1" fill="#123456"/></svg>';

    private string $id;

    private string $tmp;

    /** @var list<string> */
    private array $dirs = [];

    /** @var list<Server|Role|User> */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->id = bin2hex(random_bytes(4));
        $this->tmp = sys_get_temp_dir() . '/flute-iconpacks-' . $this->id;
        mkdir($this->tmp);
        $this->dirs = [$this->tmp, self::projectPath('public/assets/img/unit' . $this->id)];
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $row) {
            $row->delete();
        }

        ( new Filesystem() )->remove($this->dirs);

        parent::tearDown();
    }

    public function test_a_module_registers_its_kind_and_reads_what_it_uploaded(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $kind = $this->kind(formats: ['svg', 'png'], maxSvgBytes: 2000);
        $packs->register($kind);

        self::assertSame($kind, $packs->kind($kind->key));
        self::assertSame('ranks', $packs->kind('ranks')?->key, 'the core registers rank sets itself');
        self::assertNull($packs->kind('nobody'));
        self::assertSame([], $packs->all($kind->key));

        $report = $packs->store($kind->key, $this->zip([
            'gold/first.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>x()</script><path d="M0 0h1" fill="#abcdef"/></svg>',
            'gold/big.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><!--' . str_repeat('x', 3000) . '--></svg>',
            'gold/fake.svg' => 'GIF89a not an svg',
            'gold/photo.webp' => 'a format this kind does not take',
            'gold/pack.json' => (string) json_encode([
                'name' => ['ru' => 'Золото', 'en' => 'Gold'],
                'format' => 'svg',
                'icons' => [['key' => 'first', 'title' => 'First blood']],
            ]),
        ]));

        self::assertSame(['pack' => 'gold', 'done' => 1, 'skipped' => 2, 'manifest' => 'ok'], $report->toArray());
        self::assertSame(
            ['first.svg', 'pack.json'],
            array_values(array_diff(scandir($kind->path('gold')), ['.', '..'])),
        );

        $stored = (string) file_get_contents($kind->path('gold') . '/first.svg');
        self::assertStringNotContainsStringIgnoringCase('script', $stored);
        self::assertStringNotContainsStringIgnoringCase('onload', $stored);
        self::assertStringContainsString('#abcdef', $stored);

        $pack = $packs->find($kind->key, 'gold');
        self::assertNotNull($pack);
        self::assertSame(['first'], $pack->keys());
        self::assertSame('First blood', $pack->title('first'));
        self::assertStringEndsWith('/' . $kind->dir . '/gold/first.svg', (string) strtok($pack->url('first'), '?'));
        self::assertSame($pack->url('first'), $packs->url($kind->key, 'gold', 'first'));
        self::assertSame('', $packs->url($kind->key, 'gold', 'missing'));
        self::assertSame('', $packs->url($kind->key, 'no-such-pack', 'first'));
        self::assertSame(['gold'], array_column($packs->all($kind->key), 'pack'));

        // A pack named by the caller, without a manifest: its files are its icons.
        $report = $packs->store(
            $kind,
            $this->zip(['2.svg' => self::SVG, '10.svg' => self::SVG, '1.png' => 'png']),
            'Silver Set',
        );

        self::assertSame(
            ['pack' => 'Silver_Set', 'done' => 2, 'skipped' => 1, 'manifest' => 'none'],
            $report->toArray(),
        );
        self::assertSame(['2', '10'], $packs->find($kind, 'Silver_Set')?->keys());
        self::assertNull($packs->find($kind, 'Silver_Set')?->title('2'));
    }

    public function test_a_raster_icon_is_stored_only_as_a_re_encoded_picture_of_its_own_type(): void
    {
        if (!function_exists('imagecreatefromstring')) {
            self::markTestSkipped('GD is not available');
        }
        $this->bootApp();
        $packs = app(IconPacks::class);
        $kind = $this->kind(formats: ['png', 'jpg']);
        $packs->register($kind);
        $picture = static function (callable $encode): string {
            ob_start();
            $encode(imagecreatetruecolor(16, 16));

            return (string) ob_get_clean();
        };

        $report = $packs->store($kind, $this->zip([
            'gold/1.png' => $picture(static fn($i) => imagepng($i)) . '<?php system($_GET[0]);',
            'gold/2.png' => $picture(static fn($i) => imagejpeg($i)),
            'gold/3.png' => "\x89PNG\r\n\x1a\n<script>alert(1)</script>",
        ]));

        self::assertSame(['pack' => 'gold', 'done' => 1, 'skipped' => 2, 'manifest' => 'none'], $report->toArray());
        $stored = (string) file_get_contents($kind->path('gold') . '/1.png');
        self::assertStringNotContainsString('<?php', $stored);
        self::assertSame([16, 16, IMAGETYPE_PNG], array_slice((array) getimagesizefromstring($stored), 0, 3));
        self::assertFileDoesNotExist($kind->path('gold') . '/2.png');
    }

    public function test_a_stored_manifest_always_reads_back(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $kind = $this->kind();
        $packs->register($kind);
        $manifest = static fn(int $titleLength): string => (string) json_encode([
            'name' => 'Big',
            'format' => 'svg',
            'icons' => array_map(
                static fn(int $i): array => ['key' => 'k' . $i, 'title' => str_pad('t' . $i, $titleLength, 'x')],
                range(1, 500),
            ),
        ]);

        $report = $packs->store($kind, $this->zip(['k1.svg' => self::SVG, 'pack.json' => $manifest(60)]), 'big');

        self::assertSame('ok', $report->manifest);
        self::assertCount(500, (array) $packs->find($kind, 'big')?->keys());
        self::assertSame(str_pad('t500', 60, 'x'), $packs->find($kind, 'big')?->title('k500'));

        // Within the upload limit, but not once every icon carries its file name: refused, not half-stored.
        $report = $packs->store($kind, $this->zip(['k1.svg' => self::SVG, 'pack.json' => $manifest(98)]), 'big');

        self::assertSame('invalid', $report->manifest);
        self::assertFileDoesNotExist($kind->path('big') . '/pack.json');
        self::assertSame(['k1'], $packs->find($kind, 'big')?->keys());
    }

    public function test_a_shown_pack_is_read_from_the_cache_not_from_the_disk(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $kind = $this->kind();
        $packs->register($kind);
        $packs->store($kind, $this->zip(['1.svg' => self::SVG, '2.svg' => self::SVG]), 'cached');

        $first = $packs->find($kind, 'cached')?->all();
        self::assertCount(2, (array) $first);

        // Nothing on the disk any more: a second look that still answers did not go there.
        ( new Filesystem() )->remove(glob($kind->path('cached') . '/*') ?: []);

        self::assertSame($first, $packs->find($kind, 'cached')?->all());

        $packs->forget($kind, 'cached');

        self::assertSame([], $packs->find($kind, 'cached')?->all());
    }

    public function test_an_archive_that_climbs_out_or_carries_nothing_stores_nothing(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $kind = $this->kind();
        $packs->register($kind);

        $refused = [];

        foreach ([
            ['../x.svg' => self::SVG, 'p/1.svg' => self::SVG],
            ['p/shell.php' => '<?php echo 1;', 'p/1.svg' => self::SVG],
            ['p/readme.txt' => 'nothing to show'],
            ['p/1.svg' => '<html><script>alert(1)</script></html>'],
        ] as $files) {
            $caught = null;
            try {
                $packs->store($kind, $this->zip($files));
            } catch (Throwable $e) {
                $caught = $e;
            }
            $refused[] = $caught === null
                ? null
                : [$caught::class, $caught instanceof IconPackException ? $caught->reason : $caught->getMessage()];

            self::assertDirectoryDoesNotExist($kind->path('p'));
            self::assertFileDoesNotExist(dirname($kind->path()) . '/x.svg');
        }

        self::assertSame(
            [
                [Exception::class,         'ZIP Slip detected.'],
                [Exception::class,         'ZIP contains dangerous file type.'],
                [IconPackException::class, IconPackException::NO_FILES],
                [IconPackException::class, IconPackException::NO_FILES],
            ],
            $refused,
        );
        self::assertSame([], glob(BASE_PATH . 'storage/app/temp_iconpack_*') ?: [], 'no unpacked leftovers');

        $caught = null;
        try {
            $packs->store('nobody', $this->zip(['1.svg' => self::SVG]));
        } catch (IconPackException $e) {
            $caught = $e;
        }
        self::assertSame(IconPackException::NOT_FOUND, $caught?->reason, 'An unregistered kind stores nothing.');
    }

    public function test_only_an_uploaded_pack_nobody_uses_is_deleted(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $used = ['taken' => 3];
        $kind = $this->kind(builtin: ['stock'], usage: static function (string $pack) use (&$used): int {
            return $used[$pack] ?? 0;
        });
        $packs->register($kind);

        foreach (['stock', 'taken', 'free'] as $pack) {
            $packs->store($kind, $this->zip(['1.svg' => self::SVG]), $pack);
        }

        $outside = $this->tmp . '/outside';
        mkdir($outside);
        file_put_contents($outside . '/keep.txt', 'not a pack');
        symlink($outside, $kind->path('linked'));

        foreach ([
            '' => IconPackException::BAD_NAME,
            '..' => IconPackException::BAD_NAME,
            '../unit' . $this->id => IconPackException::BAD_NAME,
            'free/../taken' => IconPackException::BAD_NAME,
            'no-such-pack' => IconPackException::NOT_FOUND,
            'linked' => IconPackException::NOT_FOUND,
            'stock' => IconPackException::BUILTIN,
            'STOCK' => IconPackException::BUILTIN,
            'taken' => IconPackException::IN_USE,
        ] as $pack => $reason) {
            try {
                $packs->delete($kind, (string) $pack);
                self::fail('The pack must stay: ' . $pack);
            } catch (IconPackException $e) {
                self::assertSame($reason, $e->reason, (string) $pack);
                self::assertSame($reason === IconPackException::IN_USE ? 3 : 0, $e->count);
            }
        }

        self::assertFileExists($outside . '/keep.txt');
        self::assertSame(['free', 'linked', 'stock', 'taken'], array_column($packs->all($kind), 'pack'));

        self::assertSame(1, $packs->delete($kind, 'free'));
        self::assertDirectoryDoesNotExist($kind->path('free'));
        self::assertNull($packs->find($kind, 'free'), 'the cached description went with the files');

        $used = [];
        self::assertSame(1, $packs->delete($kind->key, 'taken'));
        self::assertSame(['linked', 'stock'], array_column($packs->all($kind), 'pack'));
    }

    public function test_a_second_module_cannot_take_over_a_registered_kind(): void
    {
        $this->bootApp();
        $packs = app(IconPacks::class);
        $packs->register($this->kind());
        $packs->register($this->kind());

        $this->expectException(LogicException::class);
        $packs->register(new IconPackKind('ranks', 'admin.boss', 'assets/img/elsewhere'));
    }

    public function test_a_rank_set_chosen_on_a_server_cannot_be_deleted(): void
    {
        $app = $this->bootApp('/admin/servers/delete-ranks', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->signIn('admin', 'admin.servers');
        $app->get(AdminPanel::class)->initialize();

        $pack = 'unitranks' . $this->id;
        $dir = BASE_PATH . 'public/assets/img/ranks/' . $pack;
        $this->dirs[] = $dir;
        app(IconPacks::class)->store(
            'ranks',
            $this->zip([
                '1.svg' => self::SVG,
                '2.svg' => self::SVG,
                'pack.json' => (string) json_encode([
                    'name' => 'Chevrons',
                    'format' => 'svg',
                    'ranks' => [
                        ['key' => '1', 'title' => 'Recruit', 'min_points' => 0],
                        ['key' => '2', 'min_points' => 150],
                    ],
                ]),
            ]),
            $pack,
        );

        $server = new Server();
        $server->name = 'PHPUnit ranks ' . $this->id;
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = '730';
        $server->ranks = $pack;
        $server->saveOrFail();
        $this->created[] = $server;

        self::assertSame(1, app(IconPacks::class)->usage('ranks', $pack));

        $route = null;
        foreach (app(RouterInterface::class)->getRoutes() as $candidate) {
            if ($candidate->getPath() === '/admin/servers/delete-ranks') {
                $route = $candidate;
            }
        }
        self::assertNotNull($route, 'the delete route is registered');
        self::assertSame(['POST'], $route->getMethods());
        self::assertContains('csrf', (array) $route->getDefault('_middleware'));
        self::assertContains(
            'can:admin.servers',
            (array) $route->getDefault('_middleware'),
            'same right as the upload',
        );

        $controller = app(RankUploadController::class);
        $delete = static function (string $name) use ($controller): array {
            $response = $controller->delete(FluteRequest::create('/admin/servers/delete-ranks', 'POST', [
                'pack' => $name,
            ]));

            return [
                $response->getStatusCode(),
                json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR),
            ];
        };

        [$status, $body] = $delete($pack);
        self::assertSame(422, $status);
        self::assertFalse($body['success']);
        self::assertSame(trans_choice('admin-server.ranks_upload.in_use', 1), $body['message']);
        self::assertStringContainsString('1', $body['message'], 'the refusal says how many servers use the set');
        self::assertFileExists($dir . '/1.svg');

        foreach (['default', '../' . $pack, ''] as $name) {
            self::assertSame(422, $delete($name)[0], $name);
        }
        self::assertDirectoryExists(BASE_PATH . 'public/assets/img/ranks/default');

        $html = $this->html(ServerFormBuilder::form($server, '/x'));
        self::assertStringContainsString($pack . '/1.svg', $html);
        self::assertStringContainsString($pack . '/2.svg', $html);
        self::assertStringContainsString('Recruit', $html);
        self::assertStringContainsString('loading="lazy"', $html);
        self::assertStringNotContainsString('#123456', $html, 'an SVG rank is an <img>, never inline markup');
        self::assertStringContainsString('data-iconpack-zone', $html);
        self::assertStringNotContainsString('data-iconpack-delete="' . $pack . '"', $html);

        // Showing it again reads no rank from the disk: the directory is there, its files are not.
        // Moved within the tree: a rename to the system temp dir fails across filesystems.
        $moved = BASE_PATH . 'storage/app/iconpack-moved-' . $pack;
        rename($dir, $moved);
        mkdir($dir);
        self::assertSame($html, $this->html(ServerFormBuilder::form($server, '/x')));
        rmdir($dir);
        rename($moved, $dir);

        $server->ranks = 'default';
        $server->saveOrFail();

        self::assertStringContainsString(
            'data-iconpack-delete="' . $pack . '"',
            $this->html(ServerFormBuilder::form($server, '/x')),
        );

        user()->clearCurrentUser();
        $guest = $this->html(ServerFormBuilder::form($server, '/x'));
        self::assertStringNotContainsString(
            'data-iconpack-delete',
            $guest,
            'without the right there is nothing to manage',
        );
        self::assertStringNotContainsString('data-iconpack-zone', $guest);

        [$status, $body] = $delete($pack);
        self::assertSame(200, $status, (string) json_encode($body));
        self::assertDirectoryDoesNotExist($dir);
        self::assertNull(RankPack::find($pack));

        $audit = AuditLog::query()->where('entity', 'rank_pack')->where('entityId', $pack)->fetchAll();
        self::assertSame(['server.rank_pack.deleted'], array_column($audit, 'action'));
        self::assertSame(['files' => 3], $audit[0]->getPayload());
        $audit[0]->delete();
    }

    private function signIn(string ...$permissions): void
    {
        $role = new Role();
        $role->name = 'phpunit_iconpacks_' . $this->id;
        $role->priority = 5;
        $role->save();

        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            self::assertInstanceOf(Permission::class, $permission);
            $role->addPermission($permission);
        }

        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Icon Packs Admin';
        $user->email = 'phpunit_iconpacks_' . $this->id . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();
        array_push($this->created, $role, $user);

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }

    private function html(Component $component): string
    {
        $html = (string) $component->getProp('html', '');

        foreach ($component->getChildren() as $child) {
            $html .= $this->html($child);
        }

        return $html;
    }

    /**
     * @param list<string> $formats
     * @param list<string> $builtin
     */
    private function kind(
        array $formats = ['svg', 'png'],
        int $maxSvgBytes = 1024 * 1024,
        array $builtin = [],
        ?\Closure $usage = null,
    ): IconPackKind {
        return new IconPackKind(
            key: 'unit' . $this->id,
            permission: 'admin.unit',
            formats: $formats,
            builtin: $builtin,
            maxSvgBytes: $maxSvgBytes,
            usage: $usage,
        );
    }

    /** @param array<string, string> $files */
    private function zip(array $files): UploadedFile
    {
        $path = $this->tmp . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);

        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }

        $zip->close();

        return new UploadedFile($path, 'archive.zip', 'application/zip', null, true);
    }
}
