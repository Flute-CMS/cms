<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

use Flute\Admin\UI\Schema\Component;

/**
 * Header actions of a product page: a quiet menu, at most one secondary, then the one primary.
 */
final class ProductHeader
{
    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $more  "…" menu items (x-admin::more-menu shape)
     * @param array<string, mixed>|null  $secondary same shape as {@see ProductActions::primary()}
     * @return list<Component>
     */
    public static function buttons(string $prefix, array $row, array $more = [], ?array $secondary = null): array
    {
        if (( $row['marketUrl'] ?? '' ) !== '') {
            $more[] = [
                'label' => 'admin-marketplace.actions.view_on_marketplace',
                'icon' => 'sl.linear.square-arrow-right-up',
                'href' => (string) $row['marketUrl'],
                'external' => true,
            ];
        }

        $buttons = [];

        if ($more !== []) {
            $buttons[] = Component::make('raw', $prefix . '-more')->props([
                'html' => (string) view('admin::ui.more-menu', ['items' => $more])->render(),
            ]);
        }

        if ($secondary !== null) {
            $buttons[] = self::button($prefix . '-secondary', $secondary, 'secondary');
        }

        $primary = ProductActions::primary($row);
        if ($primary !== null) {
            $buttons[] = self::button($prefix . '-primary', $primary, 'primary');
        }

        return $buttons;
    }

    /**
     * Page-header status chip of a catalogue row (none while not on the site).
     *
     * @param array<string, mixed> $row
     * @return array{label: string, tone: string}|null
     */
    public static function status(array $row): ?array
    {
        $state = (string) ( $row['state'] ?? 'available' );

        return (
            $state === 'available'
                ? null
                : [
                    'label' => 'admin-marketplace.state.' . $state,
                    'tone' => match ($state) {
                        'active' => 'success',
                        'update', 'incompatible', 'rebuild', 'unlicensed' => 'warning',
                        'failed' => 'danger',
                        default => 'muted',
                    },
                ]
        );
    }

    /** @param array<string, mixed> $cta */
    public static function button(string $id, array $cta, string $variant): Component
    {
        if (!empty($cta['busy'])) {
            return Component::make('raw', $id)->props([
                'html' => (string) view('admin-marketplace::partials.cta', [
                    'cta' => $cta,
                    'variant' => $variant,
                ])->render(),
            ]);
        }

        $props = ['label' => $cta['label'], 'icon' => $cta['icon'], 'variant' => $variant];

        if (!empty($cta['href'])) {
            $props['href'] = $cta['href'];
            if (!empty($cta['external'])) {
                $props['target'] = '_blank';
            }
        } else {
            $props['action'] = $cta['action'];
            $props['rowId'] = $cta['rowId'];
            $props['confirm'] = $cta['confirm'] ?? null;
            $props['confirmTone'] = $cta['confirmTone'] ?? null;
        }

        return Component::make('button', $id)->props($props);
    }
}
