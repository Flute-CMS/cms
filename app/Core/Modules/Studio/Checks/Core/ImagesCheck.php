<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks\Core;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\PublishCheck;

/**
 * Images: an empty description where the block has an `alt` field, a file
 * over 500 KB, and pixels far wider than any layout shows (2560 = the widest
 * content at 2x). Only files of this site are measured; a block without an
 * alt field decides its own alt (e.g. from its title).
 */
final class ImagesCheck implements PublishCheck
{
    public const MAX_BYTES = 512000;

    public const MAX_WIDTH = 2560;

    public function key(): string
    {
        return 'images';
    }

    public function run(CheckContext $context): array
    {
        $issues = [];

        foreach ($context->fields() as $hit) {
            $url = $hit['value']; // @mago-expect analysis:mixed-assignment — stored settings are untyped JSON

            if ($hit['field']->type() !== Field::IMAGE || !is_string($url) || trim($url) === '') {
                continue;
            }

            $alt = $hit['level']['alt'] ?? null; // @mago-expect analysis:mixed-assignment — stored settings are untyped JSON

            if (isset($hit['schema']['alt']) && trim(is_string($alt) ? $alt : '') === '') {
                $issues[] = new CheckIssue(
                    CheckIssue::WARNING,
                    'studio-versions.check.image_alt',
                    [
                        'file' => basename($url),
                    ],
                    $hit['page'],
                    $hit['block'],
                );
            }

            array_push($issues, ...self::weight($context->file($url), $url, $hit['page'], $hit['block']));
        }

        return $issues;
    }

    /** @return list<CheckIssue> */
    private static function weight(?string $file, string $url, int $page, string $block): array
    {
        if ($file === null || !is_file($file)) {
            return [];
        }

        $issues = [];
        $bytes = (int) filesize($file);

        if ($bytes > self::MAX_BYTES) {
            $issues[] = new CheckIssue(
                CheckIssue::WARNING,
                'studio-versions.check.image_heavy',
                [
                    'file' => basename($url),
                    'kb' => (int) round($bytes / 1024),
                ],
                $page,
                $block,
            );
        }

        $size = @getimagesize($file);

        if (is_array($size) && $size[0] > self::MAX_WIDTH) {
            $issues[] = new CheckIssue(
                CheckIssue::NOTICE,
                'studio-versions.check.image_wide',
                [
                    'file' => basename($url),
                    'width' => $size[0],
                ],
                $page,
                $block,
            );
        }

        return $issues;
    }
}
