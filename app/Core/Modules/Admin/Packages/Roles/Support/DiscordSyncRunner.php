<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Services\DiscordService;
use Throwable;

/**
 * Discord rate-limits hard, so one request handles BATCH accounts and returns an offset; the panel offers "continue".
 *
 * Grants nothing login would not grant: it reuses DiscordService::linkRoles.
 */
final class DiscordSyncRunner
{
    /** Accounts handled per request. ~3 API calls each, plus the service's sleeps. */
    public const BATCH = 20;

    /**
     * @return array{processed:int,synced:int,failed:int,total:int,remaining:int,nextOffset:int}
     */
    public function run(int $offset = 0): array
    {
        $offset = max(0, $offset);
        $total = $this->linkedCount();

        // Filter through the relation: `social_network_id` silently matches nothing on this query builder.
        $links = UserSocialNetwork::query()
            ->where('socialNetwork.id', $this->discordId())
            ->orderBy('id', 'ASC')
            ->offset($offset)
            ->limit(self::BATCH)
            ->fetchAll();

        $discord = app(DiscordService::class);
        $synced = 0;
        $failed = 0;

        foreach ($links as $link) {
            $user = $link->user ?? null;
            if ($user === null) {
                $failed++;
                continue;
            }

            try {
                $discord->linkRoles($user, $user->roles) === false ? $failed++ : $synced++;
            } catch (Throwable $e) {
                logs()->error($e);
                $failed++;
            }
        }

        $processed = count($links);
        $nextOffset = $offset + $processed;

        return [
            'processed' => $nextOffset,
            'synced' => $synced,
            'failed' => $failed,
            'total' => $total,
            'remaining' => max(0, $total - $nextOffset),
            'nextOffset' => $nextOffset,
        ];
    }

    public function linkedCount(): int
    {
        $id = $this->discordId();

        return $id === 0 ? 0 : (int) UserSocialNetwork::query()->where('socialNetwork.id', $id)->count();
    }

    private function discordId(): int
    {
        return SocialNetwork::findOne(['key' => 'Discord'])->id ?? 0;
    }
}
