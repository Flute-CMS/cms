<?php

declare(strict_types = 1);

// Old bookmarks land on the site accounts view.
router()->any('/admin/users', static fn() => response()->redirect((string) url(
    '/admin/players?players-table_filters%5Bsegment%5D=site',
)))->middleware(['can:admin']);
