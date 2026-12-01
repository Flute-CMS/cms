<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks\Core;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\PublishCheck;

/**
 * Internal links that lead nowhere: link fields and links inside rich text.
 * External addresses, anchors, mail/phone and the admin are not followed —
 * only paths on this site are asked of the router (CheckContext::leadsSomewhere).
 */
final class LinksCheck implements PublishCheck
{
    public function key(): string
    {
        return 'links';
    }

    public function run(CheckContext $context): array
    {
        $issues = [];
        $seen = [];

        foreach ($context->fields() as $hit) {
            foreach (self::urls($hit['field'], $hit['value']) as $url) {
                $path = self::internal($url);
                $key = $hit['page'] . '|' . $hit['block'] . '|' . ( $path ?? '' );

                if ($path === null || isset($seen[$key]) || $context->leadsSomewhere($path)) {
                    continue;
                }

                $seen[$key] = true;
                $issues[] = new CheckIssue(
                    CheckIssue::ERROR,
                    'studio-versions.check.link_broken',
                    ['url' => $url],
                    $hit['page'],
                    $hit['block'],
                );
            }
        }

        return $issues;
    }

    /** The path part of a link to this site; null for anything that is not one. */
    public static function internal(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($path === '' || $path === '/admin' || str_starts_with($path, '/admin/')) {
            return null;
        }

        return $path;
    }

    /** @return list<string> */
    private static function urls(Field $field, mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        if ($field->type() === Field::LINK) {
            return [$value];
        }

        if ($field->type() !== Field::RICHTEXT) {
            return [];
        }

        $found = [];
        preg_match_all('/href\s*=\s*["\']([^"\']*)["\']/i', $value, $found);

        return array_values(array_map(static fn(string $href): string => html_entity_decode($href), $found[1]));
    }
}
