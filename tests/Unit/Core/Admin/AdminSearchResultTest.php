<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Tests\Support\FluteTestCase;

final class AdminSearchResultTest extends FluteTestCase
{
    public function test_highlighted_title_escapes_html_before_marking_query(): void
    {
        $result = new AdminSearchResult('<script>alert(1)</script> Alice', '/admin/users');

        self::assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt; <mark class="search-highlight">Alice</mark>',
            $result->getHighlightedTitle('Alice'),
        );
    }

    public function test_highlighted_title_never_marks_inside_an_escaped_entity(): void
    {
        $result = new AdminSearchResult('Tom & Jerry <lt>', '/admin/users');

        self::assertSame(
            'Tom &amp; Jerry &lt;<mark class="search-highlight">lt</mark>&gt;',
            $result->getHighlightedTitle('lt'),
        );
        self::assertSame('Tom &amp; Jerry &lt;lt&gt;', $result->getHighlightedTitle('amp'));
    }

    public function test_highlighted_title_strips_slash_command_prefix_from_query(): void
    {
        $result = new AdminSearchResult('Open user profile', '/admin/users/1');

        self::assertSame(
            'Open user <mark class="search-highlight">profile</mark>',
            $result->getHighlightedTitle('/user profile'),
        );
    }

    public function test_search_result_setters_are_chainable_and_serializable(): void
    {
        $result = (new AdminSearchResult())
            ->setTitle('Users')
            ->setUrl('/admin/users')
            ->setIcon('ph.users')
            ->setCategory('Admin')
            ->setRelevance(50);

        self::assertSame(
            [
                'title' => 'Users',
                'url' => '/admin/users',
                'icon' => 'ph.users',
                'category' => 'Admin',
                'relevance' => 50,
                'action' => null,
                'group' => '',
                'subtitle' => '',
                'image' => '',
                'hint' => '',
                'tip' => '',
                'record' => '',
                'meta' => [],
            ],
            $result->toArray(),
        );
    }
}
