<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Menu;

/** Internal menu tree → what a plugin receives, degraded to what its renderer can draw. */
final class MenuRenderer
{
    /**
     * Every item leaves with `label` + `label_short` (≤ 32 chars, price suffix
     * included) so text-only renderers need nothing else; richer fields are
     * dropped when the renderer did not declare them.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    public function node(array $node, MenuContext $context): array
    {
        $label = (string) ( $node['label'] ?? $node['title'] ?? $node['text'] ?? '' );
        $out = ['id' => (string) $node['id'], 'type' => (string) $node['type'], 'label' => $label];

        if (is_string($node['icon'] ?? null)) {
            $out['icon'] = $node['icon'];
        }
        if (is_string($node['icons'][$context->game] ?? null)) {
            $out['icon_game'] = $node['icons'][$context->game];
        }

        $out = match ($node['type']) {
            'page' => $this->page($node, $out, $context),
            'button' => $this->button($node, $out),
            'toggle' => $out + ['value' => (bool) ( $node['value'] ?? false )],
            default => $out,
        };

        $suffix = isset($out['price_label']) ? ' [' . $out['price_label'] . ']' : '';
        $out['label_short'] = $node['type'] === 'info'
            ? $label
            : self::shorten($label, $context->titleLimit() - mb_strlen($suffix)) . $suffix;

        return $out;
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $out
     * @return array<string, mixed>
     */
    private function page(array $node, array $out, MenuContext $context): array
    {
        $items = array_map(fn(array $child): array => $this->node($child, $context), (array) ( $node['items'] ?? [] ));

        if (is_string($node['image'] ?? null) && $context->can('images')) {
            $out['image'] = $node['image'];
        }

        $description = is_string($node['description'] ?? null) ? $node['description'] : '';
        if ($description !== '') {
            $text = $context->can('html') ? $description : trim(strip_tags($description));
            if ($context->can('descriptions')) {
                $out['description'] = $text;
            } else {
                array_unshift($items, $this->node([
                    'id' => $out['id'] . '.description',
                    'type' => 'info',
                    'label' => $text,
                ], $context));
            }
        }

        return $out + ['items' => $items];
    }

    /**
     * Only the action type (and what the renderer must show) leaves the site.
     *
     * @param array<string, mixed> $node
     * @param array<string, mixed> $out
     * @return array<string, mixed>
     */
    private function button(array $node, array $out): array
    {
        $action = (array) ( $node['action'] ?? [] );
        $type = (string) ( $action['type'] ?? 'custom' );

        if (is_array($node['price'] ?? null) && is_numeric($node['price']['amount'] ?? null)) {
            $currency = (string) ( $node['price']['currency'] ?? config('lk.currency_view', '') );
            $amount = round((float) $node['price']['amount'], 2);
            $out['price'] = ['amount' => $amount, 'currency' => $currency];
            $out['price_label'] = (string) (
                $node['price_label'] ?? trim(
                    rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') . ' ' . $currency,
                )
            );
        }

        $out['disabled'] = !empty($node['disabled']);
        if ($out['disabled']) {
            $out['reason'] = (string) ( $node['reason'] ?? '' );
        }

        $out['action'] = match ($type) {
            'confirm' => ['type' => $type, 'text' => (string) ( $action['text'] ?? '' )],
            'open_url' => ['type' => $type, 'mode' => ( $action['mode'] ?? 'hint' ) === 'qr' ? 'qr' : 'hint'],
            default => ['type' => $type],
        };

        return $out;
    }

    private static function shorten(string $text, int $max): string
    {
        $max = max(4, $max);

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)) . '…';
    }
}
