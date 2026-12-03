<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\SearchProviders;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\PlayerPanel;
use Flute\Core\Moderation\PlayerSearch;
use Flute\Core\Modules\GlobalSearch\Contracts\SearchProviderInterface;
use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;
use Flute\Core\Players\Actor;

/**
 * Server players for those who moderate: by nickname or by a game id in any notation.
 * A player whose site account {@see UsersSearchProvider} finds by the same words is left
 * to it; a result opens the player on the moderation page.
 */
final class PlayersSearchProvider implements SearchProviderInterface
{
    public function getKey(): string
    {
        return 'players';
    }

    public function getTitle(): string
    {
        return __('staff.search.title');
    }

    public function getDescription(): string
    {
        return __('staff.search.desc');
    }

    public function getIcon(): string
    {
        return 'sl.linear.gamepad';
    }

    /** Asked per request: for a visitor who cannot open moderation the provider is not there at all. */
    public function isEnabledByDefault(): bool
    {
        return self::open();
    }

    public function search(SearchQuery $query): array
    {
        if ($query->value === '' || !self::open()) {
            return [];
        }

        $players = app(PlayerSearch::class)->find($query->value, $query->limit);
        if ($players === []) {
            return [];
        }
        $shown = $this->alreadyShown($players, $query->value);

        $results = [];
        foreach ($players as $player) {
            if (isset($shown[$player->id])) {
                continue;
            }
            $name = PlayerPanel::name($player);
            $lower = mb_strtolower($name, 'UTF-8');
            $results[] = new SearchResult(
                provider: $this->getKey(),
                providerTitle: $this->getTitle(),
                id: $player->id,
                title: $name,
                url: (string) url('staff') . '?player=' . $player->id,
                subtitle: $player->lastSeenAt
                    ? __('staff.player.seen', ['when' => carbon($player->lastSeenAt)->diffForHumans()])
                    : __('staff.player.never_seen'),
                icon: 'sl.linear.user',
                relevance: match (true) {
                    $lower === $query->valueLower => 4,
                    str_starts_with($lower, $query->valueLower) => 3,
                    default => 2,
                },
            );
        }

        return $results;
    }

    /**
     * Players whose site account the users search finds by the same words: listing them
     * here too would show one person twice.
     *
     * @param list<Player> $players
     * @return array<int, true> by player id
     */
    private function alreadyShown(array $players, string $term): array
    {
        $accounts = [];
        $rows = db()
            ->select('player_id', 'external_ref')
            ->from('player_identities')
            ->where(
                'player_id',
                'IN',
                new Parameter(array_map(static fn(Player $player): int => $player->id, $players)),
            )
            ->where('type', PlayerIdentity::TYPE_USER)
            ->fetchAll();
        foreach ($rows as $row) {
            $accounts[(int) $row['external_ref']] = (int) $row['player_id'];
        }
        if ($accounts === []) {
            return [];
        }

        $shown = [];
        foreach (User::query()
            ->where('id', 'IN', new Parameter(array_keys($accounts)))
            ->fetchAll() as $user) {
            $known =
                $user instanceof User
                && !$user->hidden
                && (
                    mb_stripos((string) $user->name, $term) === 0
                    || mb_stripos((string) $user->login, $term) === 0
                    || mb_stripos((string) $user->uri, $term) === 0
                );
            if ($known) {
                $shown[$accounts[$user->id]] = true;
            }
        }

        return $shown;
    }

    private static function open(): bool
    {
        return app(Inbox::class)->opensFor(Actor::fromUser(user()->getCurrentUser()));
    }
}
