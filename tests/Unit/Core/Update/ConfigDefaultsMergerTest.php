<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Updaters\ConfigDefaultsMerger;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ConfigDefaultsMergerTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-config-merge-' . bin2hex(random_bytes(6));
        foreach (['package', 'previous', 'site'] as $dir) {
            mkdir($this->base . '/' . $dir, 0o755, true);
        }
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_an_introduced_key_is_added_and_the_owner_values_and_file_mode_are_kept(): void
    {
        $this->put('previous/example.php', ['name' => 'Default']);
        $this->put('package/example.php', ['name' => 'Default', 'limit' => 10]);
        $this->put('site/example.php', ['name' => 'Owner']);
        chmod($this->base . '/site/example.php', 0o640);

        $written = ( new ConfigDefaultsMerger() )->merge(
            $this->base . '/package',
            $this->base . '/site',
            $this->base . '/previous',
        );

        clearstatcache();
        self::assertSame(['example'], $written);
        self::assertSame(['name' => 'Owner', 'limit' => 10], require $this->base . '/site/example.php');
        self::assertSame(0o640, fileperms($this->base . '/site/example.php') & 0o777);
    }

    /** @param array<string, mixed> $data */
    private function put(string $relative, array $data): void
    {
        file_put_contents($this->base . '/' . $relative, "<?php\n\nreturn " . var_export($data, true) . ";\n");
    }
}
