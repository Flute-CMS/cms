<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Revisions;

use Cycle\Database\DatabaseInterface;

/**
 * Every section page's draft or published document, read straight from `section_pages`; the ORM heap is stale after publish CAS statements.
 */
final class PageDocuments
{
    public const TABLE = 'section_pages';

    /**
     * @param 'draft'|'published' $column
     * @return array<int, array{name: string, doc: array}> page id => its name and document
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator,non-existent-class-like
     */
    public static function of(DatabaseInterface $db, string $column): array
    {
        $out = [];

        foreach ($db->select(['id', 'name', $column])->from(self::TABLE)->orderBy('id')->fetchAll() as $row) {
            $doc = is_array($row) && is_string($row[$column] ?? null) ? json_decode($row[$column], true) : null;

            if (is_array($doc) && is_numeric($row['id'] ?? null)) {
                $out[(int) $row['id']] = ['name' => self::name($row, $doc), 'doc' => $doc];
            }
        }

        return $out;
    }

    /** @mago-ignore analysis:mixed-assignment — documents are untyped JSON, narrowed below */
    private static function name(array $row, array $doc): string
    {
        $title = $doc['meta']['title'] ?? null;

        if (is_string($title) && trim($title) !== '') {
            return trim($title);
        }

        return is_string($row['name'] ?? null) ? $row['name'] : '';
    }
}
