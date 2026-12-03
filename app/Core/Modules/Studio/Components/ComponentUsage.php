<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Site\SiteLayers;

/** Where the site places an authored component: pages and zones (draft or published) and the own blocks of module pages. */
final class ComponentUsage
{
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly SiteLayers $layers,
    ) {
    }

    /**
     * How many pages and zones hold a block of this component, plus one when a module page's own blocks do.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    public function places(string $key): int
    {
        // The LIKE only narrows the rows; the decoded tree decides.
        $needle = '%"component":"' . $key . '"%';
        $found = 0;

        foreach (['section_pages', 'section_zones'] as $table) {
            $rows = $this->db
                ->select(['draft', 'published'])
                ->from($table)
                ->where('draft', 'LIKE', $needle)
                ->orWhere('published', 'LIKE', $needle)
                ->fetchAll();

            foreach ($rows as $row) {
                $draft = json_decode((string) ( $row['draft'] ?? '' ), true);
                $published = json_decode((string) ( $row['published'] ?? '' ), true);
                $found += self::holds($draft, $key) || self::holds($published, $key) ? 1 : 0;
            }
        }

        $inserts = $this->layers->get(InsertStore::LAYER);

        return $found + ( self::holds($inserts['draft'], $key) || self::holds($inserts['published'], $key) ? 1 : 0 );
    }

    /** @mago-expect analysis:mixed-assignment — stored documents are untyped JSON */
    private static function holds(mixed $tree, string $key): bool
    {
        if (!is_array($tree)) {
            return false;
        }

        if (
            ( $tree['type'] ?? null ) === ComponentSection::KEY
            && is_array($tree['settings'] ?? null)
            && ( $tree['settings']['component'] ?? null ) === $key
        ) {
            return true;
        }

        foreach ($tree as $child) {
            if (is_array($child) && self::holds($child, $key)) {
                return true;
            }
        }

        return false;
    }
}
