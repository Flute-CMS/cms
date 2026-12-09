<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Listeners;

use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * Indexes settings for the admin palette. Results deep-link via #<sectionId> (tab) or #<sectionId>~<input> (field).
 */
class SettingsSearchListener
{
    private const MAX_FIELDS_PER_SECTION = 4;

    public static function handle(AdminSearchEvent $event): void
    {
        $term = trim($event->getValue());

        if (!$event->wants('settings') || mb_strlen($term, 'UTF-8') < 2) {
            return;
        }

        $ctx = AdminUI::context();
        // The registry is costly to build: skip it for an admin with no settings at all.
        if (
            !$ctx->can('admin.system')
            && app(SurfaceRegistry::class)->providers(SurfaceKeys::ADMIN_SETTINGS, $ctx->can(...)) === []
        ) {
            return;
        }

        $registry = app(SettingsRegistry::class);
        $category = __('search.category_settings');

        foreach ($registry->sections() as $section) {
            if (
                $registry->definitionsFor($section->id) === []
                || !SettingsPage::canEditSection($ctx, $section->id, $registry)
            ) {
                continue;
            }

            $moved = SettingsPage::ELSEWHERE[$section->id] ?? null;
            $target = SettingsPlacement::urlFor($section);
            $sectionLabel = (string) __($section->label);
            $icon = $section->icon !== '' ? $section->icon : 'sl.linear.settings';
            $description = $section->description !== '' ? (string) __($section->description) : '';

            $score = max(SearchMatch::score($term, $sectionLabel), SearchMatch::score($term, $description) - 30);
            if ($score > 0) {
                $event->add(
                    (new AdminSearchResult($sectionLabel, $target, $icon, $category, $score))
                        ->setGroup('settings')
                        ->setSubtitle(__('admin.shell.nav.site_settings')),
                );
            }

            $fields = [];
            foreach ($registry->definitionsFor($section->id) as $definition) {
                if ($definition->label === '') {
                    continue;
                }

                $label = (string) __($definition->label);
                // The field outranks its section a little: "smtp" wants the SMTP field.
                $fieldScore = max(
                    SearchMatch::score($term, $label),
                    SearchMatch::score($term, str_replace(['.', '_'], ' ', $definition->key)) - 10,
                );

                if ($fieldScore > 0) {
                    $fields[] = [$fieldScore, $label, $definition->inputBaseName()];
                }
            }

            usort($fields, static fn(array $a, array $b): int => $b[0] <=> $a[0]);

            foreach (array_slice($fields, 0, self::MAX_FIELDS_PER_SECTION) as [$fieldScore, $label, $input]) {
                $event->add(
                    (new AdminSearchResult(
                        $label,
                        $moved !== null ? $target : SettingsPlacement::urlFor($section, $input),
                        $icon,
                        $category,
                        $fieldScore + 2,
                    ))
                        ->setGroup('settings')
                        ->setSubtitle(__('admin.shell.nav.site_settings') . ' · ' . $sectionLabel),
                );
            }
        }
    }
}
