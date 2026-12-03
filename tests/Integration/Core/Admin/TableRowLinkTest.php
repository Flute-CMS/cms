<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Admin\UI\Table\Column;
use Flute\Admin\UI\Table\Table;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A row that opens a page carries that page as a real link: middle click, focus and Enter work without script. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TableRowLinkTest extends IntegrationTestCase
{
    public function test_the_first_cell_of_a_row_with_a_page_is_a_link_unless_it_has_a_control_of_its_own(): void
    {
        $this->bootApp('/admin');
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));

        $render = static fn(Column $first): string => app(ComponentRenderer::class)->renderComponent(Table::make(
            'zz-links',
        )
            ->columns([$first, Column::make('state')])
            ->rows([
                ['id' => 1, 'name' => 'Alpha', 'state' => 'on', '_href' => '/admin/zz/1'],
                ['id' => 2, 'name' => 'Beta', 'state' => 'off'],
            ]));

        $html = $render(Column::make('name'));
        self::assertMatchesRegularExpression(
            '~<a class="flute-table__row-link" href="/admin/zz/1">\s*Alpha\s*</a>~',
            $html,
        );
        self::assertSame(1, substr_count($html, 'flute-table__row-link'), 'one link a row, none without a page');

        $own = $render(Column::make('name')->render(
            static fn($value): string => '<a href="/elsewhere">' . $value . '</a>',
        ));
        self::assertStringNotContainsString('flute-table__row-link', $own, 'a link is never nested in a link');
        self::assertStringContainsString('data-flute-href="/admin/zz/1"', $own);
    }
}
