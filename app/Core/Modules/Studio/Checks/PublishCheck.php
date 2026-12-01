<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

/**
 * A check the publish dialog runs over the draft before it goes live. It only
 * warns: publishing is never blocked. Register one from a module provider's
 * boot(): `app(PublishChecks::class)->add(new MyCheck())`.
 */
interface PublishCheck
{
    /** Unique, e.g. `links` or `example.prices`; names the check in fix requests. */
    public function key(): string;

    /** @return list<CheckIssue> */
    public function run(CheckContext $context): array;
}
