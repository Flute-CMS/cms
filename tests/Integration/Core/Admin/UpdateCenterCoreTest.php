<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\AdminPackageFactory;
use Flute\Admin\Packages\Update\AdminUpdatePackage;
use Flute\Admin\Packages\Update\Handlers\StartCoreUpdateAction;
use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateOverview;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Services\UpdateService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ZipArchive;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UpdateCenterCoreTest extends IntegrationTestCase
{
    private string $feed = '';

    private bool $ownsUpdateDir = false;

    public function test_a_blocking_issue_disables_the_button_and_says_why(): void
    {
        $this->boot();
        $this->release(['flute_missing_extension']);

        $html = $this->hero();

        self::assertStringContainsString('data-state="engine"', $html);
        self::assertStringContainsString(
            __('admin-update.preflight.extension_missing', [
                'extension' => 'flute_missing_extension',
            ]),
            $html,
        );
        self::assertMatchesRegularExpression('/data-flute-action="startCoreUpdate"[^>]*disabled/s', $html);
    }

    public function test_start_keeps_the_token_in_the_session_and_the_hero_follows_the_runner(): void
    {
        $this->boot();
        $this->release();

        $result = ( new StartCoreUpdateAction() )(new PageContext([], [], static fn(): bool => true));

        self::assertTrue($result->isOk(), json_encode($result->operations(), JSON_UNESCAPED_UNICODE) ?: '');
        $journal = ( new CoreUpdate() )->journal();
        $token = ( new CoreUpdate() )->token();
        self::assertSame(['prepare', 'check'], [$journal['phase'] ?? null, $journal['step'] ?? null]);
        self::assertSame($journal['token_sha256'], hash('sha256', $token));

        $html = $this->hero();

        self::assertStringContainsString('data-update-runner', $html);
        self::assertStringContainsString('data-token="' . $token . '"', $html);
        self::assertMatchesRegularExpression('#data-endpoint="[^"]*/update\.php"#', $html);
    }

    public function test_the_engine_badge_follows_the_update_feed(): void
    {
        $this->boot();
        $this->release();

        $updates = app(UpdateService::class)->getAvailableUpdates();

        self::assertSame('99.0.0', $updates['cms']['version'] ?? null);
        self::assertGreaterThanOrEqual(1, AdminUpdatePackage::availableUpdatesCount());

        config()->set('app.update_feed_file', $this->feed . '/missing.json');

        self::assertArrayNotHasKey('cms', app(UpdateService::class)->getAvailableUpdates());
    }

    public function test_fragments_of_the_page_reuse_its_server_check(): void
    {
        $this->boot();
        $this->release(['flute_missing_extension']);
        $text = __('admin-update.preflight.extension_missing', ['extension' => 'flute_missing_extension']);

        self::assertStringContainsString($text, $this->hero());

        $kept = session()->get('admin.update.core_checks');
        session()->set('admin.update.core_checks', ['issues' => []] + $kept);

        self::assertStringNotContainsString($text, $this->hero(['_fragment' => UpdateCenterPage::HERO]));
        self::assertStringContainsString($text, $this->hero());
    }

    public function test_versions_left_by_earlier_updates_can_be_restored(): void
    {
        $this->boot();

        $html = view('admin-update::facts', [
            'version' => App::VERSION,
            'channel' => 'stable',
            'checkedAgo' => null,
            'backupsEnabled' => false,
            'restorable' => ['2.0.0'],
        ])->render();

        self::assertStringContainsString('data-flute-action="restoreCoreVersion"', $html);
        self::assertStringContainsString('data-action-params=\'{"version":"2.0.0"}\'', $html);
        self::assertStringContainsString('<template data-update-frame>', $html);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->ownsUpdateDir) {
                exec('rm -rf ' . escapeshellarg(self::projectPath('storage/app/update')));
            }
            if ($this->feed !== '') {
                exec('rm -rf ' . escapeshellarg($this->feed));
            }
        } finally {
            parent::tearDown();
        }
    }

    private function boot(): void
    {
        $this->bootApp('/admin/update');
        $packages = app(AdminPackageFactory::class);
        $packages->loadPackagesFromDirectory();
        $packages->initializePackages();
    }

    /** @param array<string, mixed> $query */
    private function hero(array $query = []): string
    {
        $data = ( new UpdateOverview() )->build(new PageContext($query));

        return view('admin-update::hero', $data)->render();
    }

    /** @param list<string> $extensions */
    private function release(array $extensions = []): void
    {
        self::assertDirectoryDoesNotExist(self::projectPath('storage/app/update'), 'a journal of this checkout');
        $this->ownsUpdateDir = true;
        $this->feed = sys_get_temp_dir() . '/flute-center-feed-' . bin2hex(random_bytes(6));
        mkdir($this->feed, 0o775, true);

        $manifest = [
            'format' => 1,
            'version' => '99.0.0',
            'channel' => 'stable',
            'min_from' => App::VERSION,
            'php' => '>=8.2',
            'extensions' => $extensions,
            'owned' => ['dirs' => ['app/Core'], 'trees' => [], 'files' => [], 'data' => [], 'seed_if_absent' => []],
            'files' => [],
            'migrations' => [],
        ];
        $zip = new ZipArchive();
        $zip->open($this->feed . '/core.zip', ZipArchive::CREATE);
        $zip->addFromString(ReleaseManifest::FILE, (string) json_encode($manifest));
        $zip->addFromString('composer.lock', (string) file_get_contents(self::projectPath('composer.lock')));
        $zip->close();

        file_put_contents($this->feed . '/core.zip.sig.json', '{"format":2,"version":"99.0.0"}');
        file_put_contents(
            $this->feed . '/feed.json',
            (string) json_encode([
                'releases' => [[
                    'version' => '99.0.0',
                    'channel' => 'stable',
                    'archive' => 'core.zip',
                    'sidecar' => 'core.zip.sig.json',
                ]],
            ]),
        );
        config()->set('app.update_feed_file', $this->feed . '/feed.json');
        config()->set('app.update_channel', 'stable');
    }
}
