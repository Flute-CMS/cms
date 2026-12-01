<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Services;

use Flute\Admin\Packages\Server\Support\PluginConnect;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\ServerQuery\GameCatalog;
use Flute\Core\Services\DatabaseService;
use RuntimeException;

class AdminServersService
{
    /**
     * @return array{pack: string, done: int, skipped: int, manifest: 'ok'|'none'|'invalid'}
     */
    public function uploadRankPack(\Symfony\Component\HttpFoundation\File\UploadedFile $file): array
    {
        return app(RankPackUploader::class)->upload($file);
    }

    /** @return array<string, string> mod => game name, in picker order */
    public function getListGames(): array
    {
        $games = GameCatalog::names();
        $games['other'] = __('admin-server.add.game.other');

        return $games;
    }

    public function deleteDbConnection(int $connectionId): void
    {
        $connection = rep(DatabaseConnection::class)->findByPK($connectionId);

        if (!$connection) {
            throw new RuntimeException("Database connection {$connectionId} not found.");
        }

        $countKey = PluginConnect::countKey($connection);
        $connection->delete();
        cache()->delete($countKey);
        DatabaseService::flushModesCache();
    }
}
