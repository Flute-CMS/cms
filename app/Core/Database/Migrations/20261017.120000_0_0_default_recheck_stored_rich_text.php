<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use Flute\Core\Modules\Sections\Document\StoredRichText;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/** Rich text is cleaned on write and printed as stored: rows saved before the link-scheme fix are cleaned here. */
class OrmDefaultRecheckStoredRichText extends Migration
{
    protected const DATABASE = 'default';

    private const BATCH = 100;

    public function up(): void
    {
        $registry = app(SectionRegistry::class);

        foreach (['section_pages', 'section_zones'] as $table) {
            $this->recheck($table, $registry);
        }
    }

    public function down(): void
    {
    }

    private function recheck(string $table, SectionRegistry $registry): void
    {
        $db = $this->database();
        $last = 0;

        do {
            $rows = $db
                ->select('id', 'draft', 'published')
                ->from($table)
                ->where('id', '>', $last)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->fetchAll();

            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $changes = [];

                foreach (['draft', 'published'] as $column) {
                    $doc = is_string($row[$column]) ? json_decode($row[$column], true) : null;
                    if (!is_array($doc)) {
                        continue;
                    }

                    $clean = StoredRichText::recheck($doc, $registry);
                    if ($clean !== $doc) {
                        $changes[$column] = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }

                if ($changes !== []) {
                    $db->update($table, $changes, ['id' => $last])->run();
                }
            }
        } while (count($rows) === self::BATCH);
    }
}
