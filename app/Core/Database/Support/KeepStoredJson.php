<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Schema\GeneratorInterface;
use Cycle\Schema\Registry;

/**
 * MariaDB stores a json column as longtext and reports it so, which made every diff alter the same columns again.
 * Such a column is declared the way the database holds it; any other change of it still reaches the migration.
 * Must run right before GenerateMigrations.
 */
final class KeepStoredJson implements GeneratorInterface // @mago-expect analysis:non-existent-class-like — mago does not index vendor/cycle
{
    public function run(Registry $registry): Registry
    {
        foreach ($registry as $entity) {
            if (!$registry->hasTable($entity)) {
                continue;
            }
            foreach ($registry->getTableSchema($entity)->getComparator()->alteredColumns() as [$declared, $stored]) {
                if ($declared->getInternalType() === 'json' && $stored->getInternalType() === 'longtext') {
                    $declared->type('longText');
                }
            }
        }

        return $registry;
    }
}
