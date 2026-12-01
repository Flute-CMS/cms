<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Players\Controllers\PlayerTabController;
use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\Packages\Players\Pages\PlayerListPage;
use Flute\Core\Router\Router;

Router::page('/admin/players', PlayerListPage::class);
// One module tab of the card, loaded when opened (must precede the /{player} catch-all).
router()->get('/admin/players/tab', [PlayerTabController::class, 'show'])->middleware('can:admin.users.view');
// A site account's page, whether or not it has a players row yet.
Router::page('/admin/players/user/{user}', PlayerCardPage::class)->name('admin.players.user');
Router::page('/admin/players/{player}', PlayerCardPage::class)->name('admin.players.show');
