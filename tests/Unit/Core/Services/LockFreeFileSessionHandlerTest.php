<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\LockFreeFileSessionHandler;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

final class LockFreeFileSessionHandlerTest extends FluteTestCase
{
    private const ID = 'abcDEF0123456789abcdef0123';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-lockfree-sess-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function test_write_is_atomic_private_and_leaves_no_temp_file(): void
    {
        $handler = $this->open();

        self::assertTrue($handler->write(self::ID, 'a|i:1;'));
        self::assertTrue($handler->write(self::ID, 'a|i:2;'));

        self::assertSame('a|i:2;', $handler->read(self::ID));
        self::assertSame(['sess_' . self::ID], array_map('basename', glob($this->dir . '/*') ?: []));
        self::assertSame(0o600, fileperms($this->dir . '/sess_' . self::ID) & 0o777);
    }

    public function test_session_ids_that_are_not_plain_tokens_never_touch_the_disk(): void
    {
        $handler = $this->open();

        self::assertFalse($handler->write('../../evil', 'x'));
        self::assertSame('', $handler->read('../etc/passwd'));
        self::assertFalse($handler->validateId('a/b'));
    }

    /** Logout in a parallel request must win over this request's stale write. */
    public function test_a_session_destroyed_mid_request_is_not_resurrected(): void
    {
        $this->open()->write(self::ID, 'user_id|i:7;');

        $slow = $this->open();
        self::assertSame('user_id|i:7;', $slow->read(self::ID));

        $this->open()->destroy(self::ID); // parallel logout

        self::assertTrue($slow->write(self::ID, 'user_id|i:7;x|i:1;'));
        self::assertTrue($slow->updateTimestamp(self::ID, 'user_id|i:7;'));
        self::assertFileDoesNotExist($this->dir . '/sess_' . self::ID);
    }

    public function test_gc_removes_only_expired_sessions_and_stray_temp_files(): void
    {
        $handler = $this->open();
        $handler->write('fresh', 'a|i:1;');
        $handler->write('stale', 'a|i:1;');
        touch($this->dir . '/sess_stale', time() - 7200);
        touch($this->dir . '/tmp_crashed', time() - 7200);

        self::assertSame(2, $handler->gc(3600));
        self::assertSame(['sess_fresh'], array_map('basename', glob($this->dir . '/*') ?: []));
    }

    /** A reader running while another process rewrites the file sees old or new data, never a mix. */
    public function test_concurrent_reads_never_see_a_partial_write(): void
    {
        $a = str_repeat('a', 512 * 1024);
        $b = str_repeat('b', 512 * 1024);
        $handler = $this->open();
        $handler->write(self::ID, $a);

        $script = sprintf(
            'require %s; $h = new %s(%s); for ($i = 0; $i < 300; $i++) { $h->write(%s, str_repeat($i %% 2 ? "a" : "b", %d)); }',
            var_export(self::projectPath('vendor/autoload.php'), true),
            LockFreeFileSessionHandler::class,
            var_export($this->dir, true),
            var_export(self::ID, true),
            512 * 1024,
        );
        $writer = proc_open([PHP_BINARY, '-r', $script], [], $pipes);
        self::assertIsResource($writer);

        $reads = 0;
        do {
            $data = $this->open()->read(self::ID);
            self::assertTrue($data === $a || $data === $b, 'read a torn session file (' . strlen($data) . ' bytes)');
            $reads++;
        } while (proc_get_status($writer)['running']);
        proc_close($writer);

        self::assertGreaterThan(1, $reads);
        self::assertSame([], glob($this->dir . '/tmp_*') ?: []);
    }

    /** Through the real PHP session machinery: unchanged data is touched, never rewritten. */
    #[RunInSeparateProcess]
    public function test_unchanged_session_is_not_rewritten(): void
    {
        $file = $this->dir . '/sess_' . self::ID;

        $this->request(static fn(Session $s) => $s->set('user_id', 7));
        $inode = fileinode($file);
        touch($file, time() - 100);
        clearstatcache();

        $this->request(static fn(Session $s) => $s->get('user_id'));
        clearstatcache();
        self::assertSame($inode, fileinode($file), 'unchanged session was rewritten');
        self::assertGreaterThan(time() - 100, filemtime($file), 'unchanged session was not touched');

        $this->request(static fn(Session $s) => $s->set('user_id', 8));
        clearstatcache();
        self::assertNotSame($inode, fileinode($file), 'changed session was not written');
        self::assertStringContainsString('i:8;', (string) file_get_contents($file));
    }

    private function open(): LockFreeFileSessionHandler
    {
        $handler = new LockFreeFileSessionHandler($this->dir);
        $handler->open($this->dir, 'flute_session');

        return $handler;
    }

    /** One simulated request, configured the way SessionService does it. */
    private function request(callable $work): void
    {
        $storage = new NativeSessionStorage(
            ['use_cookies' => 0, 'use_strict_mode' => 0],
            new LockFreeFileSessionHandler($this->dir),
            new MetadataBag('_sf2_meta', 86_400),
        );
        $storage->setId(self::ID);
        $session = new Session($storage);
        $session->start();
        $work($session);
        $session->save();
    }
}
