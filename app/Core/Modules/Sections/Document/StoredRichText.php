<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\RichTextSanitizer;

final class StoredRichText
{
    /**
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    public static function recheck(array $doc, SectionRegistry $registry): array
    {
        $texts = array_filter(
            DocumentTranslations::texts($doc, $registry),
            static fn(array $row): bool => $row['format'] === 'html',
        );
        $fixes = [];

        foreach ($texts as $key => $row) {
            $clean = RichTextSanitizer::sanitize($row['text']);
            if ($clean !== $row['text']) {
                [$node, $path] = DocumentTranslations::split((string) $key);
                $fixes[$node][$path] = $clean;
            }
        }

        if ($fixes !== [] && is_array($doc['sections'] ?? null)) {
            $doc['sections'] = self::apply($doc['sections'], $fixes);
        }

        $overlay = is_array($doc[DocumentTranslations::KEY] ?? null) ? $doc[DocumentTranslations::KEY] : [];

        foreach ($overlay as $locale => $entries) {
            foreach (is_array($entries) ? $entries : [] as $key => $entry) {
                if (isset($texts[$key]) && is_array($entry) && is_string($entry['t'] ?? null)) {
                    $doc[DocumentTranslations::KEY][$locale][$key]['t'] = RichTextSanitizer::sanitize($entry['t']);
                }
            }
        }

        return $doc;
    }

    /**
     * @param array<string, array<string, string>> $fixes
     *
     * @mago-ignore analysis:mixed-assignment — untyped document JSON, narrowed where read
     */
    private static function apply(array $nodes, array $fixes): array
    {
        foreach ($nodes as $i => $node) {
            if (!is_array($node)) {
                continue;
            }

            foreach ($fixes[(string) ( $node['id'] ?? '' )] ?? [] as $path => $clean) {
                if (is_array($node['settings'] ?? null)) {
                    $node['settings'] = DocumentTranslations::set($node['settings'], $path, $clean);
                }
            }

            if (is_array($node[TreePath::CHILDREN] ?? null)) {
                $node[TreePath::CHILDREN] = self::apply($node[TreePath::CHILDREN], $fixes);
            }

            $nodes[$i] = $node;
        }

        return $nodes;
    }
}
