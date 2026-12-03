<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Modules\Translation\Services\LangFileLoader;
use PHPUnit\Framework\TestCase;

final class LangFileLoaderTest extends TestCase
{
    public function test_a_missing_file_is_an_empty_domain_and_an_existing_one_is_read(): void
    {
        $file = sys_get_temp_dir() . '/flute-lang-' . bin2hex(random_bytes(4)) . '.php';
        $loader = new LangFileLoader();

        self::assertSame([], $loader->load($file, 'en', 'demo')->all());

        file_put_contents($file, "<?php\n\nreturn ['hello' => 'Hello'];\n");

        try {
            self::assertSame('Hello', $loader->load($file, 'en', 'demo')->get('hello', 'demo'));
        } finally {
            unlink($file);
        }
    }
}
