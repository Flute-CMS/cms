<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LayerJournalTest extends IntegrationTestCase
{
    public function test_undo_history_survives_a_cache_clear(): void
    {
        $this->bootApp('/');
        $db = app(DatabaseInterface::class);
        $layer = 'page.e2e-journal-' . bin2hex(random_bytes(4));

        try {
            app(LayerJournal::class)->remember($layer, 1, ['sections' => [['type' => 'hero']]]);
            app(LayerJournal::class)->remember($layer, 2, ['sections' => []]);

            cache()->clear();

            // The container's instance memoizes in-process; a new one reads only what was stored.
            $later = new LayerJournal(true, $db);

            self::assertSame(['sections' => [['type' => 'hero']]], $later->recall($layer, 1));
            self::assertSame(['sections' => []], $later->recall($layer, 2));
        } finally {
            $db->delete(LayerJournal::TABLE, ['layer' => $layer])->run();
        }
    }
}
