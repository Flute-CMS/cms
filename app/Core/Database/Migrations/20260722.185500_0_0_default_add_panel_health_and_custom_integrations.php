<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Panel-connection health tracking + admin-defined custom integrations.
 *
 * - `panel_connections` gains last_status / last_checked_at / last_error so the
 *   admin can surface a broken connection in red (on the connection card and on
 *   every server that uses it), instead of only learning on a manual test.
 * - `custom_integrations` stores admin-created integration entries (name, link,
 *   icon) that appear in the overview even before any DatabaseConnection exists.
 *
 * Idempotent: dev schema auto-sync may have added these from the entity
 * attributes already; each column/table is created only when missing.
 */
class OrmDefaultAddPanelHealthAndCustomIntegrations extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $panels = $this->database()->table('panel_connections');
        $blueprint = $this->table('panel_connections');
        $touched = false;

        if (!$panels->hasColumn('last_status')) {
            $blueprint->addColumn('last_status', 'string', ['nullable' => true, 'defaultValue' => null]);
            $touched = true;
        }
        if (!$panels->hasColumn('last_checked_at')) {
            $blueprint->addColumn('last_checked_at', 'datetime', ['nullable' => true, 'defaultValue' => null]);
            $touched = true;
        }
        if (!$panels->hasColumn('last_error')) {
            $blueprint->addColumn('last_error', 'text', ['nullable' => true, 'defaultValue' => null]);
            $touched = true;
        }
        if ($touched) {
            $blueprint->update();
        }

        if (!$this->database()->hasTable('custom_integrations')) {
            $this->table('custom_integrations')
                ->addColumn('id', 'primary')
                ->addColumn('integration_key', 'string', ['nullable' => false])
                ->addColumn('label', 'string', ['nullable' => false])
                ->addColumn('url', 'string', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('icon', 'string', ['nullable' => true, 'defaultValue' => null])
                ->addColumn('created_at', 'datetime', ['nullable' => false, 'defaultValue' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['integration_key'], ['name' => 'custom_integrations_key_unique', 'unique' => true])
                ->setPrimaryKeys(['id'])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->database()->hasTable('custom_integrations')) {
            $this->table('custom_integrations')->drop();
        }

        $panels = $this->database()->table('panel_connections');
        $blueprint = $this->table('panel_connections');
        $touched = false;

        foreach (['last_error', 'last_checked_at', 'last_status'] as $column) {
            if ($panels->hasColumn($column)) {
                $blueprint->dropColumn($column);
                $touched = true;
            }
        }
        if ($touched) {
            $blueprint->update();
        }
    }
}
