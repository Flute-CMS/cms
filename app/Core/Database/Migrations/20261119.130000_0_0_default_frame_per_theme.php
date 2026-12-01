<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use Flute\Core\Modules\Studio\Frame\FrameLayer;
use Flute\Core\Theme\ThemeManager;

/** The one shared Studio frame becomes the frame of the theme active now; other themes start from their theme.json. */
class OrmDefaultFramePerTheme extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $db = $this->database();

        if (!$db->hasTable('site_layers')) {
            return;
        }

        $active = $db->hasTable('themes')
            ? $db->select('key')->from('themes')->where('status', ThemeManager::ACTIVE)->run()->fetchColumn()
            : null;

        FrameLayer::migrate($db, is_string($active) && $active !== '' ? $active : ThemeManager::DEFAULT_THEME);
    }

    public function down(): void
    {
    }
}
