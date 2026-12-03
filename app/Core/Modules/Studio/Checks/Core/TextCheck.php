<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks\Core;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\PublishCheck;

/**
 * Words that are missing: an empty heading, a button without a label or
 * without a link (a link field `x_url`/`href` and its label `x_label`/`label`
 * on the same level), a page without a title or a search description.
 */
final class TextCheck implements PublishCheck
{
    public const HEADING = 'ui.heading';

    public function key(): string
    {
        return 'text';
    }

    public function run(CheckContext $context): array
    {
        $issues = [];

        foreach ($context->pages as $page) {
            $meta = is_array($page['doc']['meta'] ?? null) ? $page['doc']['meta'] : [];

            if (self::blank($meta['title'] ?? null)) {
                $issues[] = new CheckIssue(
                    CheckIssue::WARNING,
                    'studio-versions.check.page_title',
                    [
                        'page' => $page['name'],
                    ],
                    $page['id'],
                );
            }

            if (self::blank(is_array($meta['seo'] ?? null) ? $meta['seo']['description'] ?? null : null)) {
                $issues[] = new CheckIssue(
                    CheckIssue::NOTICE,
                    'studio-versions.check.page_description',
                    [
                        'page' => $page['name'],
                    ],
                    $page['id'],
                );
            }
        }

        foreach ($context->fields() as $hit) {
            $key = $hit['field']->key();

            if ($hit['type'] === self::HEADING && $key === 'text' && self::blank($hit['value'])) {
                $issues[] = new CheckIssue(
                    CheckIssue::WARNING,
                    'studio-versions.check.heading_empty',
                    [],
                    $hit['page'],
                    $hit['block'],
                );
            }

            $label = $hit['field']->type() === Field::LINK ? self::labelOf($key) : '';

            if ($label === '' || !isset($hit['schema'][$label])) {
                continue;
            }

            $text = $hit['level'][$label] ?? null; // @mago-expect analysis:mixed-assignment — stored settings are untyped JSON
            $message = match (true) {
                !self::blank($hit['value']) && self::blank($text) => 'studio-versions.check.button_no_label',
                self::blank($hit['value']) && !self::blank($text) => 'studio-versions.check.button_no_link',
                default => '',
            };

            if ($message !== '') {
                $issues[] = new CheckIssue(
                    CheckIssue::WARNING,
                    $message,
                    [
                        'label' => is_string($text) ? $text : '',
                    ],
                    $hit['page'],
                    $hit['block'],
                );
            }
        }

        return $issues;
    }

    /** `href` → `label`, `cta_url` → `cta_label`; '' when the field is not a button's link. */
    public static function labelOf(string $key): string
    {
        if ($key === 'href' || $key === 'url') {
            return 'label';
        }

        $m = [];

        return preg_match('/^(.+)_(url|href)$/', $key, $m) === 1 ? $m[1] . '_label' : '';
    }

    private static function blank(mixed $value): bool
    {
        return !is_string($value) || trim(strip_tags($value)) === '';
    }
}
