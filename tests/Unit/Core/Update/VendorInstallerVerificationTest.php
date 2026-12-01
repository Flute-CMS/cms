<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Filesystem\Filesystem;

final class VendorInstallerVerificationTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-vendor-verify-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app/temp/vendor-install/extract/vendor/composer', 0o755, true);
        mkdir($this->base . 'public', 0o755, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_a_download_without_a_checksum_is_discarded_not_unpacked(): void
    {
        require_once self::projectPath('bootstrap/vendor-installer.php');
        $archive = flute_vendor_archive_path($this->base);
        file_put_contents($archive, 'archive-bytes');

        $state = flute_vendor_phase_verify($this->base, ['sha256' => null] + flute_vendor_default_state());

        self::assertSame('error', $state['phase']);
        self::assertFileDoesNotExist($archive);
    }

    public function test_a_download_that_matches_its_checksum_goes_on_to_extraction(): void
    {
        require_once self::projectPath('bootstrap/vendor-installer.php');
        file_put_contents(flute_vendor_archive_path($this->base), 'archive-bytes');

        $state = flute_vendor_phase_verify($this->base, ['sha256' => hash('sha256', 'archive-bytes')]
        + flute_vendor_default_state());

        self::assertSame('extract', $state['phase']);
    }

    public function test_vendor_of_another_version_is_not_moved_into_place(): void
    {
        require_once self::projectPath('bootstrap/vendor-installer.php');
        $fresh = flute_vendor_extract_root($this->base) . '/vendor';
        file_put_contents($fresh . '/autoload.php', '<?php');
        file_put_contents($this->base . 'composer.lock', json_encode([
            'packages' => [
                ['name' => 'acme/one', 'version' => '2.0.0'],
                ['name' => 'acme/two', 'version' => '1.4.0'],
            ],
        ]));

        $this->installed($fresh, ['acme/one' => '2.0.0', 'acme/two' => '1.3.9']);
        $state = flute_vendor_phase_swap($this->base, flute_vendor_default_state());

        self::assertSame('error', $state['phase']);
        self::assertStringContainsString('acme/two 1.4.0', (string) $state['error']);
        self::assertDirectoryDoesNotExist($this->base . 'vendor');
        self::assertDirectoryDoesNotExist($fresh, 'a retry starts from the download');

        mkdir($fresh . '/composer', 0o755, true);
        file_put_contents($fresh . '/autoload.php', '<?php');
        $this->installed($fresh, ['acme/one' => '2.0.0', 'acme/two' => '1.4.0', 'acme/dev-tool' => '9.0.0']);
        $state = flute_vendor_phase_swap($this->base, flute_vendor_default_state());

        self::assertSame('cleanup', $state['phase']);
        self::assertFileExists($this->base . 'vendor/autoload.php');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_release_without_a_checksum_is_refused_before_the_download(): void
    {
        // Defining the first function of vendor-http.php keeps that file from declaring its own.
        require_once __DIR__ . '/Fixtures/vendor-http-stub.php';
        require_once self::projectPath('bootstrap/vendor-installer.php');
        $zip = 'https://github.com/Flute-CMS/cms/releases/download/v9/flute-cms-with-vendor-v9.zip';

        $GLOBALS['flute_vendor_stub_release'] = [
            'tag_name' => 'v9',
            'assets' => [
                [
                    'name' => 'flute-cms-with-vendor-v9.zip',
                    'browser_download_url' => $zip,
                    'size' => 10,
                    'digest' => null,
                ],
            ],
        ];
        $state = flute_vendor_phase_resolve($this->base, flute_vendor_default_state());

        self::assertSame('error', $state['phase']);
        self::assertStringContainsString('no checksum for flute-cms-with-vendor-v9.zip', (string) $state['error']);

        $GLOBALS['flute_vendor_stub_release']['assets'][0]['digest'] = 'sha256:' . str_repeat('AB', 32);
        $state = flute_vendor_phase_resolve($this->base, flute_vendor_default_state());

        self::assertSame('download', $state['phase']);
        self::assertSame(str_repeat('ab', 32), $state['sha256'], 'the digest GitHub keeps for the upload');

        $GLOBALS['flute_vendor_stub_release']['assets'][] = [
            'name' => 'flute-cms-with-vendor-v9.zip.sha256',
            'browser_download_url' => $zip . '.sha256',
        ];
        $state = flute_vendor_phase_resolve($this->base, flute_vendor_default_state());

        self::assertSame(str_repeat('cd', 32), $state['sha256'], 'the checksum file of the release comes first');
    }

    /**
     * @param array<string, string> $versions
     */
    private function installed(string $vendor, array $versions): void
    {
        $packages = [];
        foreach ($versions as $name => $version) {
            $packages[] = ['name' => $name, 'version' => $version];
        }

        file_put_contents($vendor . '/composer/installed.json', json_encode(['packages' => $packages]));
    }
}
