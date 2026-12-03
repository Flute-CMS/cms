<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Schema\GeneratorInterface;
use Cycle\Schema\Registry;

/**
 * Works around a Cycle bug: a BelongsTo whose target name has several camel-case segments emits a duplicate orphan column.
 * The orphan column stays NOT NULL with no default and breaks INSERTs; this drops it.
 *
 * Runs after RenderRelations / ForeignKeys and before GenerateMigrations. It scans every source table and drops
 * columns / FKs / indexes whose name is not in the entity's ORM Fields collection.
 */
final class StripOrphanRelationColumns implements GeneratorInterface
{
    public function run(Registry $registry): Registry
    {
        foreach ($registry as $entity) {
            if (!$registry->hasTable($entity)) {
                continue;
            }

            $table = $registry->getTableSchema($entity);

            $allowed = [];
            foreach ($entity->getFields() as $field) {
                $allowed[$field->getColumn()] = true;
            }

            $current = $table->getColumns();
            foreach ($current as $column) {
                $name = $column->getName();
                if (isset($allowed[$name])) {
                    continue;
                }

                try {
                    foreach ($table->getForeignKeys() as $fk) {
                        if (in_array($name, $fk->getColumns(), true)) {
                            $table->dropForeignKey($fk->getColumns());
                        }
                    }
                    foreach ($table->getIndexes() as $idx) {
                        if (in_array($name, $idx->getColumns(), true)) {
                            $table->dropIndex($idx->getColumns());
                        }
                    }
                    $table->dropColumn($name);
                } catch (\Throwable $e) {
                    if (function_exists('logs')) {
                        logs()->warning(
                            "StripOrphanRelationColumns: failed to drop {$name} from {$table->getName()}: "
                                . $e->getMessage(),
                        );
                    }
                }
            }
        }

        return $registry;
    }
}
