<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Tips\Controllers;

use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

class TipController extends BaseController
{
    #[Post('/api/tip/complete', middleware: ['can:admin.boss', 'csrf'])]
    public function complete(FluteRequest $request): Response
    {
        $tip = (string) $request->input('tip');
        // A dot would be read as a nested config path but written as one flat key.
        $valid = preg_match('/^[a-z0-9_-]{1,64}$/', $tip) === 1;
        $tipConfig = $valid ? $this->tipConfig($tip) : null;

        if (!$valid || !$tipConfig || ( $tipConfig['completed'] ?? false ) == true) {
            return $this->error('Tip key is required or is already complete');
        }

        if (!$this->userCan((string) ( $tipConfig['permission'] ?? '' ))) {
            return $this->error('You do not have permission to complete this tip');
        }

        $tips = $this->tipsConfig();
        $tips[$tip]['completed'] = true;

        $this->writeTipsConfig($tips);

        return $this->success('Tip completed successfully');
    }

    protected function tipConfig(string $tip): mixed
    {
        return config("tips_complete.{$tip}");
    }

    protected function tipsConfig(): array
    {
        $tips = config('tips_complete');

        return is_array($tips) ? $tips : [];
    }

    protected function userCan(string $permission): bool
    {
        return user()->can($permission);
    }

    protected function writeTipsConfig(array $tips): void
    {
        fs()->updateConfig(BASE_PATH . 'config/tips_complete.php', $tips);
    }
}
