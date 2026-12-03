<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell\Blocks;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Studio\Shell\ShellBlock;
use Illuminate\Support\Facades\View;

/** Side layout's bar: "up" link + the page's breadcrumbs (or its title). */
final class ShellCrumbs extends ShellBlock
{
    protected static function name(): string
    {
        return 'crumbs';
    }

    protected static function icon(): string
    {
        return 'sl.linear.alt-arrow-right';
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(optional: ['id', 'data-tooltip']);
    }

    public static function model(array $settings, array $data): array
    {
        $crumbs = array_values(breadcrumb()->all());
        $last = count($crumbs) - 1;
        $rows = [];

        foreach ($crumbs as $i => $crumb) {
            $rows[] = [
                'title' => (string) $crumb['title'],
                'url' => (string) ( $crumb['url'] ?: '#' ),
                'first' => $i === 0 ? '1' : '',
                'link' => $crumb['url'] && $i < $last ? '1' : '',
            ];
        }

        $title = '';

        if ($crumbs === []) {
            $pageTitle = page()->getCurrentPage()?->title;
            $title = !empty($pageTitle)
                ? (string) transValue($pageTitle)
                : ( View::hasSection('title') ? trim(View::yieldContent('title')) : '' );
        }

        return [
            'label' => __('studio-shell.blocks.crumbs.label'),
            'home' => trim(request()->getPathInfo(), '/') === '' ? '1' : '',
            // "Up", not history.back(): the parent crumb when there is one, otherwise home.
            'up_url' => $last > 0 ? (string) ( $crumbs[$last - 1]['url'] ?: url('/') ) : (string) url('/'),
            'back_label' => __('def.back'),
            'crumbs' => $rows,
            'has_crumbs' => $rows === [] ? '' : '1',
            'title' => $title,
        ];
    }
}
