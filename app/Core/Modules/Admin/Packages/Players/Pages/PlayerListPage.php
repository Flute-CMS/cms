<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Pages;

use Flute\Admin\Packages\Players\Queries\PlayerListQuery;
use Flute\Admin\Packages\Players\Support\PlayerCharts;
use Flute\Admin\Packages\Players\Tables\PlayerColumns;
use Flute\Admin\Packages\Players\Tables\PlayerFilters;
use Flute\Admin\Packages\Server\Support\LinkSetup;
use Flute\Admin\Packages\Server\Support\PlayerHistoryChart;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;

/**
 * The one Players list: site accounts and game-only people in the same rows, with saved views as tabs.
 */
final class PlayerListPage extends Page
{
    private const FILTER_KEYS = ['segment', 'status', 'role', 'period'];

    public function title(): ?string
    {
        return 'admin-players.directory.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.users.view';
    }

    /**
     * @param array<string, int> $counts {@see PlayerListQuery::counts()}
     * @return list<array<string, mixed>>
     */
    private function overview(array $counts): array
    {
        $filtered = static fn(string $key, string $value): string => (
            (string) url('/admin/players') . '?' . http_build_query(['players-table_filters' => [$key => $value]])
        );
        $signups = ChartSources::resolve(PlayerCharts::SIGNUPS, ChartPeriod::preset('30d'));

        return [
            [
                'label' => 'admin-players.overview.online',
                'value' => $counts['online'],
                'source' => PlayerHistoryChart::SOURCE_ALL,
                'period' => '24h',
                'agg' => 'max',
                'hint' => 'admin-players.overview.online_peak',
                'hintEmpty' => 'admin-players.overview.online_window',
                'href' => $filtered('segment', 'online'),
            ],
            [
                'label' => 'admin-players.overview.new',
                'source' => PlayerCharts::NEW_PLAYERS,
                'period' => '30d',
                'hint' => $signups !== null ? 'admin-players.overview.new_signups' : null,
                'hintParams' => ['signups' => ChartSources::total($signups ?? []) ?? 0],
                'tip' => 'admin-players.overview.new_tip',
                'href' => $filtered('period', '30d'),
            ],
            [
                'label' => 'admin-players.overview.active',
                'value' => $counts['active'],
                'meter' => $counts['all'] > 0 ? $counts['active'] / $counts['all'] : 0,
                'hint' => 'admin-players.overview.active_share',
                'hintParams' => [
                    'share' => $counts['all'] > 0 ? (int) round(( $counts['active'] / $counts['all'] ) * 100) : 0,
                ],
            ],
            [
                'label' => 'admin.chart.metrics.revenue',
                'source' => 'payments.revenue',
                'period' => '30d',
                'hint' => 'admin-players.overview.donators',
                'hintParams' => ['count' => $counts['donators']],
            ],
            [
                'label' => 'admin-players.overview.banned',
                'value' => $counts['banned'],
                'source' => PlayerCharts::BANS,
                'period' => '30d',
                'hint' => 'admin-players.overview.bans_new',
                'hintEmpty' => 'admin-players.overview.bans_none',
                'href' => $filtered('segment', 'banned'),
            ],
        ];
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery(
            $ctx->all(),
            'players-table',
            ['lastSeenAt', 'createdAt', 'name'],
            self::FILTER_KEYS,
        );

        $query = new PlayerListQuery();
        $data = $query->paginate($state);
        $counts = $query->counts();

        // The counts are of the whole list: beside a search or a filter they would contradict the rows shown.
        $narrowed = $state->hasSearch() || array_filter(array_diff_key($state->filters(), ['segment' => true])) !== [];
        $tabs = [[
            'value' => '',
            'label' => 'admin-players.directory.tabs.all',
            'count' => $narrowed ? null : $counts['all'],
        ]];
        foreach (PlayerListQuery::TABS as $tab) {
            $tabs[] = [
                'value' => $tab,
                'label' => 'admin-players.directory.tabs.' . $tab,
                'count' => $narrowed ? null : $counts[$tab],
            ];
        }

        $table = Table::make('players-table')
            ->columns(PlayerColumns::columns($data['moduleColumns']))
            ->filters(PlayerFilters::filters())
            ->filterKeys(self::FILTER_KEYS)
            ->searchable(['name'])
            ->prop('searchPlaceholder', __('admin-players.directory.search'))
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-players.directory.empty'));

        return Schema::make([
            Component::make('page-header', 'players-header')->props([
                'title' => 'admin-players.directory.title',
                'description' => 'admin-players.directory.description',
                'icon' => 'sl.linear.users-group-rounded',
                'docs' => 'users/players',
            ]),
            ...(
                OnboardingState::hintOpen('players-no-link')
                && $ctx->can('admin.servers')
                && $counts['game'] === 0
                && LinkSetup::missing()
                    ? [Component::make('hint', 'players-no-link')
                        ->props([
                            'key' => 'players-no-link',
                            'title' => 'admin-players.directory.no_link_title',
                            'text' => 'admin-players.directory.no_link',
                        ])
                        ->children([LinkSetup::button('players-no-link-action')])]
                    : []
            ),
            Component::make('spark-strip', 'players-overview')->props([
                'items' => $this->overview($counts),
                'sparks' => false,
            ]),
            Component::make('list-tabs', 'players-tabs')->props([
                'table' => 'players-table',
                'filter' => 'segment',
                'tabs' => $tabs,
            ]),
            $table,
        ]);
    }
}
