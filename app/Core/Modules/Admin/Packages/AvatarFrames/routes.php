<?php

declare(strict_types = 1);

use Flute\Admin\Packages\AvatarFrames\Controllers\NicknameStyleAiController;
use Flute\Admin\Packages\AvatarFrames\Pages\AvatarFrameListPage;
use Flute\Admin\Packages\AvatarFrames\Pages\NicknameStyleListPage;
use Flute\Admin\Packages\AvatarFrames\Pages\ProfileEffectListPage;
use Flute\Admin\Packages\AvatarFrames\Pages\ProfileFrameListPage;
use Flute\Core\Router\Router;

Router::page('/admin/avatar-frames', AvatarFrameListPage::class);
Router::page('/admin/profile-frames', ProfileFrameListPage::class);
Router::page('/admin/profile-effects', ProfileEffectListPage::class);
Router::page('/admin/nickname-styles', NicknameStyleListPage::class);

// "Generate with AI" in the nickname-style form: per-admin budget, the model call is slow and paid.
router()
    ->post('/admin/nickname-styles/ai', [NicknameStyleAiController::class, 'generate'])
    ->middleware(['can:admin.boss', 'csrf', 'throttle:user,12,60']);
