<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns {
    // A web request: the refresh is queued for after the answer.
    function is_cli(): bool
    {
        return false;
    }
}

namespace Flute\Tests\Unit\Core\Database {
    use Flute\Core\Cache\SWRQueue;
    use Flute\Core\Database\Concerns\HandlesSchemaRefresh;
    use Flute\Tests\Support\FluteTestCase;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;

    final class SchemaRefreshDeferredTest extends FluteTestCase
    {
        /** Two module actions in one request: the second one's cache flush empties the queue the first refresh waited in. */
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function test_a_refresh_dropped_by_a_later_flush_is_queued_again(): void
        {
            $schema = new class {
                use HandlesSchemaRefresh;

                private static bool $schemaRefreshQueued = false;

                /** @var array<string, true> */
                private static array $schemaRefreshExtraModules = [];

                /** @var list<list<string>> */
                public array $refreshed = [];

                public function forceRefreshSchema(array $extraModules = []): void
                {
                    $this->refreshed[] = $extraModules;
                }
            };

            $schema->forceRefreshSchemaDeferred(['First']);
            SWRQueue::flush();
            $schema->forceRefreshSchemaDeferred(['Second']);
            SWRQueue::run();

            self::assertSame([['First', 'Second']], $schema->refreshed);
        }
    }
}
