<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Starters\StarterCatalog;
use Flute\Tests\Support\FluteTestCase;

final class StarterCatalogTest extends FluteTestCase
{
    private string $core;

    private string $extra;

    protected function setUp(): void
    {
        $root = sys_get_temp_dir() . '/flute-starters-' . bin2hex(random_bytes(4));
        $this->core = $root . '/core';
        $this->extra = $root . '/extra';
        mkdir($this->core, 0o777, true);
        mkdir($this->extra, 0o777, true);
        self::put($this->core . '/_base.json', ['pages' => [['role' => 'servers', 'sections' => []]]]);
        self::put($this->core . '/cs2.json', [
            'key' => 'cs2',
            'order' => 1,
            'label' => 'core',
            'pages' => [['role' => 'home', 'sections' => []]],
        ]);
        self::put($this->core . '/rust.json', ['key' => 'rust', 'order' => 3, 'label' => 'rust', 'pages' => []]);
    }

    public function test_without_extra_directories_the_catalog_is_unchanged(): void
    {
        $catalog = new StarterCatalog($this->core);

        self::assertSame(['cs2', 'rust'], array_keys($catalog->all()));
        self::assertSame('core', $catalog->get('cs2')['label']);
        self::assertSame(['home', 'servers'], array_column($catalog->get('cs2')['pages'], 'role'));
    }

    public function test_a_later_directory_replaces_a_starter_by_key_and_still_gets_the_core_base(): void
    {
        self::put($this->extra . '/cs2.json', [
            'key' => 'cs2',
            'order' => 1,
            'label' => 'module',
            'pages' => [['role' => 'home', 'sections' => []], ['role' => 'rules', 'sections' => []]],
        ]);
        self::put($this->extra . '/_base.json', ['pages' => [['role' => 'ignored', 'sections' => []]]]);
        self::put($this->extra . '/broken.json', ['key' => 'other', 'pages' => []]);

        $catalog = new StarterCatalog($this->core);
        $catalog->all(); // a cached read must not survive addDirectory()
        $catalog->addDirectory($this->extra);

        self::assertSame(['cs2', 'rust'], array_keys($catalog->all()), 'a key that does not match its file is skipped');
        self::assertSame('module', $catalog->get('cs2')['label']);
        self::assertSame(['home', 'rules', 'servers'], array_column($catalog->get('cs2')['pages'], 'role'));
    }

    private static function put(string $file, array $data): void
    {
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}
