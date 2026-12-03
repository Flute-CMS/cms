<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Core\Localization\CommunityTranslations;
use Flute\Tests\Support\FluteTestCase;

final class CommunityTranslationsTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-community-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_a_missing_directory_means_an_empty_layer(): void
    {
        self::assertSame([], ( new CommunityTranslations($this->dir) )->forLocale('ru'));
    }

    public function test_a_broken_file_means_an_empty_layer(): void
    {
        mkdir($this->dir);
        file_put_contents($this->dir . '/ru.php', '<?php return "not an array";');

        self::assertSame([], ( new CommunityTranslations($this->dir) )->forLocale('ru'));
    }

    public function test_write_then_read_round_trips(): void
    {
        $store = new CommunityTranslations($this->dir);
        $store->write([
            'ru' => ['def.save' => 'Сохранить', 'def.cancel' => 'Отмена'],
            'br' => ['def.save' => 'Salvar'],
        ]);

        $fresh = new CommunityTranslations($this->dir);
        self::assertSame(['def.cancel' => 'Отмена', 'def.save' => 'Сохранить'], $fresh->forLocale('ru'));
        self::assertSame(['def.save' => 'Salvar'], $fresh->forLocale('br'));
    }

    public function test_write_drops_keys_that_are_not_domain_dot_key(): void
    {
        $store = new CommunityTranslations($this->dir);
        $store->write(['ru' => ['def.ok' => 'Ок', 'bad' => 'x', '../etc.passwd' => 'y', '' => 'z']]);

        self::assertSame(['def.ok' => 'Ок'], ( new CommunityTranslations($this->dir) )->forLocale('ru'));
    }
}
