<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Controllers;

use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

final class AnnouncementController extends BaseController
{
    /** "Do not show again" on every device of a signed-in user. */
    #[Post(
        '/announcements/{id<\d+>}/dismiss',
        name: 'announcements.dismiss',
        middleware: [
            'auth',
            'csrf',
            'throttle:user,30,60',
        ],
    )]
    public function dismiss(AnnouncementService $service, int $id): Response
    {
        $announcement = Announcement::findByPK($id);
        $user = user()->getCurrentUser();

        if (!$announcement instanceof Announcement || $user === null || $announcement->status !== 'published') {
            return $this->error('Not found', 404);
        }

        $service->dismissForUser($user, $announcement);

        return $this->success();
    }
}
