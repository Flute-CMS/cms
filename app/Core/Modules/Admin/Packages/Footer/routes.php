<?php

declare(strict_types = 1);

// Footer items and footer socials are zones of the site-structure editor now;
// the old URL redirects so existing links keep working.
router()->any('/admin/footer', static fn() => response()->redirect('/admin/structure/footer'))->middleware([
    'can:admin',
]);
