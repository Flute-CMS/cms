<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Setup;

use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The root index.php, run by a real PHP server against a copy of the tree with a stand-in site in public/.
 */
final class RootSetupPageTest extends FluteTestCase
{
    private string $root;

    /** @var resource|null */
    private $server;

    private int $port;

    protected function setUp(): void
    {
        $files = new Filesystem();
        $this->root = sys_get_temp_dir() . '/flute-root-page-' . bin2hex(random_bytes(6));

        $files->copy(self::projectPath('index.php'), $this->root . '/index.php');
        $files->mirror(self::projectPath('setup'), $this->root . '/setup');
        $files->copy(self::projectPath('i18n/en/setup_root.php'), $this->root . '/i18n/en/setup_root.php');
        $files->dumpFile($this->root . '/vendor/autoload.php', '<?php');
        $files->dumpFile(
            $this->root . '/public/index.php',
            '<?php echo "SITE ", $_SERVER["REQUEST_METHOD"], " ", $_SERVER["REQUEST_URI"];',
        );
        $files->dumpFile($this->root . '/storage/logs/flute.log', 'secret');
        $files->dumpFile(
            $this->root . '/bootstrap/required-extensions.php',
            '<?php return ["json", "no_such_extension"];',
        );
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        ( new Filesystem() )->remove($this->root);
    }

    public function test_the_bridge_hands_every_method_to_the_site_and_keeps_its_own_two_actions(): void
    {
        file_put_contents($this->root . '/.flute-serve-root', 'on');
        $this->serve();

        foreach (['GET', 'POST', 'PUT', 'DELETE'] as $method) {
            self::assertSame([200, 'SITE ' . $method . ' /login'], $this->request($method, '/login', 'email=a'));
        }

        self::assertSame([200, 'SITE POST /wire'], $this->request('POST', '/wire', 'action=save'));
        self::assertSame(403, $this->request('POST', '/storage/logs/flute.log', 'a=1')[0]);

        [$status, $body] = $this->request('POST', '/', 'action=apply_fixes');
        self::assertSame(200, $status);
        self::assertArrayHasKey('results', (array) json_decode($body, true), 'answered by the setup page');

        self::assertStringContainsString('"reload":true', $this->request('POST', '/', 'action=enable_bridge')[1]);
    }

    public function test_an_installed_site_hands_the_setup_page_and_its_actions_to_the_site(): void
    {
        file_put_contents($this->root . '/.flute-serve-root', 'on');
        ( new Filesystem() )->dumpFile($this->root . '/config/installer.php', "<?php return ['finished' => true];");
        $this->serve();

        self::assertSame([200, 'SITE GET /?flute_setup'], $this->request('GET', '/?flute_setup'));
        self::assertSame([200, 'SITE POST /'], $this->request('POST', '/', 'action=apply_fixes'));
    }

    public function test_the_page_names_the_missing_extensions_of_the_shared_list(): void
    {
        $this->serve();

        [$status, $body] = $this->request('GET', '/');

        self::assertSame(200, $status);
        self::assertStringContainsString('PHP extensions are missing: no_such_extension.', $body);
    }

    public function test_the_htaccess_it_writes_is_the_shipped_one(): void
    {
        $this->serve();

        [$status, $body] = $this->request('POST', '/', 'action=apply_fixes&fixes=root_htaccess');

        self::assertSame(200, $status);
        self::assertTrue(json_decode($body, true, 512, JSON_THROW_ON_ERROR)['results']['root_htaccess']['ok']);
        self::assertFileEquals(__DIR__ . '/Fixtures/root.htaccess', $this->root . '/.htaccess');
        self::assertFileEquals(self::projectPath('.htaccess'), __DIR__ . '/Fixtures/root.htaccess');
    }

    private function serve(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = (string) stream_socket_get_name($socket, false);
        $this->port = (int) substr($name, strrpos($name, ':') + 1);
        fclose($socket);

        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, 'index.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $this->root,
        );
        self::assertIsResource($server);
        $this->server = $server;

        for ($i = 0; $i < 100; $i++) {
            $probe = @fsockopen('127.0.0.1', $this->port, $errno, $error, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return;
            }
            usleep(50_000);
        }

        self::fail('The PHP server did not start.');
    }

    /**
     * @return array{int, string}
     */
    private function request(string $method, string $path, string $body = ''): array
    {
        $response = file_get_contents('http://127.0.0.1:' . $this->port . $path, false, stream_context_create([
            'http' => [
                'method' => $method,
                'header' => 'Content-Type: application/x-www-form-urlencoded',
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]));

        preg_match('#^HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $status);

        return [(int) ( $status[1] ?? 0 ), (string) $response];
    }
}
