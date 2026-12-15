<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Shell;

use Flute\Admin\Support\HubTabs;

/**
 * Breadcrumb trail of the top bar: module › nav item › sub-page or record. The active in-page tab is appended client-side, as the server cannot see the URL hash.
 */
final class ShellCrumbs
{
    /** Longer labels are cut by CSS and get the full text as a tooltip. */
    public const TOOLTIP_FROM = 24;

    /**
     * @param iterable<array{key: string, label: string, items: list<array{href?: string, label: string, tabs?: list<mixed>}>}> $groups
     * @param array{label: string, href: string}|null $parent the level before the page, from Page::crumbParent()
     *
     * @return list<array{label: string, href: ?string}> last entry = the current page (never a link)
     */
    public static function trail(
        iterable $groups,
        ?string $path,
        ?string $record,
        ?string $title,
        ?array $parent = null,
    ): array {
        $activeHref = ProductShell::activeHref($groups, $path);
        $trail = [];
        $folded = false;

        foreach ($activeHref === null ? [] : $groups as $group) {
            $items = $group['items'] ?? [];
            foreach ($items as $item) {
                if (( $item['href'] ?? null ) !== $activeHref) {
                    continue;
                }
                $isModule = str_starts_with($group['key'], 'module-');
                // A module with several screens is a level of its own; a one-screen
                // module row is titled by its section, like the nav row.
                if ($isModule && count($items) > 1) {
                    $trail[] = ['label' => __($group['label']), 'href' => $items[0]['href'] ?? null];
                }
                $trail[] = [
                    'label' => $isModule && count($items) === 1 ? __($group['label']) : __($item['label']),
                    'href' => $activeHref,
                ];
                $folded = ( $item['tabs'] ?? [] ) !== [];

                break 2;
            }
        }

        // A row folding a module's tabs leads to the first of them, which still names its tab like the others do.
        $onItem = $trail !== [] && !$folded && self::path($activeHref) === self::path($path);

        // Extensions is one nav row over three tabs: name the tab a page lives
        // under (Extensions › Themes › Standard), except on the row's own list.
        $onExtensions = $trail !== [] && HubTabs::extensionsSection(self::path($activeHref)) !== null;
        $section = $onExtensions ? HubTabs::extensionsSection(self::path($path)) : null;
        if ($section !== null && !$onItem) {
            $trail[] = ['label' => __($section['label']), 'href' => (string) url($section['href'])];
            $onItem = self::path($section['href']) === self::path($path);
        }

        if (!$onItem) {
            if ($parent !== null) {
                $trail[] = ['label' => $parent['label'], 'href' => $parent['href']];
            }
            $previous = $trail === [] ? null : $trail[array_key_last($trail)]['label'];
            $named = $title !== null && $title !== '' ? (string) __($title) : '';
            // A record named like the row above it (a module's own settings) leaves the level to the page title.
            $label = $record !== null && $record !== $previous ? $record : $named;
            if ($label !== '' && $label !== $previous) {
                $trail[] = ['label' => $label, 'href' => null];
            }
        }

        $last = array_key_last($trail);

        // No level links to the page on screen: the back chevron would lead nowhere.
        return array_map(
            static fn(array $crumb, int $i): array => (
                $i === $last || self::address($crumb['href']) === self::address($path)
                    ? ['label' => $crumb['label'], 'href' => null]
                    : $crumb
            ),
            $trail,
            array_keys($trail),
        );
    }

    /** The record's own heading: a wizard opened on the record page names its step, not the record. */
    public static function heading(string $html): ?string
    {
        if (!preg_match('~<h1\b(?![^>]*data-wizard-heading)[^>]*>(.*?)</h1>~is', $html, $m)) {
            return null;
        }
        $text = trim((string) preg_replace(
            '~\s+~u',
            ' ',
            html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5),
        ));

        return $text === '' ? null : $text;
    }

    private static function address(?string $href): string
    {
        return self::path($href) . '?' . (string) parse_url((string) $href, PHP_URL_QUERY);
    }

    private static function path(?string $href): string
    {
        return '/' . trim((string) parse_url((string) $href, PHP_URL_PATH), '/');
    }
}
