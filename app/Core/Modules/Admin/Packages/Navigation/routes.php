<?php

declare(strict_types = 1);

// Old URL kept for bookmarks and module deep links.
router()->any('/admin/navigation', static fn() => response()->redirect('/admin/structure'))->middleware(['can:admin']);
