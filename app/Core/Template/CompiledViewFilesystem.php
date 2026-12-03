<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

/**
 * The Blade app's disk. A compiled view is published by `Filesystem::replace` — tempnam beside the
 * target, then rename — so a request never includes a half-written file. Nothing in that rename
 * refreshes OPcache, and the compiler publishes over a path it may already hold, so the drop rides
 * with the publication: without it a validate_timestamps=0 host would keep executing the previously
 * compiled view until a reload, timestamps or not when the recompile lands within the same mtime
 * second.
 */
final class CompiledViewFilesystem extends \Illuminate\Filesystem\Filesystem
{
    public function replace($path, $content, $mode = null)
    {
        parent::replace($path, $content, $mode);

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate((string) $path, true);
        }
    }
}
