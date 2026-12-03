<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders\Contracts;

use Flute\Core\Database\Seeders\DemoContext;

/**
 * Sample records of an extension for a development site, run by `php flute demo:seed`.
 * Register with {@see \Flute\Core\Surfaces\Attributes\DemoData}; `order` puts it after the seeders it builds on.
 */
interface DemoDataSeeder
{
    /**
     * Writes realistic records through the extension's own services; a second run adds nothing.
     *
     * @return string one line on what was written, or why nothing was
     */
    public function seed(DemoContext $demo): string;
}
