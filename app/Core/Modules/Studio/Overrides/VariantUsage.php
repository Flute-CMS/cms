<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides;

use Cycle\Database\DatabaseInterface;

/** Pages and zones whose draft or published document places a block in a forked variant. */
class VariantUsage
{
    public function __construct(
        private readonly DatabaseInterface $db,
    ) {
    }

    /**
     * @return list<string>
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    public function pages(string $type, string $variant): array
    {
        // The LIKE only narrows the rows; the decoded tree decides.
        $needle = '%"variant":"' . $variant . '"%';
        $out = [];

        foreach (['section_pages' => 'name', 'section_zones' => 'key'] as $table => $label) {
            $rows = $this->db
                ->select([$label, 'draft', 'published'])
                ->from($table)
                ->where('draft', 'LIKE', $needle)
                ->orWhere('published', 'LIKE', $needle)
                ->fetchAll();

            foreach ($rows as $row) {
                foreach (['draft', 'published'] as $column) {
                    $doc = json_decode((string) ( $row[$column] ?? '' ), true);

                    if (is_array($doc) && self::uses($doc['sections'] ?? [], $type, $variant)) {
                        $out[] = (string) $row[$label];
                        break;
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * What a look of the whole type changes: its blocks in the drafts (the published document where a page
     * has no draft of its own) and the pages and zones that place them.
     *
     * @return array{blocks: int, pages: list<string>}
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    public function blocks(string $type): array
    {
        $needle = '%"type":"' . $type . '"%';
        $blocks = 0;
        $pages = [];

        foreach (['section_pages' => 'name', 'section_zones' => 'key'] as $table => $label) {
            $rows = $this->db
                ->select([$label, 'draft', 'published'])
                ->from($table)
                ->where('draft', 'LIKE', $needle)
                ->orWhere('published', 'LIKE', $needle)
                ->fetchAll();

            foreach ($rows as $row) {
                $draft = json_decode((string) ( $row['draft'] ?? '' ), true);
                $doc = is_array($draft) && $draft !== []
                    ? $draft
                    : json_decode((string) ( $row['published'] ?? '' ), true);
                $found = is_array($doc) ? self::count($doc['sections'] ?? [], $type) : 0;

                if ($found > 0) {
                    $blocks += $found;
                    $pages[] = (string) $row[$label];
                }
            }
        }

        return ['blocks' => $blocks, 'pages' => array_values(array_unique($pages))];
    }

    private static function count(mixed $nodes, string $type): int
    {
        $found = 0;

        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (is_array($node)) {
                $found += ( ( $node['type'] ?? null ) === $type ? 1 : 0 ) + self::count($node['children'] ?? [], $type);
            }
        }

        return $found;
    }

    private static function uses(mixed $nodes, string $type, string $variant): bool
    {
        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (!is_array($node)) {
                continue;
            }

            if (( $node['type'] ?? null ) === $type && ( $node['variant'] ?? null ) === $variant) {
                return true;
            }

            if (self::uses($node['children'] ?? [], $type, $variant)) {
                return true;
            }
        }

        return false;
    }
}
