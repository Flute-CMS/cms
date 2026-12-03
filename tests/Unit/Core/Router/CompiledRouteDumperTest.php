<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\CompiledRouteDumper;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class CompiledRouteDumperTest extends FluteTestCase
{
    private string $cacheFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacheFile =
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute_compiled_routes_' . uniqid('', true) . '.php';
    }

    protected function tearDown(): void
    {
        if (is_file($this->cacheFile)) {
            @unlink($this->cacheFile);
        }
        @unlink($this->cacheFile . '.lock');

        parent::tearDown();
    }

    public function test_dump_writes_cache_file_to_target_path(): void
    {
        $dumper = new CompiledRouteDumper();

        $dumper->dump($this->routes(), $this->cacheFile);

        self::assertFileExists($this->cacheFile);
    }

    public function test_the_dumped_file_is_a_matcher_the_router_can_load(): void
    {
        ( new CompiledRouteDumper() )->dump($this->routes(), $this->cacheFile);

        $matcher = CompiledRouteDumper::matcher($this->cacheFile, new RequestContext());

        self::assertNotNull($matcher);
        self::assertSame('hello', $matcher->match('/hello')['_route']);
    }

    public function test_a_file_dropped_before_the_read_is_no_matcher_and_no_fatal_error(): void
    {
        self::assertNull(CompiledRouteDumper::matcher($this->cacheFile, new RequestContext()));
    }

    public function test_the_file_is_named_after_the_table_so_a_changed_table_never_reads_an_older_one(): void
    {
        CompiledRouteDumper::$directory = sys_get_temp_dir();
        $moved = $this->routes();
        $moved->get('hello')?->setPath('/hi');
        $other = $this->routes();
        $other->get('hello')?->setDefault('_controller', 'Other::action');

        try {
            $file = CompiledRouteDumper::file('front', $this->routes());

            self::assertSame($file, CompiledRouteDumper::file('front', $this->routes()));
            self::assertNotSame($file, CompiledRouteDumper::file('front', $moved));
            self::assertNotSame($file, CompiledRouteDumper::file('front', $other));
            self::assertStringStartsWith(sys_get_temp_dir() . '/routes_compiled_front_', $file);
        } finally {
            CompiledRouteDumper::$directory = null;
        }
    }

    public function test_forget_removes_every_compiled_file_of_the_directory(): void
    {
        $dir = sys_get_temp_dir() . '/flute_compiled_' . bin2hex(random_bytes(4));
        mkdir($dir);
        CompiledRouteDumper::$directory = $dir;

        try {
            $file = CompiledRouteDumper::file('front', $this->routes());
            ( new CompiledRouteDumper() )->dump($this->routes(), $file);
            touch($dir . '/routes_compiled_front.php');
            touch($dir . '/kept.php');

            CompiledRouteDumper::forget();

            self::assertSame([$dir . '/kept.php'], glob($dir . '/*.php'));
        } finally {
            CompiledRouteDumper::$directory = null;
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function test_dump_overwrites_existing_cache_file(): void
    {
        $dumper = new CompiledRouteDumper();
        file_put_contents($this->cacheFile, "<?php return 'stale';");

        $dumper->dump($this->routes(), $this->cacheFile);

        $contents = (string) file_get_contents($this->cacheFile);
        self::assertStringNotContainsString('stale', $contents);
        self::assertStringContainsString("'_route' => 'hello'", $contents);
    }

    public function test_a_table_already_dumped_by_a_concurrent_request_is_not_compiled_again(): void
    {
        file_put_contents($this->cacheFile, "<?php return ['written' => 'first'];");

        ( new CompiledRouteDumper() )->dump($this->routes(), $this->cacheFile);

        self::assertSame("<?php return ['written' => 'first'];", file_get_contents($this->cacheFile));
    }

    public function test_a_truncated_file_is_written_again(): void
    {
        file_put_contents($this->cacheFile, '<?php return [');

        ( new CompiledRouteDumper() )->dump($this->routes(), $this->cacheFile);

        self::assertStringContainsString("'_route' => 'hello'", (string) file_get_contents($this->cacheFile));
    }

    public function test_dump_does_not_leave_temporary_files_behind(): void
    {
        $dumper = new CompiledRouteDumper();

        $dumper->dump($this->routes(), $this->cacheFile);

        $leftovers = glob($this->cacheFile . '.*.tmp');
        self::assertSame([], $leftovers === false ? [] : $leftovers);
    }

    private function routes(): RouteCollection
    {
        $collection = new RouteCollection();
        $collection->add('hello', new Route('/hello'));

        return $collection;
    }
}
