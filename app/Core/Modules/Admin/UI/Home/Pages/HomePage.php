<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home\Pages;

use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeAssembler;
use Flute\Admin\UI\Home\HomeProviderRegistry;
use Flute\Admin\UI\Home\HomeStart;
use Flute\Admin\UI\Home\HomeWidget;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Onboarding\ShellOnboarding;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;

/**
 * Admin home page: lays out the assembled slots as a dashboard; empty slots collapse. No route wiring here.
 */
final class HomePage extends Page
{
    private const KNOWN_SLOTS = [
        'home.status',
        'home.attention',
        'home.actions',
        'home.feed',
        'home.trends',
        HomeWidget::SLOT_HERO,
    ];

    private const MAX_HERO_LINKS = 1;

    private HomeAssembler $assembler;

    public function __construct(?HomeAssembler $assembler = null)
    {
        $this->assembler = $assembler ?? new HomeAssembler(app(HomeProviderRegistry::class));
    }

    public function title(): ?string
    {
        return 'admin-home.title';
    }

    public function permission(): string|array|null
    {
        return 'admin';
    }

    public function schema(PageContext $ctx): Schema
    {
        $actor = new HomeActor(static fn(string $cap): bool => $ctx->can($cap));

        // Per admin and language: widgets are gated by that admin's permissions and carry translated text.
        $slots = $this->assembler->assemble($actor, 'admin.home.slots.' . (int) user()->id . '.' . app()->getLang());
        $this->mergeSurfaceWidgets($slots);

        $schema = Schema::make([
            Component::make('home-hero', 'home-hero')
                ->props(['name' => $this->actorName()])
                ->children(array_slice($slots[HomeWidget::SLOT_HERO] ?? [], 0, self::MAX_HERO_LINKS)),
        ]);

        $start = HomeStart::component($ctx);
        if ($start !== null) {
            $schema->add($start);
        }

        // Only when something is actually wrong — no "all clear" filler.
        $attention = $this->coalesceAttention($slots['home.attention'] ?? []);
        if ($attention !== []) {
            $schema->add(
                Component::make('section', 'home-attention')
                    ->props(['title' => 'admin-home.attention.section'])
                    ->children($attention),
            );
        }

        $strip = $this->coalesceStatus($slots['home.status'] ?? []);
        if ($strip !== null) {
            $schema->add($strip);
        }

        // Tutorial cards while setup is unfinished; the checklist itself is the sidebar dock.
        $tutorials = $this->tutorialsComponent($ctx);
        if ($tutorials !== null) {
            $schema->add($tutorials);
        }

        $trends = array_slice($slots['home.trends'] ?? [], 0, 2);
        if ($trends !== []) {
            $schema->add(Component::make('section', 'home-trends')
                ->props(['title' => 'admin.chart.trends'])
                ->children([
                    Component::make('grid', 'home-trends-grid')
                        ->props(['columns' => count($trends), 'gap' => 'md'])
                        ->children($trends),
                    Component::make('link', 'home-trends-all')->props([
                        'label' => 'admin-dashboard.analytics.all',
                        'href' => (string) route('admin.analytics'),
                        'icon' => 'sl.linear.chart-2',
                    ]),
                ]));
        }

        if ($actions = $slots['home.actions'] ?? []) {
            $schema->add(
                Component::make('section', 'home-actions')
                    ->props(['title' => 'admin-home.actions.section'])
                    ->children($actions),
            );
        }

        $feed = $this->coalesceFeed($slots['home.feed'] ?? []);
        $feed = $feed !== null
            ? Component::make('section', 'home-feed')->props(['title' => 'admin-home.feed.section'])->children([$feed])
            : null;

        $extra = [];
        foreach ($slots as $slot => $entries) {
            if ($entries === [] || in_array($slot, self::KNOWN_SLOTS, true)) {
                continue;
            }

            $extra[] = Component::make('section', 'home-slot-' . str_replace('.', '-', $slot))->children($entries);
        }

        // No side column: it would leave a tall empty area beside a short list.
        foreach (array_filter([...$extra, $feed]) as $section) {
            $schema->add($section);
        }

        return $schema;
    }

    /**
     * Cells flagged `empty` are dropped; no cells means no strip, since a row of zeros reads as broken.
     *
     * @param list<Component> $entries
     */
    private function coalesceStatus(array $entries): ?Component
    {
        $cells = [];
        $extras = [];

        foreach ($entries as $entry) {
            $type = $entry->getType();
            $found = $type === 'stat-cell' ? [$entry] : ( $type === 'stat-row' ? $entry->getChildren() : [] );

            if ($found === [] && $type !== 'stat-row') {
                $extras[] = $entry;

                continue;
            }

            foreach ($found as $cell) {
                if (!(bool) $cell->getProp('empty', false)) {
                    $cells[] = $cell;
                }
            }
        }

        if ($cells === [] && $extras === []) {
            return null;
        }

        $children = $cells !== [] ? [Component::make('stat-row', 'home-status-strip')->children($cells)] : [];

        return Component::make('section', 'home-status')
            ->props(['title' => 'admin-home.status.section'])
            ->children(array_merge($children, $extras));
    }

    /**
     * Merges attention rows from core and modules into one queue; non-row contributions stay as siblings below it.
     *
     * @param  list<Component> $entries
     * @return list<Component>
     */
    private function coalesceAttention(array $entries): array
    {
        $rows = [];
        $extras = [];

        foreach ($entries as $entry) {
            $type = $entry->getType();

            if ($type === 'home-attention') {
                foreach ($entry->getChildren() as $child) {
                    $rows[] = $child;
                }

                continue;
            }

            if ($type === 'attention-row') {
                $rows[] = $entry;

                continue;
            }

            $extras[] = $entry;
        }

        if ($rows === []) {
            return $extras;
        }

        return array_merge([Component::make('home-attention', 'home-attention-list')->children($rows)], $extras);
    }

    private function tutorialsComponent(PageContext $ctx): ?Component
    {
        try {
            $user = user()->getCurrentUser();
            $seen = OnboardingState::seen($user);
            if (isset($seen[OnboardingState::TUTORIALS])) {
                return null;
            }

            $shell = app(ShellOnboarding::class);
            $setup = $shell instanceof ShellOnboarding
                ? $shell->setup(static fn(string $cap): bool => $ctx->can($cap), $seen)
                : null;
        } catch (\Throwable) {
            return null;
        }

        if ($setup === null || $setup['next'] === null) {
            return null;
        }

        $media = 'assets/img/admin/onboarding/';
        $cards = array_values(array_filter([
            $ctx->can('sections.theme')
                ? [
                    'key' => 'studio',
                    'href' => (string) url('/?studio=1'),
                    'external' => false,
                    'image' => $media . 'studio',
                    'shader' => 'swirl',
                    'tone' => 'accent',
                ]
                : null,
            [
                'key' => 'servers',
                'href' => Docs::url('start/servers'),
                'external' => true,
                'image' => $media . 'servers',
                'shader' => 'waves',
                'tone' => 'positive',
            ],
            [
                'key' => 'payments',
                'href' => (string) url('admin/payment/gateways'),
                'external' => false,
                'docs' => Docs::url('start/payments'),
                'image' => $media . 'payments',
                'shader' => 'meshGradient',
                'tone' => 'caution',
            ],
        ]));

        return Component::make('home-tutorials', 'home-tutorials')->props([
            'cards' => $cards,
            'guide' => Docs::url('start/first-steps'),
        ]);
    }

    /**
     * @param list<Component> $entries
     */
    private function coalesceFeed(array $entries): ?Component
    {
        $rows = [];
        $extras = [];

        foreach ($entries as $entry) {
            $type = $entry->getType();

            if ($type === 'home-feed') {
                foreach ($entry->getChildren() as $child) {
                    $rows[] = $child;
                }

                continue;
            }

            if ($type === 'feed-row') {
                $rows[] = $entry;

                continue;
            }

            $extras[] = $entry;
        }

        if ($rows === [] && $extras === []) {
            return null;
        }

        if ($rows === []) {
            // Extras without rows stack as a plain block, not inside a feed shell.
            return Component::make('stack', 'home-feed-extras')
                ->props(['direction' => 'vertical', 'gap' => 'md'])
                ->children($extras);
        }

        usort(
            $rows,
            static fn(Component $a, Component $b): int => (int) $b->getProp('ts', 0) <=> (int) $a->getProp('ts', 0),
        );
        $feed = Component::make('home-feed', 'home-feed-list')
            ->props(['moreHref' => count($rows) > 6 ? (string) url('/admin/audit') : ''])
            ->children(array_slice($rows, 0, 6));

        if ($extras === []) {
            return $feed;
        }

        return Component::make('stack', 'home-feed-bundle')
            ->props(['direction' => 'vertical', 'gap' => 'md'])
            ->children(array_merge([$feed], $extras));
    }

    /**
     * Module widgets from #[AdminWidget] land in the same slot keys as core, so they share its sections.
     *
     * @param array<string, list<Component>> $slots
     */
    private function mergeSurfaceWidgets(array &$slots): void
    {
        if (!function_exists('app') || !function_exists('user')) {
            return;
        }

        try {
            $resolved = app(\Flute\Core\Players\HomeSlotResolver::class)->resolve(
                \Flute\Core\Players\Actor::fromUser(user()->getCurrentUser()),
            );
        } catch (\Throwable) {
            return;
        }

        foreach ($resolved as $slot => $widgets) {
            foreach ($widgets as $widget) {
                try {
                    $component = ( $widget->render )();
                } catch (\Throwable) {
                    continue;
                }
                if ($component instanceof Component) {
                    $slots[$slot][] = $component;
                }
            }
        }
    }

    private function actorName(): string
    {
        try {
            if (!function_exists('user')) {
                return '';
            }

            $current = user()->getCurrentUser();

            return trim((string) ( $current->name ?? $current->login ?? '' ));
        } catch (\Throwable) {
            return '';
        }
    }
}
