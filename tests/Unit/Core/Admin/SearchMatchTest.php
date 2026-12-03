<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Search\Controllers\AdminSearchController;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use PHPUnit\Framework\TestCase;

final class SearchMatchTest extends TestCase
{
    public function test_ranks_exact_over_prefix_over_word_over_substring(): void
    {
        $exact = SearchMatch::score('servers', 'Servers');
        $prefix = SearchMatch::score('serv', 'Servers');
        $word = SearchMatch::score('smtp', 'Use SMTP');
        $words = SearchMatch::score('add serv', 'Add a server');
        $sub = SearchMatch::score('erve', 'Servers');

        self::assertSame(100, $exact);
        self::assertGreaterThan($word, $prefix);
        self::assertGreaterThan($words, $word);
        self::assertGreaterThan($sub, $words);
        self::assertGreaterThan(0, $sub);
    }

    public function test_subsequence_matches_only_when_tight(): void
    {
        self::assertGreaterThan(0, SearchMatch::score('plrs', 'Players'));
        // Letters scattered over a sentence are noise, not a match.
        self::assertSame(0, SearchMatch::score('smtp', 'Transfer limit per 24 hours'));
        self::assertSame(0, SearchMatch::score('zz', 'Players'));
    }

    public function test_another_form_of_a_word_matches_below_a_real_prefix(): void
    {
        self::assertSame(65, SearchMatch::score('новость', 'Новости'));
        self::assertSame(65, SearchMatch::score('сервера', 'Игровые серверы'));
        self::assertSame(65, SearchMatch::score('роль', 'Роли'));
        self::assertGreaterThan(65, SearchMatch::score('новост', 'Новости'));
        self::assertSame(0, SearchMatch::score('новость', 'Новосибирский сервер'));
    }

    public function test_case_and_yo_insensitive(): void
    {
        self::assertSame(100, SearchMatch::score('ТЁМНАЯ', 'тёмная'));
        self::assertSame(100, SearchMatch::score('темная', 'Тёмная'));
    }

    public function test_palette_scope_prefixes(): void
    {
        self::assertSame(['players', 'kes'], AdminSearchController::parse('@ kes'));
        self::assertSame(['actions', ''], AdminSearchController::parse('>'));
        self::assertSame(['navigation', 'mail'], AdminSearchController::parse('/mail'));
        self::assertSame(['invoices', '42'], AdminSearchController::parse('#42'));
        self::assertSame(['players', 'Kestrel'], AdminSearchController::parse('игрок Kestrel'));
        self::assertSame(['', 'игрок'], AdminSearchController::parse('игрок'));
        self::assertSame(['', 'smtp'], AdminSearchController::parse('  smtp '));
    }
}
