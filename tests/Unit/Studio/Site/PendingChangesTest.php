<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Flute\Core\Modules\Studio\Site\PendingChanges;
use PHPUnit\Framework\TestCase;

final class PendingChangesTest extends TestCase
{
    public function test_theme_counts_changed_tokens_plus_preset_and_decor(): void
    {
        $published = ['base' => ['preset' => 'warm'], 'delta' => ['accent' => '#111', 'radius.scale' => 'm']];
        $draft = [
            'base' => ['preset' => 'midnight'],
            'delta' => ['accent' => '#222', 'radius.scale' => 'm', 'density' => 'compact'],
            'decor' => ['pack' => 'x'],
        ];

        self::assertSame(4, PendingChanges::count('theme', $draft, $published));
        self::assertSame(0, PendingChanges::count('theme', $published, $published));
    }

    public function test_texts_count_every_changed_key_across_locales(): void
    {
        $published = ['ru' => ['def.a' => 'А', 'def.b' => 'Б']];
        $draft = ['ru' => ['def.a' => 'А!', 'def.b' => 'Б'], 'en' => ['def.a' => 'A']];

        self::assertSame(2, PendingChanges::count('texts', $draft, $published));
    }

    public function test_inserts_count_by_id_not_by_position(): void
    {
        $one = ['id' => 'i1', 'scope' => 'global', 'content' => []];
        $two = ['id' => 'i2', 'scope' => 'global', 'content' => []];
        $three = ['id' => 'i3', 'scope' => 'global', 'content' => []];

        self::assertSame(1, PendingChanges::count('inserts', [$three, $one, $two], [$one, $two]), 'one added in front');
        self::assertSame(2, PendingChanges::count('inserts', [['scope' => 'page:/'] + $one], [$one, $two]));
    }

    public function test_frame_counts_keys_and_brand_fields(): void
    {
        $published = ['header.sticky' => 'on', 'brand' => ['name' => 'A', 'logo' => 'a.png']];
        $draft = [
            'header.sticky' => 'off',
            'footer.layout' => 'columns',
            'brand' => ['name' => 'B', 'logo' => 'a.png'],
        ];

        self::assertSame(3, PendingChanges::count('frame', $draft, $published));
    }

    public function test_css_is_one_change_or_none(): void
    {
        self::assertSame(1, PendingChanges::count('css', 'a{}', ''));
        self::assertSame(0, PendingChanges::count('css', 'a{}', 'a{}'));
    }

    public function test_rows_name_layers_and_pages_in_words(): void
    {
        $t = static fn(string $key, array $with = []): string => (
            $key . ( $with === [] ? '' : json_encode($with, JSON_UNESCAPED_UNICODE) )
        );
        $choice = static fn(string $key, int $count): string => $key . '#' . $count;

        $rows = PendingChanges::rows(
            [
                'layers' => ['texts' => 3, 'css' => 1],
                'pages' => [
                    ['id' => 7, 'title' => 'Главная', 'blocks' => 2, 'meta' => true],
                    ['id' => 8, 'title' => 'Новости', 'new' => true],
                    ['id' => 9, 'title' => 'Правила'],
                ],
            ],
            $t,
            $choice,
        );

        self::assertSame(
            [
                [
                    'key' => 'layer:texts',
                    'layer' => 'texts',
                    'page' => 0,
                    'label' => 'studio.site.layers.texts',
                    'detail' => 'studio.site.count.texts#3',
                    'hint' => 'studio.site.affects.texts',
                    'global' => true,
                ],
                [
                    'key' => 'layer:css',
                    'layer' => 'css',
                    'page' => 0,
                    'label' => 'studio.site.layers.css',
                    'detail' => 'studio.site.count.css#1',
                    'hint' => 'studio.site.affects.css',
                    'global' => true,
                ],
                [
                    'key' => 'page:7',
                    'layer' => '',
                    'page' => 7,
                    'label' => 'Главная',
                    'detail' => 'studio.site.page_blocks#2 · studio.site.page_meta',
                    'hint' => '',
                    'global' => false,
                ],
                [
                    'key' => 'page:8',
                    'layer' => '',
                    'page' => 8,
                    'label' => 'Новости',
                    'detail' => 'studio.site.page_new',
                    'hint' => '',
                    'global' => false,
                ],
                [
                    'key' => 'page:9',
                    'layer' => '',
                    'page' => 9,
                    'label' => 'Правила',
                    'detail' => 'studio.site.page_changed',
                    'hint' => '',
                    'global' => false,
                ],
            ],
            $rows,
        );
        self::assertSame(5, PendingChanges::total(['layers' => ['texts' => 3, 'css' => 1], 'pages' => [['id' => 7]]]));
    }

    public function test_a_layer_undone_back_to_published_is_not_a_change(): void
    {
        $pending = ['layers' => ['theme' => 0], 'pages' => []];

        self::assertSame(0, PendingChanges::total($pending));
        self::assertSame([], PendingChanges::rows($pending, static fn(): string => '', static fn(): string => ''));
        self::assertSame(['theme'], PendingChanges::unchanged($pending));
    }
}
