<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Pages;

use Flute\Admin\Packages\Diagnostics\Handlers\ClearCacheAction;
use Flute\Admin\Packages\Diagnostics\Handlers\RefreshPackagesAction;
use Flute\Admin\Packages\Logs\Support\JournalHub;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\SystemHealth\EnvironmentProbes;
use Flute\Core\SystemHealth\HealthResult;
use Throwable;

/** What a moved or reinstalled site needs from its server: problems with a fix on top, the rest as facts. */
final class EnvironmentPage extends Page
{
    private const LANG = 'admin-diagnostics.environment.';

    public function title(): ?string
    {
        return 'admin-diagnostics.environment.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $problems = [];
        $facts = [];
        foreach ($this->results() as $key => $result) {
            $reason = (string) ( $result->details['reason'] ?? '' );
            if ($reason === 'idle') {
                continue;
            }
            if ($result->status === HealthResult::OK) {
                $facts[] = [
                    'label' => self::LANG . $key . '.label',
                    'value' => $this->text($key, $result),
                    'dot' => 'success',
                ];
                continue;
            }
            $problems[] = [$this->alert($key, $result), $result->details['command'] ?? null];
        }

        return Schema::make(array_values(array_filter([
            Component::make('page-header', 'environment-header')
                ->props([
                    'title' => 'admin-diagnostics.environment.title',
                    'description' => 'admin-diagnostics.environment.description',
                    'icon' => 'sl.linear.cpu',
                ])
                ->children([
                    Component::make('button', 'environment-clear-cache')->props([
                        'label' => self::LANG . 'cache.clear',
                        'icon' => 'sl.linear.restart',
                        'variant' => 'secondary',
                        'action' => 'clearCache',
                    ]),
                    Component::make('more-menu', 'environment-cache-menu')->props([
                        'items' => [[
                            'label' => self::LANG . 'cache.clear_full',
                            'action' => 'clearCache',
                            'params' => ['full' => 1],
                            'confirm' => self::LANG . 'cache.confirm_full',
                            'confirmOk' => self::LANG . 'cache.confirm_ok',
                            'danger' => true,
                        ]],
                    ]),
                ]),
            JournalHub::errorTabs($ctx),
            ...(
                $problems === []
                    ? [Component::make('alert', 'environment-ok')->props([
                        'variant' => 'success',
                        'title' => 'admin-diagnostics.environment.all_ok',
                    ])]
                    : self::withCommands($problems)
            ),
            $facts === []
                ? null
                : Component::make('section', 'environment-fine')
                    ->props(['title' => $problems === [] ? null : 'admin-diagnostics.environment.fine'])
                    ->child(Component::make('fact-list', 'environment-facts')->props(['items' => $facts])),
        ])));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(
                ActionDescriptor::make('refreshPackages')
                    ->authorize('admin.boss')
                    ->handler(RefreshPackagesAction::class),
            )
            ->register(ActionDescriptor::make('clearCache')->authorize('admin.boss')->handler(ClearCacheAction::class));
    }

    /** @return array<string, HealthResult> fails first, then warnings, then the rest, each in reading order */
    private function results(): array
    {
        $results = [];
        foreach (EnvironmentProbes::ALL as $class) {
            $probe = app($class);
            $key = $probe->key();
            try {
                $results[$key] = $probe->check();
            } catch (Throwable $e) {
                logs()->warning('diagnostics.environment_probe_failed[' . $key . ']: ' . $e->getMessage());
                $results[$key] = HealthResult::fail('The check itself failed.', ['reason' => 'crashed']);
            }
        }

        $rank = [HealthResult::FAIL => 0, HealthResult::WARN => 1, HealthResult::OK => 2];
        $order = array_flip(array_keys($results));
        uksort(
            $results,
            static fn(string $a, string $b): int => (
                [$rank[$results[$a]->status], $order[$a]] <=> [
                    $rank[$results[$b]->status],
                    $order[$b],
                ]
            ),
        );

        return $results;
    }

    private function alert(string $key, HealthResult $result): Component
    {
        $id = 'environment-' . str_replace('.', '-', $key);
        $url = $result->details['url'] ?? null;

        $alert = Component::make('alert', $id)->props([
            'variant' => $result->status === HealthResult::FAIL ? 'danger' : 'warning',
            'title' => self::LANG . $key . '.label',
            'text' => $this->text($key, $result),
        ]);
        if (is_string($url) && $url !== '') {
            $external = str_contains($url, '://');
            $alert->child(Component::make('button', $id . '-action')->props(array_filter([
                'label' => self::LANG . $key . '.' . ( $result->details['url_label'] ?? 'action' ),
                'variant' => 'secondary',
                'href' => $external ? $url : url($url)->get(),
                'target' => $external ? '_blank' : null,
                'icon' => $external ? 'sl.linear.square-arrow-right-up' : null,
            ])));
        }
        $action = $result->details['action'] ?? null;
        if (is_string($action) && $action !== '') {
            $alert->child(Component::make('button', $id . '-run')->props([
                'label' => self::LANG . $key . '.action',
                'icon' => 'sl.linear.download-minimalistic',
                'variant' => 'secondary',
                'action' => $action,
            ]));
        }

        return $alert;
    }

    /**
     * A command several problems share (the crontab line) is shown once, under the last of them.
     *
     * @param list<array{Component, scalar|null}> $problems
     * @return list<Component>
     */
    private static function withCommands(array $problems): array
    {
        $last = [];
        foreach ($problems as $i => [, $command]) {
            if (is_string($command) && $command !== '') {
                $last[$command] = $i;
            }
        }

        $components = [];
        foreach ($problems as $i => [$alert, $command]) {
            $components[] = $alert;
            if (is_string($command) && ( $last[$command] ?? null ) === $i) {
                $components[] = Component::make('copy-row', $alert->getId() . '-command')->props(['value' => $command]);
            }
        }

        return $components;
    }

    private function text(string $key, HealthResult $result): string
    {
        $reason = (string) ( $result->details['reason'] ?? '' );

        return (
            $reason === 'crashed'
                ? __(self::LANG . 'crashed')
                : __(self::LANG . $key . '.' . $reason, array_map(strval(...), $result->details))
        );
    }
}
