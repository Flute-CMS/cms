<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Controllers;

use Flute\Admin\Packages\Search\Listeners\ActionsSearchListener;
use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\Packages\Search\Services\AdminSearchHandler;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Illuminate\View\View;

/**
 * The one ⌘K endpoint. A `query` may open with a scope prefix: "@" players, ">" actions, "/" screens, "#" invoices.
 * `recent` ranks the paths the admin opened lately higher. Empty query = suggestions.
 */
class AdminSearchController extends BaseController
{
    /** prefix => group key */
    public const SCOPES = ['@' => 'players', '>' => 'actions', '/' => 'navigation', '#' => 'invoices'];

    /** Spoken scopes, matched as a whole first word. */
    private const SCOPE_WORDS = [
        'player' => 'players',
        'players' => 'players',
        'игрок' => 'players',
        'игроки' => 'players',
    ];

    public function search(FluteRequest $request): View
    {
        [$scope, $term] = self::parse((string) $request->input('query', ''));

        if ($scope === '' && $term === '') {
            return $this->defaultState();
        }

        $recent = array_values(array_filter(
            array_slice(explode(',', (string) $request->input('recent', '')), 0, 8),
            static fn(string $p): bool => str_starts_with($p, '/admin'),
        ));

        return view('admin-search::results', [
            'groups' => app(AdminSearchHandler::class)->groups($term, $scope, $recent),
            'query' => $term,
            'scope' => $scope,
        ]);
    }

    /** Kept for old palettes pointing at /admin/search/commands. */
    public function slashCommands(FluteRequest $request): View
    {
        return $this->search($request);
    }

    /**
     * @return array{0: string, 1: string} scope group key ('' = all) and the term
     */
    public static function parse(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return ['', ''];
        }

        $scope = self::SCOPES[$query[0]] ?? null;
        if ($scope !== null) {
            return [$scope, trim(substr($query, 1))];
        }

        $first = mb_strtolower(strtok($query, ' ') ?: '', 'UTF-8');
        if (isset(self::SCOPE_WORDS[$first]) && str_contains($query, ' ')) {
            return [self::SCOPE_WORDS[$first], trim(mb_substr($query, mb_strlen($first, 'UTF-8'), null, 'UTF-8'))];
        }

        return ['', $query];
    }

    /**
     * Empty-state suggestions: a few destinations, useful actions, and the scope prefixes.
     */
    protected function defaultState(): View
    {
        $can = static fn(string $cap): bool => user()->can($cap);

        $actions = array_slice(
            array_values(array_filter(
                AdminActionsRegistry::allowed($can),
                static fn(array $a): bool => (
                    $a['href'] !== ''
                    || str_starts_with($a['action'], 'surface:')
                    || $a['tip'] !== ''
                ),
            )),
            0,
            5,
        );

        return view('admin-search::default', [
            'suggestions' => $this->navigationSuggestions(5),
            'actions' => array_map(static fn(array $a) => ActionsSearchListener::result($a, 50), $actions),
            'scopes' => array_filter(
                [
                    ['prefix' => '@', 'label' => __('search.scope.players'), 'show' => $can('admin.users.view')],
                    ['prefix' => '>', 'label' => __('search.scope.actions'), 'show' => true],
                    ['prefix' => '/', 'label' => __('search.scope.navigation'), 'show' => true],
                    ['prefix' => '#', 'label' => __('search.scope.invoices'), 'show' => $can('admin.payments')],
                ],
                static fn(array $s): bool => $s['show'],
            ),
        ]);
    }

    /**
     * @return list<array{title: string, url: string, icon: ?string, section: string}>
     */
    protected function navigationSuggestions(int $limit): array
    {
        try {
            $tree = \Flute\Admin\UI\Shell\ProductShell::navigationTree(
                static fn(string $cap): bool => user()->can($cap),
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($tree as $group) {
            foreach ($group['items'] as $item) {
                // Home is where the admin already is; the palette suggests elsewhere.
                if (count($out) >= $limit || $item['href'] === '/admin' || $item['key'] === 'ai') {
                    continue;
                }

                $icon = (string) $item['icon'];
                $out[] = [
                    'title' => __((string) $item['label']),
                    'url' => (string) url((string) $item['href']),
                    'icon' => $icon !== '' ? $icon : null,
                    'section' => __((string) $group['label']),
                ];
            }
        }

        return $out;
    }
}
