<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** A lang file added or edited after the catalogue was compiled is read by the next process, nothing cleared by hand. */
#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TranslationNewFileTest extends IntegrationTestCase
{
    private const DOMAIN = 'phpunit_fresh_file';

    public function test_a_new_lang_file_is_seen_without_clearing_the_catalogue(): void
    {
        $key = self::DOMAIN . '.hello';
        @unlink(self::file());
        // The manifest compares directory mtimes at one-second resolution.
        self::assertTrue(touch(dirname(self::file()), time() - 2));
        clearstatcache();

        try {
            $app = $this->bootApp();
            self::assertSame($key, translation()->trans($key, [], 'en'));

            file_put_contents(self::file(), "<?php\n\nreturn ['hello' => 'Hello, new file'];\n");
            clearstatcache();

            $next = new TranslationService($app->get(EventDispatcher::class));

            self::assertSame('Hello, new file', $next->trans($key, [], 'en'));
        } catch (\Throwable $e) {
            @unlink(self::file());

            throw $e;
        }
    }

    #[Depends('test_a_new_lang_file_is_seen_without_clearing_the_catalogue')]
    public function test_an_edited_lang_file_is_seen_by_the_next_process(): void
    {
        try {
            file_put_contents(self::file(), "<?php\n\nreturn ['hello' => 'Hello, edited file'];\n");
            touch(self::file(), time() + 5);
            $this->bootApp();

            self::assertSame('Hello, edited file', translation()->trans(self::DOMAIN . '.hello', [], 'en'));
        } finally {
            @unlink(self::file());
        }
    }

    public function test_a_listed_file_deleted_meanwhile_is_an_empty_domain(): void
    {
        $this->bootApp();
        translation()->registerResource(self::file() . '.gone', 'en', 'phpunit_gone', listed: true);

        self::assertSame('phpunit_gone.key', translation()->trans('phpunit_gone.key', [], 'en'));
    }

    private static function file(): string
    {
        return BASE_PATH . 'app/Core/Modules/GlobalSearch/Resources/lang/en/' . self::DOMAIN . '.php';
    }
}
