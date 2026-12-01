<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Listeners;

use Flute\Admin\Packages\Modules\Pages\ModuleViewPage;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/**
 * Installed modules in ⌘K by the name the list shows, the description or the key: lands on the module page.
 */
class ModuleSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        $term = trim($event->getValue());

        if (!$event->wants('modules') || mb_strlen($term, 'UTF-8') < 2 || !user()->can('admin.boss')) {
            return;
        }

        $needle = mb_strtolower($term);
        $found = 0;
        foreach (app(ModuleManager::class)->getModules()->all() as $module) {
            if (!$module instanceof ModuleInformation || $module->status === ModuleManager::NOTINSTALLED) {
                continue;
            }

            $title = $module->title();
            $haystack = mb_strtolower($title . ' ' . $module->key . ' ' . __($module->description));
            if (!str_contains($haystack, $needle)) {
                continue;
            }

            $event->add(
                (new AdminSearchResult(
                    $title,
                    ModuleViewPage::url($module->key),
                    'sl.linear.widget',
                    __('search.category_modules'),
                    max(SearchMatch::score($term, $title, $module->key), 35),
                ))
                    ->setGroup('modules')
                    ->setSubtitle(trim($module->key . ' · ' . ( $module->installedVersion ?? '' ), ' ·'))
                    ->setHint(__(
                        'search.meta.module_' . ( $module->status === ModuleManager::ACTIVE ? 'active' : 'inactive' ),
                    )),
            );

            if (++$found === 5) {
                break;
            }
        }
    }
}
