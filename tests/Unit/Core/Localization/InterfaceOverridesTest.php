<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Core\Localization\InterfaceOverrides;
use PHPUnit\Framework\TestCase;

/** Admin edits of interface phrases live beside the i18n files, never in them. */
final class InterfaceOverridesTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/flute-i18n-overrides-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function test_a_missing_file_means_no_overrides(): void
    {
        self::assertSame([], ( new InterfaceOverrides($this->file) )->forLocale('ru'));
    }

    public function test_put_sets_and_removes_per_language(): void
    {
        $store = new InterfaceOverrides($this->file);
        $store->put([
            'ru' => ['def.save' => 'Сохранить!', 'def.cancel' => 'Отмена'],
            'de' => ['def.save' => 'Speichern'],
        ]);
        $store->put(['ru' => ['def.cancel' => null], 'de' => ['def.save' => '  ']]);

        $fresh = new InterfaceOverrides($this->file);
        self::assertSame(['def.save' => 'Сохранить!'], $fresh->forLocale('ru'));
        self::assertSame([], $fresh->forLocale('de'));
        self::assertSame(['ru' => ['def.save' => 'Сохранить!']], $fresh->all());
    }

    public function test_a_second_writer_keeps_the_first_writers_edits(): void
    {
        $first = new InterfaceOverrides($this->file);
        $second = new InterfaceOverrides($this->file);
        $first->all();
        $second->all();

        $first->put(['ru' => ['def.save' => 'A']]);
        $second->put(['ru' => ['def.cancel' => 'B']]);

        self::assertSame(
            ['def.save' => 'A', 'def.cancel' => 'B'],
            ( new InterfaceOverrides($this->file) )->forLocale('ru'),
        );
    }

    public function test_keys_that_are_not_domain_dot_key_and_junk_are_ignored(): void
    {
        file_put_contents($this->file, '{"ru": {"def.ok": "Ок", "bad": 5}, "en": "x"}');
        $store = new InterfaceOverrides($this->file);
        $store->put(['ru' => ['nodomain' => 'x', '../etc.passwd' => 'y']]);

        self::assertSame(['ru' => ['def.ok' => 'Ок']], ( new InterfaceOverrides($this->file) )->all());
    }
}
