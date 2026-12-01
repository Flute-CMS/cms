<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Players\Contracts\PlayerRating;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/** The ratings the installed modules give, by key. With none installed there is nothing to order players by. */
final class PlayerRatings
{
    public function __construct(
        private readonly SurfaceRegistry $surfaces,
    ) {
    }

    /** @return array<string, string> key → label of every rating on the site */
    public function sources(): array
    {
        $out = [];
        foreach ($this->providers() as $key => $provider) {
            $out[$key] = $provider->label();
        }

        return $out;
    }

    /**
     * @param list<int> $userIds
     * @return array<int, float> user id → rating; a rating that is gone or fails gives nothing
     */
    public function of(string $key, array $userIds): array
    {
        $provider = $this->providers()[$key] ?? null;
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($provider === null || $userIds === []) {
            return [];
        }
        try {
            $out = [];
            foreach ($provider->ratingsOf($userIds) as $id => $rating) {
                if (in_array((int) $id, $userIds, true) && is_numeric($rating)) {
                    $out[(int) $id] = (float) $rating;
                }
            }

            return $out;
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning("Player rating '{$key}' failed: " . $e->getMessage(), ['exception' => $e]);
            }

            return [];
        }
    }

    /** @return array<string, PlayerRating> */
    private function providers(): array
    {
        $out = [];
        foreach ($this->surfaces->providersAs(SurfaceKeys::PLAYER_RATING, PlayerRating::class) as $provider) {
            $out[$provider->key()] ??= $provider;
        }

        return $out;
    }
}
