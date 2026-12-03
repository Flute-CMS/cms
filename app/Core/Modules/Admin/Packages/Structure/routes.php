<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Structure\Pages\ProfileLayoutPage;
use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Core\Router\Router;

// One page, one tab per zone (StructurePage::schema() reads the path).
Router::page('/admin/structure', StructurePage::class);
Router::page('/admin/structure/footer', StructurePage::class);
Router::page(ProfileLayoutPage::URL, ProfileLayoutPage::class);

// @mago-expect analysis:possibly-invalid-argument — the router takes any callable
router()->any('/admin/structure/social-links', static fn() => response()->redirect(
    '/admin/structure/footer',
))->middleware([
    'can:admin',
]);
