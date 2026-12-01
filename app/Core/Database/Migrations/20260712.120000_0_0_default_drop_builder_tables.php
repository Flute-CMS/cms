<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * PR-2 (Sections pivot) — DROP the entire builder table set.
 *
 * The builder module, its 25 entities and its 22 create/alter migrations are
 * removed from the codebase in the same commit range. This hand-written
 * teardown drops every `builder_*` table (25 backed by former entities) plus
 * the 4 archived `legacy_builder_*` v1 tables left behind by
 * `rename_legacy_builder_tables`.
 *
 * Idempotency: every drop is guarded by `hasTable()` (prefix-aware). Public
 * installations NEVER had these tables, so on a clean DB this migration is a
 * pure no-op and safe to re-run.
 *
 * FK order: tables are listed dependents-first (revisions/overrides/usages/
 * scheduled → their parents) so MySQL never refuses to drop a table still
 * referenced by a surviving child. Verified against
 * information_schema.KEY_COLUMN_USAGE on dev — no table OUTSIDE this set
 * references any builder table.
 *
 * down(): intentionally a no-op — a demolition is not reversible without the
 * removed schema; recovery is via DB backup, not this migration.
 */
class OrmDefaultDropBuilderTables extends Migration
{
    protected const DATABASE = 'default';

    /**
     * Unprefixed table names in FK-safe drop order (children before parents).
     * ponytail: explicit list, not `SHOW TABLES` — mirrors the rename migration's
     * rule that the drop set is enumerated at plan time, not discovered at apply time.
     */
    private const TABLES = [
        // dependents (outgoing FK) — drop first
        'builder_page_part_override_revisions', // -> builder_page_part_overrides
        'builder_scheduled_publish',            // -> builder_page_revisions
        'builder_page_part_overrides',          // -> builder_pages
        'builder_page_revisions',               // -> builder_pages
        'builder_slug_histories',               // -> builder_pages
        'builder_asset_usages',                 // -> builder_assets
        'builder_layout_revisions',             // -> builder_layouts
        'builder_pattern_revisions',            // -> builder_patterns
        'builder_symbol_revisions',             // -> builder_symbols
        'builder_template_part_revisions',      // -> builder_template_parts
        'builder_theme_revisions',              // -> builder_themes
        // parents / independent
        'builder_pages',
        'builder_assets',
        'builder_layouts',
        'builder_patterns',
        'builder_symbols',
        'builder_template_parts',
        'builder_themes',
        'builder_classes',
        'builder_op_logs',
        'builder_empty_state_dismissals',
        'builder_form_definitions',
        'builder_form_submissions',
        'builder_published_artifacts',
        'builder_usage_edges',
        // archived v1 tables (no entities, no FKs)
        'legacy_builder_templates',
        'legacy_builder_module_configs',
        'legacy_builder_module_slots',
        'legacy_builder_module_themeables',
    ];

    public function up(): void
    {
        $database = $this->database();

        foreach (self::TABLES as $table) {
            if ($database->hasTable($table)) {
                $this->table($table)->drop();
            }
        }
    }

    public function down(): void
    {
        // No-op: builder demolition is not reversible. Restore from backup.
    }
}
